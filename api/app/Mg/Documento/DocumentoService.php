<?php

namespace Mg\Documento;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mg\Colaborador\Colaborador;
use Mg\Documento\Mail\DocumentoAssinadoMail;
use Mg\Filial\Filial;
use Mg\Pessoa\Pessoa;
use Mg\Ponto\PontoAssinaturaService;
use Mg\Rosto\RostoConfirmacao;
use Mg\Rosto\RostoConfirmacaoService;
use SimpleSoftwareIO\QrCode\Generator;

/**
 * O documento emitido (TASK-337, doc-11), fase 1, o MVP enxuto:
 *  - emitir: o modelo preenchido com o cadastro da pessoa e da filial, congelado com o hash;
 *    falta campo no cadastro, recusa e diz o que falta;
 *  - quem assina: a pessoa, no celular, pelo link (ou o QR code, que é o mesmo link), com o
 *    desenho e a selfie; e a filial, por último, com o certificado A1 dela;
 *  - concluído: quando a última pessoa assina, a filial assina o PDF (PAdES) e ele fica
 *    guardado; o link passa a baixar o PDF final;
 *  - cancelar, com motivo, em qualquer situação: o link para de assinar;
 *  - à mão (o modelo diz): só a pessoa assina, no papel; o RH imprime e anexa o papel
 *    digitalizado, e o anexo conclui o documento, sem a filial e sem o A1.
 */
class DocumentoService
{
    const SITUACAO_PENDENTE = 'pendente';
    const SITUACAO_CONCLUIDO = 'concluido';
    const SITUACAO_CANCELADO = 'cancelado';

    public static function situacao(Documento $documento): string
    {
        if ($documento->cancelado) {
            return static::SITUACAO_CANCELADO;
        }
        if ($documento->concluido) {
            return static::SITUACAO_CONCLUIDO;
        }
        return static::SITUACAO_PENDENTE;
    }

