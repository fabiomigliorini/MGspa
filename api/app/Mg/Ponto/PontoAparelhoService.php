<?php

namespace Mg\Ponto;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Mg\Midia\Midia;
use Mg\Midia\MidiaService;
use Mg\Midia\MidiaTamanho;
use Mg\Midia\MidiaTipo;
use Mg\Ocorrencia\OcorrenciaService;
use Mg\Pdv\Pdv;
use Mg\Documento\DocumentoIntegracaoService;
use Mg\Ponto\Mail\ComprovantePontoMail;
use Mg\Usuario\Usuario;

/**
 * Bater o ponto no aparelho da loja (TASK-313): um dispositivo do PDV em modo
 * quiosque, o coletor do REP-P. A Human, no navegador do aparelho, gera a assinatura
 * do rosto de quem está na câmera; aqui ela se compara com os rostos marcados na
 * galeria (tblpessoamidia.assinaturarosto) dos colaboradores que batem ponto.
 *
 * Reconhecido, o colaborador confirma e bate: a foto serve só para reconhecer e não
 * fica. Não reconhecido, bate com o usuário e a senha do sistema: a foto fica na
 * batida e vira uma ocorrência para o RH conferir. A batida nunca é recusada por
 * horário nem precisa de autorização (Portaria 671, art. 74). A hora é a do servidor.
 */
class PontoAparelhoService
{
    /**
     * Semelhança mínima (cosseno entre as assinaturas de norma 1) para conferir o rosto
     * de uma pessoa já sabida: a batida do rosto reconhecido e a selfie (TASK-320).
     */
    const SEMELHANCA_MINIMA = 0.55;

    /**
     * Para dizer quem é entre todos (reconhecer), o mais parecido passa deste mínimo e
     * fica esta distância à frente do segundo colocado; senão, não reconhece e a pessoa
     * bate com usuário e senha (TASK-368). Na produção, em 24/12/2026, fotos de pessoas
     * diferentes chegaram a 0,707, a mais parecida de cada uma ficou em 0,60 na mediana
     * com o segundo colocado a 0,025 dela, e a selfie da própria pessoa deu 0,77 na
     * mediana. Só com o 0,55, o aparelho mostrava o nome de outra pessoa.
     */
    const SEMELHANCA_RECONHECER = 0.60;
    const DISTANCIA_SEGUNDO = 0.09;

    /** Toque repetido no mesmo aparelho dentro deste tempo devolve a mesma batida. */
    const SEGUNDOS_REPETIDA = 30;

    const TAMANHO_ASSINATURA = 1024;

    /** O que a tela do aparelho mostra: o nome dele, a loja e a hora do servidor. */
    public static function aparelho(Pdv $pdv): array
    {
        return [
            'codpdv' => $pdv->codpdv,
            'apelido' => $pdv->apelido,
            'filial' => $pdv->EstoqueLocal?->Filial?->filial,
            // desligado, a tela avisa e nao liga a camera
            'ponto' => (bool) $pdv->ponto,
            // a tela mostra o relógio com os segundos pela hora do servidor (Anexo IX, item 3)
            'agora' => (int) round(microtime(true) * 1000),
        ];
    }

    // ------------------------------------------------------------------
    // Reconhecer
    // ------------------------------------------------------------------

    /**
     * Quem é o rosto: o colaborador mais parecido, acima do mínimo e bem à frente do
     * segundo colocado, ou 404.
     */
    public static function reconhecer(array $assinatura, string $modelo): array
    {
        $achados = static::comparar($assinatura, $modelo);
        $melhor = $achados[0] ?? null;
        $semelhanca = (float) ($melhor->semelhanca ?? 0);
        $segundo = (float) ($achados[1]->semelhanca ?? 0);
        abort_unless(
            $melhor
                && $semelhanca >= static::SEMELHANCA_RECONHECER
                && $semelhanca - $segundo >= static::DISTANCIA_SEGUNDO,
            404,
            'Rosto não reconhecido.'
        );
        $midia = Midia::find($melhor->codmidia);
        return [
            'codcolaborador' => (int) $melhor->codcolaborador,
            'codpessoa' => (int) $melhor->codpessoa,
            'nome' => $melhor->fantasia ?: $melhor->pessoa,
            'semelhanca' => round($semelhanca, 4),
            'foto' => $midia ? MidiaService::url($midia, MidiaTamanho::CARD) : null,
        ];
    }

