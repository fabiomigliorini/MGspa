<?php

namespace Mg\NotaFiscalServico;

use Illuminate\Support\Facades\DB;
use Mg\Filial\Filial;
use Mg\Filial\FilialSimplesService;

/**
 * Cadastro da nota fiscal de servico (TASK-279). A conversa com o Sistema Nacional
 * fica no NfseService.
 */
class NotaFiscalServicoService
{
    const RELACOES = [
        'Filial.Pessoa.Cidade.Estado',
        'Pessoa.Cidade.Estado',
        'Pessoa.PessoaEmailS',
        'TributacaoNacional',
        'Nbs',
        'CidadePrestacao.Estado',
        'NotaFiscalServicoSubstituida',
        'NotaFiscalServicoSubstitutaS',
        'NotaFiscalServicoNegocioS',
    ];

    public static function query(array $filtros)
    {
        $qry = NotaFiscalServico::query();
        if (!empty($filtros['codfilial'])) {
            $qry->where('codfilial', $filtros['codfilial']);
        }
        if (!empty($filtros['codpessoa'])) {
            $qry->where('codpessoa', $filtros['codpessoa']);
        }
        if (!empty($filtros['status'])) {
            $status = is_array($filtros['status']) ? $filtros['status'] : explode(',', $filtros['status']);
            $qry->whereIn('status', $status);
        }
        if (!empty($filtros['emissao_inicio'])) {
            $qry->whereRaw('coalesce(emissao, criacao) >= ?', [$filtros['emissao_inicio'] . ' 00:00:00']);
        }
        if (!empty($filtros['emissao_fim'])) {
            $qry->whereRaw('coalesce(emissao, criacao) <= ?', [$filtros['emissao_fim'] . ' 23:59:59']);
        }
        if (!empty($filtros['numero'])) {
            $qry->where('numero', (int) $filtros['numero']);
        }
        if (!empty($filtros['nfsenumero'])) {
            $qry->where('nfsenumero', (int) $filtros['nfsenumero']);
        }
        return $qry;
    }

    /**
     * Filiais que emitem NFS-e, com a cidade (padrao do local da prestacao).
     */
    public static function filiais(): array
    {
        $sql = "
            select f.codfilial, f.filial, f.codfilial as value, f.filial as label, f.nfseserie,
                c.codcidade, c.cidade, e.sigla as uf
            from tblfilial f
            join tblpessoa p on p.codpessoa = f.codpessoa
            left join tblcidade c on c.codcidade = p.codcidade
            left join tblestado e on e.codestado = c.codestado
            where f.emitenfse = true
            and f.inativo is null
            order by f.codfilial
        ";
        return DB::select($sql);
    }

    public static function editavel(NotaFiscalServico $nfs): bool
    {
        return in_array($nfs->status, [NotaFiscalServico::STATUS_DIGITACAO, NotaFiscalServico::STATUS_ERRO]);
    }

    public static function verificarEditavel(NotaFiscalServico $nfs): void
    {
        if (!static::editavel($nfs)) {
            abort(422, 'Não é possível alterar uma nota ' . NotaFiscalServico::STATUS[$nfs->status] . '.');
        }
    }

    public static function verificarFilial(int $codfilial): Filial
    {
        $filial = Filial::findOrFail($codfilial);
        if (!$filial->emitenfse) {
            abort(422, "A filial {$filial->filial} não está configurada para emitir NFS-e.");
        }
        if (empty($filial->nfseserie)) {
            abort(422, "A filial {$filial->filial} não tem a série da DPS configurada.");
        }
        return $filial;
    }

    /**
     * Sem ISS retido a aliquota nao vai na nota (Simples, ISS no DAS): nao guarda.
     */
    protected static function normalizar(array $dados): array
    {
        if (empty($dados['issretido'])) {
            $dados['issaliquota'] = null;
        }
        return $dados;
    }

    public static function criar(array $dados): NotaFiscalServico
    {
        $dados = static::normalizar($dados);
        // Nota nova nao substitui nada: a substituta nasce pelo Substituir
        unset($dados['substituicaomotivo'], $dados['substituicaojustificativa']);
        $filial = static::verificarFilial($dados['codfilial']);
        $nfs = new NotaFiscalServico($dados);
        $nfs->serie = $filial->nfseserie;
        $nfs->status = NotaFiscalServico::STATUS_DIGITACAO;
        $nfs->save();
        return $nfs;
    }

    public static function alterar(NotaFiscalServico $nfs, array $dados): NotaFiscalServico
    {
        static::verificarEditavel($nfs);
        $dados = static::normalizar($dados);
        if (empty($nfs->codnotafiscalservicosubstituida)) {
            unset($dados['substituicaomotivo'], $dados['substituicaojustificativa']);
        } else {
            // Substituta: mesmo prestador da anterior, e o motivo vai na DPS
            if ($dados['codfilial'] != $nfs->codfilial) {
                abort(422, 'Esta nota substitui outra NFS-e: não dá para trocar a filial.');
            }
            if (empty($dados['substituicaomotivo'])) {
                abort(422, 'Informe o motivo da substituição.');
            }
        }
        // Depois de numerada a DPS nao troca de filial (o numero e' da serie dela)
        if (!empty($nfs->numero) && $dados['codfilial'] != $nfs->codfilial) {
            abort(422, 'A DPS já foi numerada: não dá para trocar a filial.');
        }
        if (empty($nfs->numero) && $dados['codfilial'] != $nfs->codfilial) {
            $filial = static::verificarFilial($dados['codfilial']);
            $nfs->serie = $filial->nfseserie;
        }
        $nfs->fill($dados);
        // A recusa era da versao anterior da nota. O status fica ERR: a DPS numerada
        // pode ter sido autorizada sem a resposta chegar (o Enviar consulta antes)
        $nfs->mensagem = null;
        $nfs->save();
        return $nfs;
    }