    /**
     * A lista: o mais novo primeiro. Filtros: situacao, codfilial, coddocumentomodelo,
     * codpessoa (quem assina) e a emissão de/até.
     */
    public static function listar(array $filtro): array
    {
        $where = [];
        $params = [];
        switch ($filtro['situacao'] ?? null) {
            case static::SITUACAO_PENDENTE:
                $where[] = 'd.cancelado IS NULL AND d.concluido IS NULL';
                break;
            case static::SITUACAO_CONCLUIDO:
                $where[] = 'd.cancelado IS NULL AND d.concluido IS NOT NULL';
                break;
            case static::SITUACAO_CANCELADO:
                $where[] = 'd.cancelado IS NOT NULL';
                break;
        }
        if (!empty($filtro['codfilial'])) {
            $where[] = 'd.codfilial = :codfilial';
            $params['codfilial'] = (int) $filtro['codfilial'];
        }
        if (!empty($filtro['coddocumentomodelo'])) {
            $where[] = 'd.coddocumentomodelo = :coddocumentomodelo';
            $params['coddocumentomodelo'] = (int) $filtro['coddocumentomodelo'];
        }
        if (!empty($filtro['codpessoa'])) {
            $where[] = 'EXISTS (SELECT 1 FROM tbldocumentoassinatura x WHERE x.coddocumento = d.coddocumento AND x.codpessoa = :codpessoa)';
            $params['codpessoa'] = (int) $filtro['codpessoa'];
        }
        if (!empty($filtro['de'])) {
            $where[] = 'd.criacao >= :de';
            $params['de'] = Carbon::parse($filtro['de'])->startOfDay();
        }
        if (!empty($filtro['ate'])) {
            $where[] = 'd.criacao <= :ate';
            $params['ate'] = Carbon::parse($filtro['ate'])->endOfDay();
        }
        $sql = '
            SELECT d.coddocumento, d.titulo, d.criacao, d.cancelado, d.concluido, d.integracao, f.filial,
                EXISTS (SELECT 1 FROM tbldocumentoassinatura a
                         WHERE a.coddocumento = d.coddocumento AND a.papel) AS papel,
                (SELECT string_agg(p.pessoa, \', \' ORDER BY a.ordem)
                   FROM tbldocumentoassinatura a JOIN tblpessoa p ON p.codpessoa = a.codpessoa
                  WHERE a.coddocumento = d.coddocumento) AS pessoas,
                (SELECT json_agg(p.pessoa ORDER BY a.ordem)
                   FROM tbldocumentoassinatura a JOIN tblpessoa p ON p.codpessoa = a.codpessoa
                  WHERE a.coddocumento = d.coddocumento AND a.assinado IS NULL) AS faltam
            FROM tbldocumento d
            JOIN tblfilial f ON f.codfilial = d.codfilial
            ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . '
            ORDER BY d.criacao DESC, d.coddocumento DESC
            LIMIT 300
        ';
        return array_map(function ($r) {
            $r->situacao = $r->cancelado
                ? static::SITUACAO_CANCELADO
                : ($r->concluido ? static::SITUACAO_CONCLUIDO : static::SITUACAO_PENDENTE);
            $r->faltam = $r->faltam ? json_decode($r->faltam) : [];
            return $r;
        }, DB::select($sql, $params));
    }

    /**
     * O texto do modelo preenchido com o cadastro, antes de emitir: a tela mostra e, se
     * faltar campo no cadastro, o Emitir fica desabilitado com o que falta. No celular, sem o
     * termo de adesão concluído, a tela avisa e o documento sai (semtermo).
     *
     * O documento de um contrato (o acordo 5x2) usa o colaborador que veio ou, no modelo com
     * campo do colaborador, o colaborador ativo da pessoa na filial.
     *
     * @return array{titulo: string, pessoa: string, papel: bool, semtermo: bool, codcolaborador: ?int, texto: string, faltando: string[]}
     */
    public static function previa(int $codfilial, int $coddocumentomodelo, int $codpessoa, ?int $codcolaborador = null): array
    {
        $modelo = DocumentoModelo::findOrFail($coddocumentomodelo);
        abort_if((bool) $modelo->inativo, 422, 'O modelo está inativo.');
        $usaColaborador = DocumentoCampoService::usaColaborador($modelo->texto);
        if ($codcolaborador) {
            $colaborador = Colaborador::findOrFail($codcolaborador);
            abort_unless(
                (int) $colaborador->codpessoa === $codpessoa && (int) $colaborador->codfilial === $codfilial,
                422,
                'O colaborador não é desta pessoa nesta filial.'
            );
        } elseif ($usaColaborador) {
            $codcolaborador = DocumentoCampoService::colaboradorAtivo($codpessoa, $codfilial);
        }
        $valores = DocumentoCampoService::valores($codpessoa, $codfilial, Carbon::today(), $codcolaborador);
        $preenchido = DocumentoCampoService::preencher($modelo->texto, $valores);
        if ($usaColaborador && !$codcolaborador) {
            // sem o colaborador, os campos dele faltam todos pela mesma razão
            $preenchido['faltando'] = array_merge(
                ['Colaborador (a pessoa não trabalha nesta filial)'],
                array_values(array_filter($preenchido['faltando'], fn ($f) => !str_starts_with($f, 'Colaborador:')))
            );
        }
        return [
            'titulo' => $modelo->documentomodelo,
            'pessoa' => Pessoa::findOrFail($codpessoa)->pessoa,
            'papel' => $modelo->papel,
            'semtermo' => !$modelo->papel && !DocumentoIntegracaoService::temTermo($codpessoa),
            'codcolaborador' => $codcolaborador,
        ] + $preenchido;
    }

    /**
     * @param int|null $codpessoamidia no termo de adesão, a foto principal que a tela da pessoa
     *                                 conferiu e que sai impressa no papel
     */
    public static function emitir(
        int $codfilial,
        int $coddocumentomodelo,
        int $codpessoa,
        ?int $codcolaborador = null,
        ?int $codpessoamidia = null
    ): Documento {
        $previa = static::previa($codfilial, $coddocumentomodelo, $codpessoa, $codcolaborador);

        // o termo de adesão e a autorização do responsável são um só por pessoa; o acordo 5x2,
        // um só por colaborador (o pendente ou o assinado), e só para o CLT que bate ponto. Vem
        // antes do cadastro: não adianta corrigir o cadastro de quem não pode receber o documento
        $integracao = DocumentoIntegracaoService::doModelo($coddocumentomodelo);
        if (in_array($integracao, [
            DocumentoIntegracaoService::TERMO_ADESAO,
            DocumentoIntegracaoService::AUTORIZACAO_RESPONSAVEL,
        ], true)) {
            DocumentoIntegracaoService::recusaSegundo($integracao, $codpessoa);
        }
        $termo = $integracao === DocumentoIntegracaoService::TERMO_ADESAO;
        if ($termo) {
            DocumentoIntegracaoService::recusaTermoSemFoto($coddocumentomodelo, $codpessoa, $codpessoamidia);
        }
        if ($integracao === DocumentoIntegracaoService::ACORDO_5X2) {
            DocumentoAcordoService::recusa($previa['codcolaborador']);
        }

        abort_if(
            !empty($previa['faltando']),
            422,
            'Falta no cadastro: ' . implode(', ', $previa['faltando']) . '. Corrija o cadastro e emita de novo.'
        );
        abort_if(trim(strip_tags($previa['texto'])) === '', 422, 'O modelo não tem texto.');

        return static::criar([
            'coddocumentomodelo' => $coddocumentomodelo,
            'codfilial' => $codfilial,
            'titulo' => $previa['titulo'],
            'texto' => $previa['texto'],
            'hash' => hash('sha256', $previa['texto']),
            'integracao' => $integracao,
            'codcolaborador' => $previa['codcolaborador'],
        ], $codpessoa, $previa['papel'], $termo ? $codpessoamidia : null);
    }

    /**
     * O documento sem modelo, que é um PDF pronto (o espelho do ponto): a pessoa vê e assina
     * esse PDF no celular, e o final é ele com a página de evidências. $dados são codfilial,
     * titulo, integracao, codcolaborador e codperiodo; o hash é o do PDF.
     */
    public static function emitirPdf(array $dados, int $codpessoa, string $pdf): Documento
    {
        $documento = static::criar($dados + ['hash' => hash('sha256', $pdf)], $codpessoa);
        $caminho = "documento/original-{$documento->coddocumento}.pdf";
        $dir = storage_path('app/documento');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(storage_path("app/{$caminho}"), $pdf);
        $documento->update(['original' => $caminho]);
        return $documento;
    }

    /** O PDF que a pessoa assina, como foi emitido, no documento sem modelo. */
    public static function original(Documento $documento): string
    {
        $arquivo = storage_path("app/{$documento->original}");
        abort_unless($documento->original && is_file($arquivo), 404, 'O documento não tem o PDF.');
        return file_get_contents($arquivo);
    }

    /** Grava o documento e quem assina. */
    private static function criar(array $dados, int $codpessoa, bool $papel = false, ?int $codpessoamidia = null): Documento
    {
        $documento = Documento::create($dados);
        // à mão: só a pessoa, sem link; no celular: a pessoa pelo link e a filial por último
        DocumentoAssinatura::create([
            'coddocumento' => $documento->coddocumento,
            'ordem' => 1,
            'codpessoa' => $codpessoa,
            'papel' => $papel,
            'token' => $papel ? null : (string) Str::uuid(),
            'codpessoamidia' => $codpessoamidia,
        ]);
        if (!$papel) {
            DocumentoAssinatura::create([
                'coddocumento' => $documento->coddocumento,
                'ordem' => 2,
                'codfilial' => $dados['codfilial'],
            ]);
        }
        return $documento;
    }

    /** O documento é assinado à mão, no papel. */
    public static function papel(Documento $documento): bool
    {
        return DocumentoAssinatura::where('coddocumento', $documento->coddocumento)->where('papel', true)->exists();
    }

    /**
     * O RH anexa o papel assinado e digitalizado (foto ou PDF): a assinatura à mão está feita
     * e o documento conclui. O sistema confia em quem anexou e não confere a letra; grava quem
     * anexou e quando e o hash do arquivo. O arquivo não se troca: errou, cancela e emite outro.
     * No termo de adesão, a foto impressa vira o rosto, com a assinatura que o reconhecimento
     * facial lê dela (TASK-396); sem rosto nela, o papel não entra.
     */
    public static function anexarPapel(Documento $documento, UploadedFile $arquivo): Documento
    {
        $documento = Documento::lockForUpdate()->findOrFail($documento->coddocumento);
        $situacao = static::situacao($documento);
        abort_if($situacao === static::SITUACAO_CANCELADO, 422, 'O documento foi cancelado.');
        abort_if(
            $situacao === static::SITUACAO_CONCLUIDO,
            409,
            'O papel assinado já foi anexado e não se troca. Se está errado, cancele e emita outro.'
        );
        $assinaturas = DocumentoAssinatura::where('coddocumento', $documento->coddocumento)
            ->where('papel', true)
            ->whereNull('assinado')
            ->get();
        abort_if($assinaturas->isEmpty(), 422, 'Este documento é assinado no celular, não no papel.');
        $rosto = DocumentoIntegracaoService::recusaPapelSemRosto($documento);

        $extensao = static::EXTENSOES[$arquivo->getMimeType()] ?? null;
        abort_unless($extensao, 422, 'Anexe uma foto (JPG ou PNG) ou um PDF.');
        $conteudo = file_get_contents($arquivo->getRealPath());
        $caminho = "documento/{$documento->coddocumento}.{$extensao}";
        $dir = storage_path('app/documento');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(storage_path("app/{$caminho}"), $conteudo);

        $agora = Carbon::now();
        foreach ($assinaturas as $a) {
            $a->update(['assinado' => $agora, 'codusuariopapel' => Auth::user()->codusuario ?? null]);
        }
        $documento->update([
            'concluido' => $agora,
            'arquivo' => $caminho,
            'hasharquivo' => hash('sha256', $conteudo),
        ]);
        DocumentoAcordoService::concluiu($documento);
        DocumentoIntegracaoService::rostoDoTermo($documento, $rosto);
        static::enviar($documento);
        return $documento;
    }

    // o papel assinado: o tipo do arquivo e a extensão com que fica guardado
    const EXTENSOES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public static function cancelar(Documento $documento, string $motivo): Documento
    {
        abort_if((bool) $documento->cancelado, 409, 'O documento já está cancelado.');
        $documento->update([
            'cancelado' => Carbon::now(),
            'codusuariocancelamento' => Auth::user()->codusuario ?? null,
            'motivocancelamento' => trim($motivo),
        ]);
        DocumentoIntegracaoService::cancelou($documento);
        return $documento;
    }

    /** O link de assinar da pessoa: a página no app loja (TASK-367). */
    public static function link(DocumentoAssinatura $assinatura): ?string
    {
        return $assinatura->token ? static::linkDoToken($assinatura->token) : null;
    }

    public static function linkDoToken(string $token): string
    {
        return rtrim((string) config('mg.apps.loja'), '/') . '/documento/' . $token;
    }

    // -----------------------------------------------------------------
    // Meus documentos: quem entra com o próprio usuário vê o que assina
    // -----------------------------------------------------------------

    /**
     * Os documentos em que a pessoa assina, sem os cancelados: o link nos que faltam ela
     * assinar no celular.
     */
    public static function meus(int $codpessoa): array
    {
        $lista = DB::select('
            SELECT d.coddocumento, d.titulo, d.criacao, d.concluido, f.filial,
                a.papel, a.assinado, a.token
            FROM tbldocumento d
            JOIN tbldocumentoassinatura a ON a.coddocumento = d.coddocumento AND a.codpessoa = :codpessoa
            JOIN tblfilial f ON f.codfilial = d.codfilial
            WHERE d.cancelado IS NULL
            ORDER BY d.concluido IS NOT NULL, d.criacao DESC, d.coddocumento DESC
            LIMIT 300
        ', ['codpessoa' => $codpessoa]);
        return array_map(fn ($r) => [
            'coddocumento' => (int) $r->coddocumento,
            'titulo' => $r->titulo,
            'criacao' => $r->criacao,
            'concluido' => $r->concluido,
            'filial' => $r->filial,
            'papel' => (bool) $r->papel,
            'assinado' => $r->assinado,
            'link' => !$r->concluido && !$r->assinado && $r->token ? static::linkDoToken($r->token) : null,
        ], $lista);
    }

    /** A pessoa assina o documento (para baixar o PDF em Meus documentos). */
    public static function assina(Documento $documento, int $codpessoa): bool
    {
        return DocumentoAssinatura::where('coddocumento', $documento->coddocumento)
            ->where('codpessoa', $codpessoa)
            ->exists();
    }

    /** O QR code do link, para a pessoa ler na loja com o celular dela. */
    public static function qrcode(string $link): string
    {
        $svg = (new Generator())->format('svg')->size(240)->margin(1)->generate($link);
        return 'data:image/svg+xml;base64,' . base64_encode((string) $svg);
    }

    // -----------------------------------------------------------------
    // A página de assinar: pelo token do link, sem login
    // -----------------------------------------------------------------

    public static function doToken(string $token): DocumentoAssinatura
    {
        $assinatura = DocumentoAssinatura::with('Documento')->where('token', $token)->first();
        abort_unless($assinatura && $assinatura->codpessoa, 404, 'Documento não encontrado. Confira o link.');
        return $assinatura;
    }

    /** O que a página de assinar mostra. */
    public static function publico(DocumentoAssinatura $voce): array
    {
        $documento = $voce->Documento;
        $empresa = DB::selectOne('
            SELECT p.pessoa FROM tblfilial f JOIN tblpessoa p ON p.codpessoa = f.codpessoa
            WHERE f.codfilial = :codfilial
        ', ['codfilial' => $documento->codfilial]);
        $assinaturas = DocumentoAssinatura::with(['Pessoa:codpessoa,pessoa', 'Filial:codfilial,codpessoa'])
            ->where('coddocumento', $documento->coddocumento)
            ->orderBy('ordem')
            ->get()
            ->map(fn (DocumentoAssinatura $a) => [
                'tipo' => $a->codpessoa ? 'pessoa' : 'filial',
                'nome' => $a->codpessoa ? $a->Pessoa?->pessoa : ($empresa->pessoa ?? ''),
                'voce' => $a->coddocumentoassinatura === $voce->coddocumentoassinatura,
                'assinado' => $a->assinado?->format('Y-m-d H:i:s'),
            ]);
        return [
            'titulo' => $documento->titulo,
            'empresa' => $empresa->pessoa ?? '',
            'codigo' => formataCodigo($documento->coddocumento),
            'emitido' => $documento->criacao?->format('Y-m-d H:i:s'),
            'texto' => $documento->texto,
            // o documento é um PDF (GET .../original), sem texto
            'original' => (bool) $documento->original,
            'hash' => $documento->hash,
            'situacao' => static::situacao($documento),
            'cancelado' => $documento->cancelado?->format('Y-m-d H:i:s'),
            'motivocancelamento' => $documento->motivocancelamento,
            'assinado' => $voce->assinado?->format('Y-m-d H:i:s'),
            'assinaturas' => $assinaturas,
        ];
    }

    /** Recusa o que impede a pessoa de assinar agora. */
    private static function podeAssinar(DocumentoAssinatura $voce): void
    {
        $situacao = static::situacao($voce->Documento);
        abort_if($situacao === static::SITUACAO_CANCELADO, 422, 'Este documento foi cancelado.');
        abort_if($situacao === static::SITUACAO_CONCLUIDO || (bool) $voce->assinado, 409, 'Você já assinou este documento.');
    }

    /** O desafio da selfie de quem vai assinar. */
    public static function pedirSelfie(DocumentoAssinatura $voce): array
    {
        static::podeAssinar($voce);
        return RostoConfirmacaoService::pedirDocumento($voce->codpessoa);
    }

    /**
     * Grava a assinatura da pessoa: o desenho e a selfie conferida (o código do desafio,
     * confirmado há menos de 10 minutos, da mesma pessoa e ainda não usado).
     */
    public static function assinar(DocumentoAssinatura $voce, string $svg, string $codigo, ?string $ip, ?string $aparelho): void
    {
        $voce = DocumentoAssinatura::with('Documento')->lockForUpdate()->findOrFail($voce->coddocumentoassinatura);
        static::podeAssinar($voce);
        abort_unless(str_starts_with(trim($svg), '<svg') && strlen($svg) >= 80, 422, 'Assine no quadro antes de confirmar.');

        $selfie = RostoConfirmacao::where('codigo', $codigo)->first();
        abort_unless(
            $selfie
                && $selfie->operacao === RostoConfirmacaoService::OPERACAO_DOCUMENTO
                && $selfie->codpessoa === $voce->codpessoa
                && $selfie->confirmado
                && $selfie->confirmado->gte(Carbon::now()->subMinutes(RostoConfirmacaoService::MINUTOS_CONFIRMACAO)),
            422,
            'Confirme com a selfie antes de assinar.'
        );
        abort_if(
            DocumentoAssinatura::where('codrostoconfirmacao', $selfie->codrostoconfirmacao)->exists(),
            422,
            'Esta selfie já foi usada. Tire outra.'
        );

        $voce->update([
            'assinatura' => $svg,
            'codrostoconfirmacao' => $selfie->codrostoconfirmacao,
            'assinado' => Carbon::now(),
            'ip' => $ip,
            'aparelho' => $aparelho ? mb_substr($aparelho, 0, 500) : null,
        ]);
    }

    /** Todas as pessoas assinaram e falta a filial. */
    public static function prontoParaConcluir(Documento $documento): bool
    {
        if (static::situacao($documento) !== static::SITUACAO_PENDENTE) {
            return false;
        }
        return !DocumentoAssinatura::where('coddocumento', $documento->coddocumento)
            ->whereNotNull('codpessoa')
            ->whereNull('assinado')
            ->exists();
    }

    /**
     * A filial assina por último: o PDF com a página de evidências, assinado com o A1 dela
     * (PAdES), fica guardado, e o documento conclui.
     */
    public static function concluir(Documento $documento): Documento
    {
        $documento = Documento::lockForUpdate()->findOrFail($documento->coddocumento);
        abort_unless(static::prontoParaConcluir($documento), 422, 'Ainda falta alguém assinar.');

        $agora = Carbon::now();
        $daFilial = DocumentoAssinatura::where('coddocumento', $documento->coddocumento)
            ->whereNotNull('codfilial')
            ->get();
        $filial = Filial::findOrFail($documento->codfilial);

        $pdf = DocumentoPdfService::gerar($documento, $agora);
        $pdf = PontoAssinaturaService::pades($pdf, $documento->titulo, $filial);

        $caminho = "documento/{$documento->coddocumento}.pdf";
        $dir = storage_path('app/documento');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(storage_path("app/{$caminho}"), $pdf);

        foreach ($daFilial as $a) {
            $a->update(['assinado' => $agora]);
        }
        $documento->update(['concluido' => $agora, 'arquivo' => $caminho]);
        DocumentoAcordoService::concluiu($documento);
        static::enviar($documento);
        return $documento;
    }

    /**
     * Concluído, o documento vai com o arquivo assinado para o e-mail marcado "Documentos" de
     * cada pessoa que assinou, na fila, depois do commit. Quem não tem e-mail válido marcado
     * fica sem; a via continua no link e no Pessoas.
     */
    private static function enviar(Documento $documento): void
    {
        $emails = DB::select('
            SELECT DISTINCT a.codpessoa, e.email
            FROM tbldocumentoassinatura a
            JOIN tblpessoaemail e ON e.codpessoa = a.codpessoa AND e.documento AND e.inativo IS NULL
            WHERE a.coddocumento = :coddocumento
        ', ['coddocumento' => $documento->coddocumento]);
        $porPessoa = [];
        foreach ($emails as $e) {
            $email = trim($e->email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $porPessoa[$e->codpessoa][] = $email;
            }
        }
        foreach ($porPessoa as $codpessoa => $para) {
            Mail::to($para)->queue((new DocumentoAssinadoMail($documento->coddocumento, $codpessoa))->afterCommit());
        }
    }

    /**
     * O PDF: o final, assinado, quando concluído; antes disso, a prévia, sem a assinatura da
     * filial, com o que falta na página de evidências. À mão: antes, o texto para imprimir;
     * concluído, o papel assinado como foi anexado (foto ou PDF).
     */
    public static function pdf(Documento $documento): string
    {
        if (static::guardado($documento)) {
            return file_get_contents(storage_path("app/{$documento->arquivo}"));
        }
        return DocumentoPdfService::gerar($documento, null);
    }

    /** O tipo do arquivo que o pdf() devolve. */
    public static function mime(Documento $documento): string
    {
        if (static::guardado($documento)) {
            $extensao = pathinfo($documento->arquivo, PATHINFO_EXTENSION);
            return array_search($extensao, static::EXTENSOES, true) ?: 'application/pdf';
        }
        return 'application/pdf';
    }

    public static function nomeArquivo(Documento $documento): string
    {
        $extensao = static::guardado($documento) ? pathinfo($documento->arquivo, PATHINFO_EXTENSION) : 'pdf';
        return Str::slug($documento->titulo) . '-' . $documento->coddocumento . '.' . $extensao;
    }

    private static function guardado(Documento $documento): bool
    {
        return $documento->concluido && $documento->arquivo && is_file(storage_path("app/{$documento->arquivo}"));
    }
}