    /**
     * Compara com os rostos dos colaboradores contratados hoje que batem ponto, com o
     * termo de adesão assinado (o uso do rosto está nele; sem ele, bate com usuário e
     * senha, doc-11) e a foto fora da lixeira. Um por pessoa, o mais parecido primeiro.
     * Com $codpessoa, só os rostos dela.
     */
    private static function comparar(array $assinatura, string $modelo, ?int $codpessoa = null): array
    {
        $vetor = static::vetor($assinatura);
        $params = ['q' => $vetor, 'modelo' => $modelo];
        $termo = DocumentoIntegracaoService::sqlTemTermo('p.codpessoa');
        $filtro = '';
        if ($codpessoa) {
            $filtro = 'AND p.codpessoa = :codpessoa';
            $params['codpessoa'] = $codpessoa;
        }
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
              {$filtro}
            ORDER BY p.codpessoa, s.semelhanca DESC, c.codcolaborador DESC
        ", $params);
        usort($regs, fn($a, $b) => $b->semelhanca <=> $a->semelhanca);
        return $regs;
    }

    /** O vetor do Postgres ({0.1,-0.2,...}) da assinatura de 1024 números. */
    private static function vetor(array $assinatura): string
    {
        abort_unless(count($assinatura) === static::TAMANHO_ASSINATURA, 422, 'Assinatura do rosto inválida.');
        $nums = [];
        foreach ($assinatura as $v) {
            abort_unless(is_numeric($v) && is_finite((float) $v), 422, 'Assinatura do rosto inválida.');
            $nums[] = sprintf('%.7F', (float) $v);
        }
        return '{' . implode(',', $nums) . '}';
    }

    // ------------------------------------------------------------------
    // Bater
    // ------------------------------------------------------------------

    /** Bate pelo rosto: confere de novo aqui a assinatura com os rostos do colaborador. */
    public static function bater(Pdv $pdv, int $codcolaborador, array $assinatura, string $modelo, array $local): array
    {
        $col = static::colaborador('c.codcolaborador = :cod', ['cod' => $codcolaborador]);
        abort_unless($col, 422, 'Colaborador não encontrado ou sem contrato hoje.');
        $achado = static::comparar($assinatura, $modelo, (int) $col->codpessoa)[0] ?? null;
        abort_unless($achado && $achado->semelhanca >= static::SEMELHANCA_MINIMA, 422,
            'O rosto não conferiu. Tente de novo ou bata com usuário e senha.');
        return static::registrar($pdv, $col, round((float) $achado->semelhanca, 4), null, $local);
    }

    /**
     * Bate com o usuário e a senha do sistema, quando o rosto não foi reconhecido: a
     * foto fica na batida e o RH confere a ocorrência. Sem câmera, bate sem a foto: a
     * batida nunca é recusada por falta dela.
     */
    public static function baterComSenha(Pdv $pdv, string $usuario, string $senha, ?UploadedFile $foto, array $local): array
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
                'codpdv' => $pdv->codpdv,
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

    /** Grava a batida P: o registro do REP-P (NSR e hash) e a linha da tblbatida. */
    private static function registrar(Pdv $pdv, object $col, ?float $semelhanca, ?int $codmidia, array $local): array
    {
        $nome = $col->fantasia ?: $col->pessoa;
        $repetida = DB::selectOne('
            SELECT b.codbatida, b.batida, b.nsr
            FROM tblbatida b
            JOIN tblpontodia d ON d.codpontodia = b.codpontodia
            WHERE b.origem = \'P\' AND d.codcolaborador = :col AND b.codpdv = :pdv
              AND b.batida >= now() - make_interval(secs => :seg)
            ORDER BY b.codbatida DESC LIMIT 1
        ', ['col' => $col->codcolaborador, 'pdv' => $pdv->codpdv, 'seg' => static::SEGUNDOS_REPETIDA]);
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
            'codpdv' => $pdv->codpdv,
            'codfilial' => $col->codfilial,
            'nsr' => $nsr,
            'codmidia' => $codmidia,
            'latitude' => is_numeric($local['latitude'] ?? null) ? (float) $local['latitude'] : null,
            'longitude' => is_numeric($local['longitude'] ?? null) ? (float) $local['longitude'] : null,
            'precisao' => is_numeric($local['precisao'] ?? null) ? (float) $local['precisao'] : null,
            'semelhanca' => $semelhanca,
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