    public static function excluir(NotaFiscalServico $nfs): void
    {
        // So em digitacao: ERR pode ter sido autorizada sem resposta (consultar antes)
        if ($nfs->status != NotaFiscalServico::STATUS_DIGITACAO) {
            abort(422, 'Só dá para excluir nota em digitação.');
        }
        $nfs->delete();
    }

    public static function duplicar(NotaFiscalServico $original): NotaFiscalServico
    {
        $filial = static::verificarFilial($original->codfilial);
        $nova = new NotaFiscalServico($original->only([
            'codfilial',
            'codpessoa',
            'codtributacaonacional',
            'codnbs',
            'descricao',
            'valorservico',
            'valordescontoincondicionado',
            'valordescontocondicionado',
            'issretido',
            'codcidadeprestacao',
            'observacoes',
        ]));
        $nova->serie = $filial->nfseserie;
        $nova->competencia = now()->format('Y-m-d');
        // Os percentuais do Simples sao do mes: vem do cadastro da filial para a nova
        // competencia, nunca da original. Mes sem cadastro fica vazio e o Enviar
        // recusa ate alguem informar (TASK-280)
        $mes = FilialSimplesService::doMes($nova->codfilial, $nova->competencia);
        $nova->tributospercentual = $mes?->tributospercentual;
        $nova->issaliquota = $nova->issretido ? $mes?->issaliquota : null;
        $nova->status = NotaFiscalServico::STATUS_DIGITACAO;
        $nova->save();
        // A copia continua sendo dos mesmos negocios (TASK-292, TASK-384)
        static::copiarNegocios($original, $nova);
        return $nova;
    }

    /**
     * Substituta (TASK-279 #5): copia fiel da nota autorizada, em digitacao, apontando para
     * ela. Quem emite corrige o que estava errado e envia; autorizada a substituta, o
     * Sistema Nacional cancela a anterior. Copia tudo, inclusive competencia e percentuais
     * do Simples: e' o mesmo servico, corrigido.
     */
    public static function substituir(int $codnotafiscalservico, int $motivo, ?string $justificativa): NotaFiscalServico
    {
        $original = NotaFiscalServico::lockForUpdate()->findOrFail($codnotafiscalservico);
        if ($original->status != NotaFiscalServico::STATUS_AUTORIZADA) {
            abort(422, 'Só dá para substituir nota autorizada.');
        }
        // Uma substituta por vez: a que esta em andamento ou ja foi autorizada
        $andamento = NotaFiscalServico::where('codnotafiscalservicosubstituida', $original->codnotafiscalservico)
            ->whereIn('status', [
                NotaFiscalServico::STATUS_DIGITACAO,
                NotaFiscalServico::STATUS_ERRO,
                NotaFiscalServico::STATUS_AUTORIZADA,
            ])
            ->orderByDesc('codnotafiscalservico')
            ->first();
        if ($andamento) {
            abort(422, 'Esta NFS-e já tem uma nota substituta ('
                . mb_strtolower(NotaFiscalServico::STATUS[$andamento->status])
                . '): abra pelo detalhe da NFS-e.');
        }
        $filial = static::verificarFilial($original->codfilial);
        $nova = new NotaFiscalServico($original->only([
            'codfilial',
            'codpessoa',
            'competencia',
            'codtributacaonacional',
            'codnbs',
            'descricao',
            'valorservico',
            'valordescontoincondicionado',
            'valordescontocondicionado',
            'issaliquota',
            'issretido',
            'tributospercentual',
            'codcidadeprestacao',
            'observacoes',
        ]));
        $nova->serie = $filial->nfseserie;
        $nova->status = NotaFiscalServico::STATUS_DIGITACAO;
        $nova->codnotafiscalservicosubstituida = $original->codnotafiscalservico;
        $nova->substituicaomotivo = $motivo;
        $nova->substituicaojustificativa = empty(trim((string) $justificativa)) ? null : trim($justificativa);
        $nova->save();
        // A substituta e' a nota dos mesmos negocios: sem o vinculo, o negocio perde a nota
        // autorizada e o botao dele gera outra para o mesmo servico (TASK-292, TASK-384)
        static::copiarNegocios($original, $nova);
        return $nova;
    }

    protected static function copiarNegocios(NotaFiscalServico $original, NotaFiscalServico $nova): void
    {
        NotaFiscalServicoNegocioService::vincular(
            $nova,
            $original->NotaFiscalServicoNegocioS()->pluck('codnegocio')->all()
        );
    }
}
