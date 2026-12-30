<?php

namespace Mg\Documento;

use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Mg\Pessoa\Pessoa;
use Mg\Pessoa\PessoaMidia;
use Mg\Pessoa\PessoaMidiaService;
use Mg\Ponto\PontoAejService;

/**
 * As integrações dos documentos (TASK-337, doc-11): cada tela que emite documento acha o
 * modelo dela pela tela "Integrações dos documentos". O termo de adesão e a autorização do
 * responsável legal, que a tela da pessoa emite, e o acordo 5x2 (DocumentoAcordoService), que o
 * card do colaborador e a tela "Acordo 5x2" emitem; a escala entra aqui quando chegar.
 *
 * O termo de adesão traz o uso do rosto (fase 4), e o rosto é uma foto só: a principal da
 * galeria, impressa no termo onde o texto a autoriza. A tela da pessoa confere antes que ela tem
 * um rosto legível, a assinatura guarda qual foto saiu no papel e, ao anexar o papel assinado,
 * essa foto vira o rosto (rostoDoTermo); sem conseguir ler o rosto, o anexo é recusado para
 * tentar de novo. Enquanto o termo vale (pendente ou assinado), a foto dele não se exclui, gira
 * nem corta (fotoDoTermo); cancelado, o rosto sai e a foto volta a ser comum. Trocar o rosto é
 * cancelar o termo e emitir outro com a foto nova. O menor de 18 anos ganha o alerta e a
 * autorização do responsável, que é só alerta: não bloqueia o termo nem o rosto.
 *
 * O documento guarda a integração que atendeu na emissão (tbldocumento.integracao): trocar o
 * modelo da integração depois não tira o termo de quem já assinou.
 */
class DocumentoIntegracaoService
{
    const TERMO_ADESAO = 'termo-adesao';
    const AUTORIZACAO_RESPONSAVEL = 'autorizacao-responsavel';
    const ACORDO_5X2 = 'acordo-5x2';

    /** O espelho do ponto (TASK-341) não usa modelo: é o PDF do ponto. Fica fora da tela. */
    const ESPELHO_PONTO = 'espelho-ponto';

    /** A idade em que a pessoa deixa de precisar da autorização do responsável. */
    const MAIORIDADE = 18;

