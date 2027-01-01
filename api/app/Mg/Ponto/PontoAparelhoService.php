<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mg\Midia\Midia;
use Mg\Midia\MidiaService;
use Mg\Midia\MidiaTamanho;
use Mg\Midia\MidiaTipo;
use Mg\Ocorrencia\OcorrenciaService;
use Mg\Dispositivo\DispositivoPerfil;
use Mg\Documento\DocumentoIntegracaoService;
use Mg\Ponto\Mail\ComprovantePontoMail;
use Mg\Rosto\InsightFaceService;
use Mg\Rosto\RostoGestoService;
use Mg\Usuario\Usuario;

/**
 * Bater o ponto no aparelho da loja (TASK-313): um dispositivo do PDV em modo
 * quiosque, o coletor do REP-P. O aparelho manda a foto da câmera; o InsightFace Server
 * lê o rosto, confere a prova de vida e gera a assinatura (TASK-396), que aqui se compara
 * com os rostos marcados na galeria (tblpessoamidia.assinaturarosto) dos colaboradores
 * que batem ponto. O aparelho não manda assinatura nenhuma: só fotos.
 *
 * Reconhecido, o servidor sorteia um gesto; a pessoa confirma o nome, faz o gesto, o
 * servidor confere o gesto numa foto nova (mesma pessoa, viva, a cabeça virada para o
 * lado pedido) e só então a batida entra, pelo desafio de uso único. As fotos servem só
 * para reconhecer e não ficam; cada tentativa deixa os números na tblbatidatentativa.
 * Não reconhecido, bate com o usuário e a senha do sistema: a foto fica na batida e vira
 * uma ocorrência para o RH conferir. A batida nunca é recusada por horário nem precisa
 * de autorização (Portaria 671, art. 74). A hora é a do servidor.
 */
class PontoAparelhoService
{
    /**
     * Semelhança mínima (cosseno entre as assinaturas de norma 1) para conferir o rosto de uma
     * pessoa já sabida: a selfie dos documentos (TASK-320).
     */
    const SEMELHANCA_MINIMA = 0.45;

    /**
     * Para dizer quem é entre todos (reconhecer), o mais parecido passa deste mínimo e fica
     * esta distância à frente do segundo colocado; senão, não reconhece e a pessoa bate com
     * usuário e senha. Com o w600k_r50, nas fotos da produção (TASK-396), a pessoa certa ficou
     * no mínimo em 0,57 e a errada no máximo em 0,35: nenhum nome errado de 0,40 a 0,50.
     */
    const SEMELHANCA_RECONHECER = 0.45;
    const DISTANCIA_SEGUNDO = 0.10;

    /** Toque repetido no mesmo aparelho dentro deste tempo devolve a mesma batida. */
    const SEGUNDOS_REPETIDA = 30;

    /** O desafio do gesto: quanto tempo vale depois do reconhecimento e quantas fotos aceita. */
    const SEGUNDOS_DESAFIO = 60;
    const FOTOS_GESTO = 20;

    const MENSAGEM_ATUALIZAR = 'Atualize o aplicativo: recarregue a página do ponto.';

    /** O que a tela do aparelho mostra: o nome dele, a loja e a hora do servidor. */
    public static function aparelho(DispositivoPerfil $pdv): array
    {
        return [
            'coddispositivoperfil' => $pdv->coddispositivoperfil,
            'apelido' => $pdv->nome(),
            'filial' => $pdv->Dispositivo->filialDispositivo()?->filial,
            // desligado, a tela avisa e nao liga a camera
            'ponto' => (bool) $pdv->Dispositivo->ponto,
            // a tela mostra o relógio com os segundos pela hora do servidor (Anexo IX, item 3)
            'agora' => (int) round(microtime(true) * 1000),
        ];
    }

    // ------------------------------------------------------------------
    // Reconhecer, o gesto e bater pelo rosto
    // ------------------------------------------------------------------

