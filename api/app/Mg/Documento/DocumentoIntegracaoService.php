<?php

namespace Mg\Documento;

use Illuminate\Support\Facades\DB;
use Mg\Pessoa\Pessoa;
use Mg\Ponto\PontoAejService;

/**
 * As integrações dos documentos (TASK-337, doc-11): cada tela que emite documento acha o
 * modelo dela pela tela "Integrações dos documentos". O termo de adesão, que a tela da pessoa
 * emite, e o acordo 5x2 (DocumentoAcordoService), que o card do colaborador e a tela "Acordo
 * 5x2" emitem; a escala entra aqui quando chegar.
 *
 * O documento guarda a integração que atendeu na emissão (tbldocumento.integracao): trocar o
 * modelo da integração depois não tira o termo de quem já assinou.
 */
class DocumentoIntegracaoService
{
    const TERMO_ADESAO = 'termo-adesao';
    const ACORDO_5X2 = 'acordo-5x2';

    /** As integrações que o sistema conhece; papel: o modelo tem de ser assinado à mão. */
    const INTEGRACOES = [
        self::TERMO_ADESAO => [
            'nome' => 'Termo de adesão',
            'descricao' => 'Na tela da pessoa: o botão "Emitir o termo de adesão" e o aviso de quem não assinou. O termo sai pela FDF, a fornecedora do sistema.',
            'papel' => true,
        ],
        self::ACORDO_5X2 => [
            'nome' => 'Acordo 5x2 e banco de horas',
            'descricao' => 'No card do colaborador e na tela "Acordo 5x2". Sai pela filial do colaborador, só para o CLT que bate ponto. Assinado, liga o "Tem acordo de banco de horas" do colaborador.',
            'papel' => false,
        ],
    ];

    /** A tela: cada integração com o modelo marcado (ou nenhum). */
    public static function listar(): array
    {
        $marcados = DocumentoIntegracao::with('DocumentoModelo:coddocumentomodelo,documentomodelo,inativo')
            ->get()
            ->keyBy('integracao');
        $ret = [];
        foreach (static::INTEGRACOES as $integracao => $i) {
            $m = $marcados[$integracao] ?? null;
            $ret[] = [
                'integracao' => $integracao,
                'nome' => $i['nome'],
                'descricao' => $i['descricao'],
                'papel' => $i['papel'],
                'coddocumentomodelo' => $m?->coddocumentomodelo,
                'documentomodelo' => $m?->DocumentoModelo?->documentomodelo,
            ];
        }
        return $ret;
    }

    /** Marca o modelo da integração. O termo de adesão é assinado à mão. */
    public static function salvar(string $integracao, int $coddocumentomodelo): DocumentoIntegracao
    {
        $i = static::INTEGRACOES[$integracao] ?? null;
        abort_unless($i, 404, 'Integração desconhecida.');
        $modelo = DocumentoModelo::findOrFail($coddocumentomodelo);
        abort_if((bool) $modelo->inativo, 422, 'O modelo está inativo.');
        abort_if(
            $i['papel'] && !$modelo->papel,
            422,
            "O {$i['nome']} é assinado à mão: escolha um modelo que a pessoa assina à mão, no papel."
        );
        $linha = DocumentoIntegracao::firstOrNew(['integracao' => $integracao]);
        $linha->coddocumentomodelo = $coddocumentomodelo;
        $linha->save();
        return $linha;
    }

    /** O modelo marcado para a integração, ou nulo. */
    public static function modelo(string $integracao): ?int
    {
        return DocumentoIntegracao::where('integracao', $integracao)->value('coddocumentomodelo');
    }

    /** A integração que o modelo atende, para o documento guardar na emissão. */
    public static function doModelo(int $coddocumentomodelo): ?string
    {
        return DocumentoIntegracao::where('coddocumentomodelo', $coddocumentomodelo)->value('integracao');
    }

    /** As integrações que exigem o modelo à mão e usam este modelo (o modelo não pode virar celular). */
    public static function exigemPapel(int $coddocumentomodelo): array
    {
        return DocumentoIntegracao::where('coddocumentomodelo', $coddocumentomodelo)
            ->pluck('integracao')
            ->filter(fn ($integracao) => static::INTEGRACOES[$integracao]['papel'] ?? false)
            ->map(fn ($integracao) => static::INTEGRACOES[$integracao]['nome'])
            ->values()
            ->all();
    }

    /** O termo de adesão da pessoa que vale: o concluído ou, sem ele, o pendente. */
    public static function termo(int $codpessoa): ?object
    {
        return DB::selectOne('
            SELECT d.coddocumento, d.concluido
            FROM tbldocumento d
            WHERE d.integracao = :integracao
              AND d.cancelado IS NULL
              AND EXISTS (
                SELECT 1 FROM tbldocumentoassinatura a
                WHERE a.coddocumento = d.coddocumento AND a.codpessoa = :codpessoa
              )
            ORDER BY d.concluido IS NULL, d.criacao DESC
            LIMIT 1
        ', ['integracao' => static::TERMO_ADESAO, 'codpessoa' => $codpessoa]);
    }

    /** A pessoa já assinou o termo de adesão (concluído, não cancelado). */
    public static function temTermo(int $codpessoa): bool
    {
        return (bool) static::termo($codpessoa)?->concluido;
    }

    /** Quem já tem o termo de adesão, pendente ou assinado, não ganha outro. */
    public static function recusaSegundoTermo(int $codpessoa): void
    {
        $termo = static::termo($codpessoa);
        if (!$termo) {
            return;
        }
        $pessoa = Pessoa::findOrFail($codpessoa)->pessoa;
        abort(
            409,
            $termo->concluido
                ? "{$pessoa} já assinou o termo de adesão."
                : "{$pessoa} já tem o termo de adesão emitido, esperando o papel assinado."
        );
    }

    /**
     * A tela da pessoa emite o termo de adesão: o modelo marcado nas integrações, pela filial
     * desenvolvedora (a FDF, a fornecedora do sistema).
     */
    public static function emitirTermo(int $codpessoa): Documento
    {
        $coddocumentomodelo = static::modelo(static::TERMO_ADESAO);
        abort_unless(
            $coddocumentomodelo,
            422,
            'Falta escolher o modelo do termo de adesão em Integrações dos documentos.'
        );
        return DocumentoService::emitir(PontoAejService::FILIAL_DESENVOLVEDORA, $coddocumentomodelo, $codpessoa);
    }
}