    /** As integrações que o sistema conhece; papel: o modelo tem de ser assinado à mão. */
    const INTEGRACOES = [
        self::TERMO_ADESAO => [
            'nome' => 'Termo de adesão',
            'descricao' => 'Na tela da pessoa: o botão "Emitir o termo de adesão" e o aviso de quem não assinou. O termo sai pela FDF, a fornecedora do sistema. Assinado, a pessoa assina no celular e as fotos dela podem virar rosto; cancelado, o rosto sai de todas elas.',
            'papel' => true,
        ],
        self::AUTORIZACAO_RESPONSAVEL => [
            'nome' => 'Autorização do responsável legal',
            'descricao' => 'Na tela da pessoa menor de 18 anos: o alerta e o botão de emitir. Sai pela FDF, para o responsável legal assinar à mão, no papel, junto com o termo de adesão do menor.',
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

    /** Marca o modelo da integração: à mão, se a integração pede, e de nenhuma outra integração. */
    public static function salvar(string $integracao, int $coddocumentomodelo): DocumentoIntegracao
    {
        $i = static::INTEGRACOES[$integracao] ?? null;
        abort_unless($i, 404, 'Integração desconhecida.');
        $modelo = DocumentoModelo::findOrFail($coddocumentomodelo);
        abort_if((bool) $modelo->inativo, 422, 'O modelo está inativo.');
        abort_if(
            $i['papel'] && !$modelo->papel,
            422,
            "{$i['nome']} se assina à mão: escolha um modelo que a pessoa assina à mão, no papel."
        );
        // o documento acha a integração pelo modelo (doModelo): um modelo serve a uma só
        $outra = DocumentoIntegracao::where('coddocumentomodelo', $coddocumentomodelo)
            ->where('integracao', '<>', $integracao)
            ->value('integracao');
        abort_if(
            (bool) $outra,
            422,
            'Este modelo já está em ' . (static::INTEGRACOES[$outra]['nome'] ?? $outra) . ': cada integração usa um modelo próprio.'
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

    /** O documento da integração que vale para a pessoa: o concluído ou, sem ele, o pendente. */
    public static function daPessoa(string $integracao, int $codpessoa): ?object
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
        ', ['integracao' => $integracao, 'codpessoa' => $codpessoa]);
    }

    /** O termo de adesão da pessoa que vale: o concluído ou, sem ele, o pendente. */
    public static function termo(int $codpessoa): ?object
    {
        return static::daPessoa(static::TERMO_ADESAO, $codpessoa);
    }

    /** A pessoa já assinou o termo de adesão (concluído, não cancelado). */
    public static function temTermo(int $codpessoa): bool
    {
        return (bool) static::termo($codpessoa)?->concluido;
    }

    /**
     * O trecho de SQL que diz se a pessoa da coluna tem o termo de adesão assinado (concluído e
     * não cancelado): é o que deixa o rosto dela valer, no ponto e na selfie.
     */
    public static function sqlTemTermo(string $colunaCodpessoa): string
    {
        return "EXISTS (
                SELECT 1 FROM tbldocumento td
                JOIN tbldocumentoassinatura ta ON ta.coddocumento = td.coddocumento
                WHERE td.integracao = '" . static::TERMO_ADESAO . "'
                  AND td.concluido IS NOT NULL
                  AND td.cancelado IS NULL
                  AND ta.codpessoa = {$colunaCodpessoa}
              )";
    }

    /**
     * Quem já tem o termo de adesão ou a autorização do responsável, pendente ou assinado, não
     * ganha outro.
     */
    public static function recusaSegundo(string $integracao, int $codpessoa): void
    {
        $doc = static::daPessoa($integracao, $codpessoa);
        if (!$doc) {
            return;
        }
        $pessoa = Pessoa::findOrFail($codpessoa)->pessoa;
        $termo = $integracao === static::TERMO_ADESAO;
        abort(409, match (true) {
            $termo && $doc->concluido => "{$pessoa} já assinou o termo de adesão.",
            $termo => "{$pessoa} já tem o termo de adesão emitido, esperando o papel assinado.",
            (bool) $doc->concluido => "{$pessoa} já tem a autorização do responsável assinada.",
            default => "{$pessoa} já tem a autorização do responsável emitida, esperando o papel assinado.",
        });
    }

    /**
     * O termo de adesão sai com a foto do rosto: o modelo precisa do campo "Foto do rosto", e a
     * foto é a principal, em 3:4, que a tela da pessoa conferiu (só ela confere o rosto, no
     * navegador).
     */
    public static function recusaTermoSemFoto(int $coddocumentomodelo, int $codpessoa, ?int $codpessoamidia): void
    {
        abort_unless(
            DocumentoCampoService::usaFoto(DocumentoModelo::findOrFail($coddocumentomodelo)->texto),
            422,
            'O modelo do termo de adesão não tem o campo "Foto do rosto": inclua o campo no texto do modelo.'
        );
        $principal = PessoaMidiaService::fotoPrincipal($codpessoa);
        abort_unless($principal, 422, 'Sem foto no cadastro: tire a foto no card Fotos antes de emitir o termo.');
        abort_unless(
            PessoaMidiaService::retrato($principal->Midia),
            422,
            'A foto principal precisa ser 3:4: corte ou tire outra no card Fotos antes de emitir o termo.'
        );
        abort_unless(
            $codpessoamidia,
            422,
            'O termo de adesão se emite no card Documentos da pessoa, que confere o rosto da foto principal.'
        );
        abort_unless(
            $principal->codpessoamidia === $codpessoamidia,
            409,
            'A foto principal da pessoa mudou: abra a tela dela de novo e emita o termo.'
        );
    }

    /**
     * O papel do termo de adesão só entra com o rosto da foto impressa: o reconhecimento facial
     * lê a foto antes de guardar o arquivo (TASK-396), e o rosto não se marca em outro lugar.
     * Devolve a assinatura do rosto para rostoDoTermo (nula quando não é o termo).
     */
    public static function recusaPapelSemRosto(Documento $documento): ?array
    {
        if ($documento->integracao !== static::TERMO_ADESAO) {
            return null;
        }
        $pm = static::fotoImpressa($documento);
        abort_unless(
            $pm,
            422,
            'Este termo saiu sem a foto do rosto: cancele e emita outro, que sai com a foto.'
        );
        return PessoaMidiaService::assinaturaRosto($pm);
    }

    /**
     * Anexado o papel do termo de adesão (recusaPapelSemRosto já leu o rosto): a foto impressa
     * nele vira o rosto.
     */
    public static function rostoDoTermo(Documento $documento, ?array $assinatura): void
    {
        if ($documento->integracao !== static::TERMO_ADESAO) {
            return;
        }
        PessoaMidiaService::marcarRosto(static::fotoImpressa($documento), $assinatura);
    }

    /** A foto impressa no termo (a da pessoa que assina), ou nula. */
    private static function fotoImpressa(Documento $documento): ?PessoaMidia
    {
        return $documento->DocumentoAssinaturaS()->whereNotNull('codpessoamidia')->first()?->PessoaMidia;
    }

    /** A idade da pessoa hoje, pela data de nascimento do cadastro; nula sem ela. */
    public static function idade(int $codpessoa): ?int
    {
        $nascimento = Pessoa::findOrFail($codpessoa)->nascimento;
        return $nascimento ? Carbon::parse($nascimento)->age : null;
    }

    /**
     * A foto impressa no termo de adesão que vale para a pessoa (pendente ou assinado), ou nula:
     * enquanto o termo vale, ela não se exclui, gira nem corta.
     */
    public static function fotoDoTermo(int $codpessoa): ?int
    {
        $termo = static::termo($codpessoa);
        if (!$termo) {
            return null;
        }
        return DocumentoAssinatura::where('coddocumento', $termo->coddocumento)
            ->where('codpessoa', $codpessoa)
            ->value('codpessoamidia');
    }

    /**
     * Cancelou um documento: se era o termo de adesão e a pessoa ficou sem termo assinado, o
     * rosto sai de todas as fotos dela, que continuam na galeria como fotos comuns.
     */
    public static function cancelou(Documento $documento): void
    {
        if ($documento->integracao !== static::TERMO_ADESAO) {
            return;
        }
        $documento->DocumentoAssinaturaS()
            ->whereNotNull('codpessoa')
            ->pluck('codpessoa')
            ->each(function ($codpessoa) {
                if (!static::temTermo($codpessoa)) {
                    PessoaMidiaService::tirarRostos($codpessoa);
                }
            });
    }

    /**
     * A tela da pessoa emite o termo de adesão: o modelo marcado nas integrações, pela filial
     * desenvolvedora (a FDF, a fornecedora do sistema).
     */
    public static function emitirTermo(int $codpessoa, ?int $codpessoamidia): Documento
    {
        $coddocumentomodelo = static::modelo(static::TERMO_ADESAO);
        abort_unless(
            $coddocumentomodelo,
            422,
            'Falta escolher o modelo do termo de adesão em Integrações dos documentos.'
        );
        // a foto impressa vira o rosto quando o papel voltar assinado: o rosto tem que estar
        // nela (o reconhecimento facial confere agora, para não perder o papel depois)
        if ($codpessoamidia) {
            $pm = PessoaMidia::where('codpessoa', $codpessoa)->findOrFail($codpessoamidia);
            try {
                PessoaMidiaService::assinaturaRosto($pm);
            } catch (HttpResponseException $e) {
                if (($e->getResponse()->getData(true)['motivo'] ?? null) === 'semrosto') {
                    abort(422, 'Não achei rosto na foto principal. Troque a foto principal no card Fotos.');
                }
                throw $e;
            }
        }
        return DocumentoService::emitir(
            PontoAejService::FILIAL_DESENVOLVEDORA,
            $coddocumentomodelo,
            $codpessoa,
            null,
            $codpessoamidia
        );
    }

    /**
     * A tela da pessoa menor de 18 anos emite a autorização do responsável legal: o modelo das
     * integrações, pela FDF, como o termo; o responsável preenche e assina à mão.
     */
    public static function emitirAutorizacao(int $codpessoa): Documento
    {
        $coddocumentomodelo = static::modelo(static::AUTORIZACAO_RESPONSAVEL);
        abort_unless(
            $coddocumentomodelo,
            422,
            'Falta escolher o modelo da autorização do responsável em Integrações dos documentos.'
        );
        $idade = static::idade($codpessoa);
        abort_if($idade === null, 422, 'Falta a data de nascimento no cadastro da pessoa.');
        abort_if($idade >= static::MAIORIDADE, 422, 'A pessoa não é menor de idade.');
        return DocumentoService::emitir(PontoAejService::FILIAL_DESENVOLVEDORA, $coddocumentomodelo, $codpessoa);
    }
}