    /**
     * Quem é o rosto da foto: o colaborador mais parecido, acima do mínimo e bem à frente do
     * segundo colocado, ou 404. Reconhecido, sorteia o gesto e devolve o desafio, que vale
     * SEGUNDOS_DESAFIO neste aparelho. A tentativa fica registrada, reconhecida ou não.
     */
    public static function reconhecer(DispositivoPerfil $pdv, UploadedFile $foto): array
    {
        $tentativa = ['coddispositivoperfil' => $pdv->coddispositivoperfil, 'modelorosto' => InsightFaceService::MODELO];
        $rosto = static::lerVivo($foto, function (string $motivo, ?float $vivo) use ($tentativa) {
            static::tentativa($tentativa + ['resultado' => $motivo, 'vivo' => $vivo]);
        });
        $achados = static::comparar($rosto['assinatura']);
        $melhor = $achados[0] ?? null;
        $semelhanca = (float) ($melhor->semelhanca ?? 0);
        $segundo = (float) ($achados[1]->semelhanca ?? 0);
        $reconhecido = $melhor
            && $semelhanca >= static::SEMELHANCA_RECONHECER
            && $semelhanca - $segundo >= static::DISTANCIA_SEGUNDO;
        $tentativa += [
            'vivo' => InsightFaceService::notaVivo($rosto),
            'codpessoa' => $melhor?->codpessoa,
            'semelhanca' => $melhor ? round($semelhanca, 4) : null,
            'codpessoasegundo' => $achados[1]->codpessoa ?? null,
            'semelhancasegundo' => isset($achados[1]) ? round($segundo, 4) : null,
            'resultado' => $reconhecido ? 'reconhecido' : 'desconhecido',
        ];
        if (!$reconhecido) {
            static::tentativa($tentativa);
            abort(404, 'Rosto não reconhecido.');
        }

        // o gesto da tentativa anterior neste aparelho não sai de novo: nunca repete seguido
        $anterior = DB::selectOne('
            SELECT gesto FROM tblbatidatentativa
            WHERE coddispositivoperfil = :pdv AND gesto IS NOT NULL
            ORDER BY codbatidatentativa DESC LIMIT 1
        ', ['pdv' => $pdv->coddispositivoperfil]);
        [$gesto] = RostoGestoService::sortear(1, $anterior ? [$anterior->gesto] : []);
        $codbatidatentativa = static::tentativa($tentativa + ['gesto' => $gesto]);
        $desafio = Str::random(40);
        Cache::put(static::chaveDesafio($desafio), [
            'coddispositivoperfil' => $pdv->coddispositivoperfil,
            'codcolaborador' => (int) $melhor->codcolaborador,
            'codpessoa' => (int) $melhor->codpessoa,
            'semelhanca' => round($semelhanca, 4),
            'assinatura' => $rosto['assinatura'],
            'medidas' => InsightFaceService::medidas($rosto['pontos']),
            'gesto' => $gesto,
            'codbatidatentativa' => $codbatidatentativa,
            'fotos' => 0,
            'conferido' => false,
            'expira' => time() + static::SEGUNDOS_DESAFIO,
        ], static::SEGUNDOS_DESAFIO);

        $midia = Midia::find($melhor->codmidia);
        return [
            'codcolaborador' => (int) $melhor->codcolaborador,
            'codpessoa' => (int) $melhor->codpessoa,
            'nome' => $melhor->fantasia ?: $melhor->pessoa,
            'semelhanca' => round($semelhanca, 4),
            'foto' => $midia ? MidiaService::url($midia, MidiaTamanho::CARD) : null,
            'desafio' => $desafio,
            'gesto' => $gesto,
            'segundos' => static::SEGUNDOS_DESAFIO,
        ];
    }

    /**
     * Uma foto do gesto do desafio: a mesma pessoa da foto do reconhecimento, viva, com a
     * cabeça virada para o lado sorteado (medido contra a foto do reconhecimento). Conferido,
     * o desafio fica valendo para bater. Gesto ainda pequeno: 422 com o que falta, e a tela
     * manda outra foto.
     */
    public static function gesto(DispositivoPerfil $pdv, string $desafio, UploadedFile $foto): array
    {
        $chave = static::chaveDesafio($desafio);
        $d = Cache::get($chave);
        abort_unless($d && (int) $d['coddispositivoperfil'] === (int) $pdv->coddispositivoperfil, 410,
            'O tempo para o gesto acabou. Toque na tela para bater o ponto de novo.');
        if ($d['conferido']) {
            return ['conferido' => true];
        }
        $d['fotos']++;
        if ($d['fotos'] > static::FOTOS_GESTO) {
            Cache::forget($chave);
            abort(410, 'Não percebi o gesto. Toque na tela para bater o ponto de novo.');
        }
        static::guardarDesafio($chave, $d);

        $rosto = static::lerVivo($foto);
        $medidas = InsightFaceService::medidas($rosto['pontos']);
        $mesmo = InsightFaceService::semelhanca($d['assinatura'], $rosto['assinatura']);
        $medida = $medidas && $d['medidas'] ? RostoGestoService::medida($d['gesto'], $d['medidas'], $medidas) : 0.0;
        $conferido = $mesmo >= RostoGestoService::MESMO_ROSTO
            && $medidas && $d['medidas']
            && RostoGestoService::cumpriu($d['gesto'], $d['medidas'], $medidas);
        static::atualizarTentativa($d['codbatidatentativa'], [
            'gestofotos' => $d['fotos'],
            'gestomedida' => max(-9.9999, min(9.9999, $medida)),
            'gestosemelhanca' => round($mesmo, 4),
            'gestoconferido' => $conferido ? Carbon::now() : null,
        ]);

        if ($mesmo < RostoGestoService::MESMO_ROSTO) {
            Cache::forget($chave);
            InsightFaceService::recusar(422, 'outro', 'O rosto mudou no meio. Toque na tela para bater o ponto de novo.');
        }
        if (!$conferido) {
            InsightFaceService::recusar(422, 'gesto', RostoGestoService::falta($d['gesto']));
        }
        $d['conferido'] = true;
        static::guardarDesafio($chave, $d);
        return ['conferido' => true];
    }

    /** Bate pelo rosto: só com o desafio do gesto conferido, neste aparelho, uma vez só. */
    public static function bater(DispositivoPerfil $pdv, string $desafio, array $local): array
    {
        $d = Cache::pull(static::chaveDesafio($desafio));
        abort_unless($d && (int) $d['coddispositivoperfil'] === (int) $pdv->coddispositivoperfil && $d['conferido'], 422,
            'O gesto não foi conferido. Toque na tela para bater o ponto de novo.');
        $col = static::colaborador('c.codcolaborador = :cod', ['cod' => $d['codcolaborador']]);
        abort_unless($col, 422, 'Colaborador não encontrado ou sem contrato hoje.');
        $ret = static::registrar($pdv, $col, $d['semelhanca'], null, $local, InsightFaceService::MODELO);
        static::atualizarTentativa($d['codbatidatentativa'], ['codbatida' => $ret['codbatida']]);
        return $ret;
    }

    /**
     * A foto da câmera, lida pelo InsightFace Server, com a prova de vida exigida. A recusa
     * da foto (perto demais, sem prova de vida, sem rosto) passa pelo registro antes de
     * voltar para a tela.
     */
    private static function lerVivo(UploadedFile $foto, ?callable $recusou = null): array
    {
        $vivo = null;
        try {
            $rosto = InsightFaceService::ler((string) file_get_contents($foto->getRealPath()), 'ponto.jpg');
            $vivo = InsightFaceService::notaVivo($rosto);
            InsightFaceService::exigirVivo($rosto);
            return $rosto;
        } catch (HttpResponseException $e) {
            $motivo = $e->getResponse()->getData(true)['motivo'] ?? null;
            if ($recusou && in_array($motivo, ['afastar', 'vivo', 'semrosto'], true)) {
                $recusou($motivo, $vivo);
            }
            throw $e;
        }
    }

    private static function chaveDesafio(string $desafio): string
    {
        return 'ponto-desafio:' . $desafio;
    }

    /** Guarda o desafio sem esticar o tempo dele. */
    private static function guardarDesafio(string $chave, array $d): void
    {
        $segundos = $d['expira'] - time();
        if ($segundos > 0) {
            Cache::put($chave, $d, $segundos);
        }
    }

    /** Grava uma tentativa de bater pelo rosto e devolve o código dela. */
    private static function tentativa(array $dados): int
    {
        return (int) DB::table('tblbatidatentativa')->insertGetId($dados, 'codbatidatentativa');
    }

    private static function atualizarTentativa(int $codbatidatentativa, array $dados): void
    {
        DB::table('tblbatidatentativa')
            ->where('codbatidatentativa', $codbatidatentativa)
            ->update($dados + ['alteracao' => Carbon::now()]);
    }

    /**
     * Os colaboradores que batem ponto hoje e têm rosto que confere (foto marcada como rosto
     * no modelo atual, o termo de adesão assinado e não cancelado, doc-11, e a foto fora da
     * lixeira), um por pessoa, o mais parecido primeiro.
     */
    private static function comparar(array $assinatura): array
    {
        $params = ['q' => InsightFaceService::vetor($assinatura), 'modelo' => InsightFaceService::MODELO];
        $termo = DocumentoIntegracaoService::sqlTemTermo('p.codpessoa');
        $regs = DB::select("
            SELECT DISTINCT ON (p.codpessoa) p.codpessoa, p.pessoa, p.fantasia, c.codcolaborador,
                pm.codmidia, s.semelhanca
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa AND p.fisica
            JOIN tblpessoamidia pm ON pm.codpessoa = p.codpessoa
                AND pm.assinaturarosto IS NOT NULL AND pm.modelorosto = :modelo
            JOIN tblmidia m ON m.codmidia = pm.codmidia AND m.inativo IS NULL
            CROSS JOIN LATERAL (
                SELECT SUM(a * b) AS semelhanca
                FROM unnest(pm.assinaturarosto, CAST(:q AS real[])) AS t(a, b)
            ) s
            WHERE c.bateponto
              AND c.contratacao <= current_date
              AND (c.rescisao IS NULL OR c.rescisao >= current_date)
              AND {$termo}
            ORDER BY p.codpessoa, s.semelhanca DESC, c.codcolaborador DESC
        ", $params);
        usort($regs, fn($a, $b) => $b->semelhanca <=> $a->semelhanca);
        return $regs;
    }

    /**
     * Bate com o usuário e a senha do sistema, quando o rosto não foi reconhecido: a
     * foto fica na batida e o RH confere a ocorrência. Sem câmera, bate sem a foto: a
     * batida nunca é recusada por falta dela.
     */
    public static function baterComSenha(DispositivoPerfil $pdv, string $usuario, string $senha, ?UploadedFile $foto, array $local): array
    {
        $u = Usuario::where('usuario', $usuario)->whereNull('inativo')->first();
        abort_unless($u && Hash::check($senha, (string) $u->senha), 422, 'Usuário ou senha incorretos.');
        abort_unless($u->codpessoa, 422, 'Seu usuário não está ligado a uma pessoa: avise o RH.');
        $col = static::colaborador('c.codpessoa = :cod', ['cod' => $u->codpessoa]);
        abort_unless($col, 422, 'Você não tem contrato de colaborador hoje: avise o RH.');

        $midia = $foto ? MidiaService::criar($foto->getRealPath(), MidiaTipo::BATIDA) : null;
        $ret = static::registrar($pdv, $col, null, $midia?->codmidia, $local);
        if (!$ret['repetida']) {
            OcorrenciaService::registrar([
                'tipo' => OcorrenciaService::TIPO_BATIDA_SENHA,
                'tabela' => 'tblbatida',
                'codigo' => $ret['codbatida'],
                'coddispositivoperfil' => $pdv->coddispositivoperfil,
                'codfilial' => OcorrenciaService::filial($pdv, $col->codfilial),
                'codusuario' => $u->codusuario,
                'descricao' => mb_substr("{$ret['nome']} bateu o ponto às {$ret['hora']} com usuário e senha: "
                    . 'o rosto não foi reconhecido' . ($midia ? '' : ' (sem foto: a câmera não abriu)'), 0, 300),
                'valor' => 0,
            ]);
        } elseif ($midia) {
            MidiaService::apagar($midia);
        }
        return $ret;
    }

    /** O colaborador contratado hoje que bate ponto, com o CPF, o PIS e o e-mail. */
    private static function colaborador(string $where, array $params): ?object
    {
        return DB::selectOne("
            SELECT c.codcolaborador, c.codfilial, p.codpessoa, p.pessoa, p.fantasia, p.cnpj AS cpf,
                p.pispasep, p.email, COALESCE(c.codusuarioalteracao, c.codusuariocriacao) AS codusuarioresponsavel
            FROM tblcolaborador c
            JOIN tblpessoa p ON p.codpessoa = c.codpessoa
            WHERE {$where}
              AND c.bateponto
              AND c.contratacao <= current_date
              AND (c.rescisao IS NULL OR c.rescisao >= current_date)
            ORDER BY c.codcolaborador DESC
            LIMIT 1
        ", $params);
    }

    /**
     * Grava a batida P: o registro do REP-P (NSR e hash) e a linha da tblbatida. Pelo rosto,
     * com a semelhança e o modelo que a mediu.
     */
    private static function registrar(DispositivoPerfil $pdv, object $col, ?float $semelhanca, ?int $codmidia, array $local, ?string $modelo = null): array
    {
        $nome = $col->fantasia ?: $col->pessoa;
        $repetida = DB::selectOne('
            SELECT b.codbatida, b.batida, b.nsr
            FROM tblbatida b
            JOIN tblpontodia d ON d.codpontodia = b.codpontodia
            WHERE b.origem = \'P\' AND d.codcolaborador = :col AND b.coddispositivoperfil = :pdv
              AND b.batida >= now() - make_interval(secs => :seg)
            ORDER BY b.codbatida DESC LIMIT 1
        ', ['col' => $col->codcolaborador, 'pdv' => $pdv->coddispositivoperfil, 'seg' => static::SEGUNDOS_REPETIDA]);
        if ($repetida) {
            return static::resposta($repetida, $nome, true);
        }

        $cpf = preg_replace('/\D/', '', (string) $col->cpf);
        abort_unless($cpf !== '' && strlen($cpf) <= 11, 422, 'Seu cadastro está sem CPF: avise o RH.');
        $agora = Carbon::now();
        // a batida nasce no dia, que diz de quem ela é (TASK-342); o dia sem escala nasce
        // antes do registro do REP-P, para um erro aqui não gastar o NSR
        $cod = (int) $col->codcolaborador;
        $dia = PontoBatidaService::diaDaBatida($agora->format('Y-m-d H:i:s'));
        $codpontodia = PontoDiaService::criar($cod, $dia, 'T', PontoDiaService::MOTIVO_BATIDA, true);
        [$nsr] = PontoRepService::marcar((int) $col->codfilial, (object) [
            'cpf' => $cpf,
            'nome' => $col->pessoa,
            'codusuarioresponsavel' => $col->codusuarioresponsavel,
        ], $agora, $pdv->codusuarioalteracao);

        $codbatida = DB::table('tblbatida')->insertGetId([
            'batida' => $agora->format('Y-m-d H:i:s'),
            'pis' => $col->pispasep ?: null,
            'origem' => 'P',
            'codpontodia' => $codpontodia,
            'coddispositivoperfil' => $pdv->coddispositivoperfil,
            'codfilial' => $col->codfilial,
            'nsr' => $nsr,
            'codmidia' => $codmidia,
            'latitude' => is_numeric($local['latitude'] ?? null) ? (float) $local['latitude'] : null,
            'longitude' => is_numeric($local['longitude'] ?? null) ? (float) $local['longitude'] : null,
            'precisao' => is_numeric($local['precisao'] ?? null) ? (float) $local['precisao'] : null,
            'semelhanca' => $semelhanca,
            'modelorosto' => $semelhanca === null ? null : $modelo,
        ], 'codbatida');

        // a conta do dia, depois de gravada a batida: um erro na conta nunca derruba a batida
        DB::afterCommit(function () use ($cod, $dia) {
            try {
                DB::transaction(fn() => PontoDiaService::recalcular([[$cod, $dia]]));
            } catch (\Throwable $e) {
                report($e);
            }
        });

        $email = static::email($col->email);
        if ($email) {
            Mail::to($email)->queue((new ComprovantePontoMail($codbatida))->afterCommit());
        }
        return static::resposta((object) ['codbatida' => $codbatida, 'batida' => $agora, 'nsr' => $nsr], $nome, false);
    }

    private static function resposta(object $b, string $nome, bool $repetida): array
    {
        $t = Carbon::parse($b->batida);
        return [
            'codbatida' => (int) $b->codbatida,
            'nsr' => (int) $b->nsr,
            'batida' => $t->format('Y-m-d H:i:s'),
            'hora' => $t->format('H:i'),
            'nome' => $nome,
            'repetida' => $repetida,
        ];
    }

    /** O primeiro e-mail válido do cadastro da pessoa. */
    private static function email(?string $emails): ?string
    {
        foreach (preg_split('/[\s,;]+/', (string) $emails) as $e) {
            if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
                return $e;
            }
        }
        return null;
    }
}
