<?php

namespace Mg\NotaFiscalServico;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Mg\Filial\Filial;
use Mg\Filial\FilialSimplesService;
use Mg\Negocio\Negocio;
use Mg\Negocio\NegocioProdutoBarraService;
use Mg\Negocio\NegocioService;
use Mg\Pessoa\Pessoa;
use Mg\Produto\TipoProduto;

/**
 * Nota de servico a partir do negocio (TASK-292, doc-8).
 *
 * O produto de servico (tipo 9) nao vai na NF-e/NFC-e: sai na nota de servico, pelo NBS e pelo
 * codigo de tributacao nacional do cadastro dele. Dois caminhos:
 *  - o botao do negocio: uma nota por par NBS + codigo dos itens de servico daquele negocio;
 *  - o consolidado (Nota de Serviços do Período): por filial e periodo, o total dos negocios de
 *    servico menos as notas de servico ja emitidas; a diferenca vira uma nota sem tomador. Uma
 *    nota compensa a outra: nao se marca qual negocio entrou em qual nota.
 */
class NotaFiscalServicoNegocioService
{
    const SERIE_PADRAO = 1;

    // O que o negocio cobra alem do servico, rateado nos itens (o juros e' o do parcelamento),
    // com o nome da linha na descricao. A NFS-e nao tem campo para nada disso: entra no valor
    // do servico, como na NF-e entra no item
    const ACRESCIMOS = [
        'valorfrete' => 'Entrega',
        'valorseguro' => 'Seguro',
        'valoroutras' => 'Outras',
        'valorjuros' => 'Juros',
    ];

    // ------------------------------------------------------------------ negocio

    public static function doNegocio(int $codnegocio)
    {
        return NotaFiscalServico::where('codnegocio', $codnegocio)
            ->orderBy('codnotafiscalservico')
            ->get();
    }

    /**
     * Cancelar o negocio: nota de servico autorizada (ou com erro, que pode ter sido autorizada
     * sem a resposta chegar) segura o cancelamento; a em digitacao vai embora junto.
     */
    public static function validarCancelamento(Negocio $negocio): void
    {
        foreach (static::doNegocio($negocio->codnegocio) as $nfs) {
            if ($nfs->status == NotaFiscalServico::STATUS_DIGITACAO) {
                $nfs->delete();
                continue;
            }
            if ($nfs->status != NotaFiscalServico::STATUS_CANCELADA) {
                throw new Exception('Negócio possui Nota de Serviço ativa!', 1);
            }
        }
    }

    /**
     * Itens de servico do negocio agrupados por NBS + codigo, com a quantidade que sobrou das
     * devolucoes. Recusa servico sem NBS ou codigo no cadastro. Frete, seguro, outras e juros
     * dos itens (ACRESCIMOS) entram no valor do servico, cada um com uma linha na descricao.
     */
    public static function itensServico(Negocio $negocio): array
    {
        $grupos = [];
        $semCadastro = [];
        $itens = $negocio->NegocioProdutoBarraS()
            ->whereNull('inativo')
            ->orderBy('ordenacao', 'desc')
            ->orderBy('codnegocioprodutobarra')
            ->get();
        foreach ($itens as $item) {
            $produto = $item->ProdutoBarra->Produto;
            if ($produto->codtipoproduto != TipoProduto::SERVICO) {
                continue;
            }
            $quantidade = $item->quantidade - NegocioProdutoBarraService::quantidadeDevolvida($item);
            if ($quantidade <= 0) {
                continue;
            }
            if (empty($produto->codnbs) || empty($produto->codtributacaonacional)) {
                $semCadastro[$produto->codproduto] = $produto->produto;
                continue;
            }
            $perc = $quantidade / $item->quantidade;
            $chave = "{$produto->codnbs}|{$produto->codtributacaonacional}";
            $grupos[$chave] ??= [
                'codnbs' => $produto->codnbs,
                'codtributacaonacional' => $produto->codtributacaonacional,
                'valorservico' => 0,
                'valordesconto' => 0,
                'acrescimos' => array_fill_keys(array_keys(static::ACRESCIMOS), 0),
                'linhas' => [],
            ];
            $valor = round($item->valorprodutos * $perc, 2);
            $desconto = round(($item->valordesconto ?? 0) * $perc, 2);
            $grupos[$chave]['valorservico'] += $valor;
            $grupos[$chave]['valordesconto'] += $desconto;
            foreach (static::ACRESCIMOS as $campo => $rotulo) {
                $grupos[$chave]['acrescimos'][$campo] += round(($item->$campo ?? 0) * $perc, 2);
            }
            $grupos[$chave]['linhas'][] = static::linhaDescricao(
                trim($produto->produto . ' ' . ($item->ProdutoBarra->ProdutoVariacao->variacao ?? '')),
                $quantidade,
                $item->ProdutoBarra->unidade,
                $valor - $desconto
            );
        }
        if (!empty($semCadastro)) {
            throw new Exception('Serviço sem NBS ou código de tributação no cadastro do produto: ' . implode(', ', $semCadastro) . '!', 1);
        }
        foreach ($grupos as &$g) {
            foreach (static::ACRESCIMOS as $campo => $rotulo) {
                $acrescimo = round($g['acrescimos'][$campo], 2);
                if ($acrescimo != 0) {
                    $g['valorservico'] += $acrescimo;
                    $g['linhas'][] = "{$rotulo} = R$ " . number_format($acrescimo, 2, ',', '.');
                }
            }
        }
        unset($g);
        return array_values($grupos);
    }

    protected static function linhaDescricao(string $produto, float $quantidade, ?string $sigla, float $valor): string
    {
        $qtd = rtrim(rtrim(number_format($quantidade, 3, ',', '.'), '0'), ',');
        return "{$produto}: {$qtd}" . ($sigla ? " {$sigla}" : '') . ' = R$ ' . number_format($valor, 2, ',', '.');
    }

    /**
     * Botao do negocio: uma nota de servico por NBS + codigo, em digitacao, na filial do negocio.
     * Filial que nao emite NFS-e (ex.: uma loja da Migliorini) tambem gera: a recusa fica no
     * Enviar, e o usuario troca a filial para a FDF. Competencia de hoje (o proximo consolidado
     * compensa). O par que ja tem nota viva neste negocio nao gera de novo.
     */
    public static function gerar(Negocio $negocio): array
    {
        if ($negocio->codnegociostatus != NegocioService::STATUS_FECHADO) {
            throw new Exception('Só dá para gerar a nota de serviço de negócio fechado!', 1);
        }
        $grupos = static::itensServico($negocio);
        if (empty($grupos)) {
            throw new Exception('Este negócio não tem serviço para a nota de serviço!', 1);
        }
        // 100% de desconto: o formulario da nota tambem recusa
        $grupos = array_filter($grupos, fn($g) => round($g['valorservico'] - $g['valordesconto'], 2) > 0);
        if (empty($grupos)) {
            throw new Exception('O serviço deste negócio está com 100% de desconto: não há valor para a nota de serviço!', 1);
        }

        $vivas = static::doNegocio($negocio->codnegocio)
            ->where('status', '!=', NotaFiscalServico::STATUS_CANCELADA)
            ->map(fn($nfs) => "{$nfs->codnbs}|{$nfs->codtributacaonacional}")
            ->all();

        $filial = Filial::findOrFail($negocio->codfilial);
        $competencia = Carbon::today()->toDateString();
        $codpessoa = static::tomador($negocio);
        $tomador = $codpessoa ? $negocio->Pessoa : null;
        $retido = (bool) $tomador?->retemiss;
        $mes = FilialSimplesService::doMes($filial->codfilial, $competencia);
        $codnegocio = str_pad($negocio->codnegocio, 8, '0', STR_PAD_LEFT);
        // o negocio e as observacoes dele vao nas observacoes (informacoes complementares), como na NF-e.
        // A IE do tomador tambem: o grupo do tomador na DPS nao tem campo para ela
        $observacoes = "Referente ao Negócio #{$codnegocio}";
        $ie = trim((string) $tomador?->ie);
        if ($ie !== '') {
            $observacoes .= "\nInscrição Estadual do Tomador: {$ie}";
        }
        if (!empty(trim((string) $negocio->observacoes))) {
            $observacoes .= "\n" . trim($negocio->observacoes);
        }

        $notas = [];
        foreach ($grupos as $g) {
            if (in_array("{$g['codnbs']}|{$g['codtributacaonacional']}", $vivas)) {
                continue;
            }
            $nfs = new NotaFiscalServico([
                'codfilial' => $filial->codfilial,
                'codpessoa' => $codpessoa,
                'competencia' => $competencia,
                'codtributacaonacional' => $g['codtributacaonacional'],
                'codnbs' => $g['codnbs'],
                'descricao' => static::cortar(implode("\n", $g['linhas'])),
                'observacoes' => static::cortar($observacoes),
                'valorservico' => round($g['valorservico'], 2),
                'valordescontoincondicionado' => round($g['valordesconto'], 2) ?: null,
                'issretido' => $retido,
                'issaliquota' => $retido ? $mes?->issaliquota : null,
                'tributospercentual' => $mes?->tributospercentual,
                'codcidadeprestacao' => $filial->Pessoa->codcidade,
            ]);
            $nfs->codnegocio = $negocio->codnegocio;
            $nfs->serie = $filial->nfseserie ?? static::SERIE_PADRAO;
            $nfs->status = NotaFiscalServico::STATUS_DIGITACAO;
            $nfs->save();
            $notas[] = $nfs;
        }
        if (empty($notas)) {
            throw new Exception('As notas de serviço deste negócio já foram geradas!', 1);
        }
        return $notas;
    }

    // Consumidor, ou cliente marcado Nunca Emitir, sai sem tomador (como na NFC-e). So o CPF
    // digitado no negocio, sem cadastro, tambem: o tomador e' sempre uma pessoa cadastrada
    protected static function tomador(Negocio $negocio): ?int
    {
        if (empty($negocio->codpessoa) || $negocio->codpessoa == Pessoa::CONSUMIDOR) {
            return null;
        }
        if ($negocio->Pessoa?->notafiscal == Pessoa::NOTAFISCAL_NUNCA) {
            return null;
        }
        return $negocio->codpessoa;
    }

    // A descricao e as observacoes (xInfComp) da DPS vao ate 2000 caracteres
    protected static function cortar(string $texto): string
    {
        return mb_strlen($texto) > 2000 ? mb_substr($texto, 0, 1997) . '...' : $texto;
    }

    // ------------------------------------------------------------------ consolidado

    /**
     * Linhas do consolidado: por mes e par NBS + codigo, o total dos negocios de servico da
     * filial (vendas - devolucoes, pelo liquido do item mais frete, seguro, outras e juros
     * rateados nele, como no botao do negocio) contra o total das notas de servico da filial com
     * competencia no periodo (todas, menos as canceladas).
     */
    public static function consolidado(int $codfilial, string $inicio, string $fim): array
    {
        $params = [
            'codfilial' => $codfilial,
            'inicio' => Carbon::parse($inicio)->startOfDay()->toDateTimeString(),
            'fim' => Carbon::parse($fim)->endOfDay()->toDateTimeString(),
        ];

        // Os itens saem primeiro dos negocios da filial no periodo (CTE materializada). Juntando
        // tudo numa consulta so, o banco partia dos produtos de servico e varria o historico
        // inteiro do xerox (1,4 milhao de itens no dev) antes de filtrar filial e periodo.
        $negocios = DB::select("
            with item as materialized (
                select
                    n.lancamento,
                    nat.codoperacao,
                    npb.codprodutobarra,
                    npb.valorprodutos
                        - coalesce(npb.valordesconto, 0)
                        + coalesce(npb.valorfrete, 0)
                        + coalesce(npb.valorseguro, 0)
                        + coalesce(npb.valoroutras, 0)
                        + coalesce(npb.valorjuros, 0) as valor
                from tblnegocio n
                join tblnaturezaoperacao nat on nat.codnaturezaoperacao = n.codnaturezaoperacao
                join tblnegocioprodutobarra npb on npb.codnegocio = n.codnegocio and npb.inativo is null
                where n.codfilial = :codfilial
                and n.codnegociostatus = 2
                and n.lancamento between :inicio and :fim
                and (nat.venda or nat.vendadevolucao)
            )
            select
                date_trunc('month', i.lancamento)::date as mes,
                p.codnbs,
                p.codtributacaonacional,
                sum(i.valor * case when i.codoperacao = 2 then 1 else -1 end) as valor
            from item i
            join tblprodutobarra pb on pb.codprodutobarra = i.codprodutobarra
            join tblproduto p on p.codproduto = pb.codproduto
            where p.codtipoproduto = 9
            group by 1, 2, 3
        ", $params);

        $notas = DB::select("
            select
                date_trunc('month', nfs.competencia)::date as mes,
                nfs.codnbs,
                nfs.codtributacaonacional,
                sum(
                    nfs.valorservico
                    - coalesce(nfs.valordescontoincondicionado, 0)
                    - coalesce(nfs.valordescontocondicionado, 0)
                ) as valor
            from tblnotafiscalservico nfs
            where nfs.codfilial = :codfilial
            and nfs.status <> 'CAN'
            and nfs.competencia between :inicio and :fim
            group by 1, 2, 3
        ", $params);

        // notas em digitacao ou nao autorizadas: ja entram no total das notas, mas falta enviar
        $pendentes = DB::select("
            select
                nfs.codnotafiscalservico,
                nfs.status,
                nfs.numero,
                nfs.serie,
                date_trunc('month', nfs.competencia)::date as mes,
                nfs.codnbs,
                nfs.codtributacaonacional,
                nfs.valorservico
                    - coalesce(nfs.valordescontoincondicionado, 0)
                    - coalesce(nfs.valordescontocondicionado, 0) as valor
            from tblnotafiscalservico nfs
            where nfs.codfilial = :codfilial
            and nfs.status in (:digitacao, :erro)
            and nfs.competencia between :inicio and :fim
            order by nfs.codnotafiscalservico
        ", $params + [
            'digitacao' => NotaFiscalServico::STATUS_DIGITACAO,
            'erro' => NotaFiscalServico::STATUS_ERRO,
        ]);

        $linhas = [];
        $chave = fn($r) => "{$r->mes}|{$r->codnbs}|{$r->codtributacaonacional}";
        foreach ($negocios as $r) {
            $linhas[$chave($r)] = [
                'mes' => $r->mes,
                'codnbs' => $r->codnbs ? (int) $r->codnbs : null,
                'codtributacaonacional' => $r->codtributacaonacional ? (int) $r->codtributacaonacional : null,
                'negocios' => round((float) $r->valor, 2),
                'notas' => 0.0,
                'pendentes' => [],
            ];
        }
        foreach ($notas as $r) {
            $linhas[$chave($r)] ??= [
                'mes' => $r->mes,
                'codnbs' => (int) $r->codnbs,
                'codtributacaonacional' => (int) $r->codtributacaonacional,
                'negocios' => 0.0,
                'notas' => 0.0,
                'pendentes' => [],
            ];
            $linhas[$chave($r)]['notas'] = round((float) $r->valor, 2);
        }
        foreach ($pendentes as $r) {
            if (!isset($linhas[$chave($r)])) {
                continue;
            }
            $linhas[$chave($r)]['pendentes'][] = [
                'codnotafiscalservico' => (int) $r->codnotafiscalservico,
                'status' => $r->status,
                'numero' => $r->numero ? (int) $r->numero : null,
                'serie' => (int) $r->serie,
                'valor' => round((float) $r->valor, 2),
            ];
        }

        $nbs = Nbs::whereIn('codnbs', array_filter(array_column($linhas, 'codnbs')))->get()->keyBy('codnbs');
        $trib = TributacaoNacional::whereIn('codtributacaonacional', array_filter(array_column($linhas, 'codtributacaonacional')))
            ->get()->keyBy('codtributacaonacional');

        foreach ($linhas as &$l) {
            $l['diferenca'] = round($l['negocios'] - $l['notas'], 2);
            $l['nbs'] = $nbs[$l['codnbs']]->descricao ?? null;
            $l['nbscodigo'] = Nbs::formataCodigo($nbs[$l['codnbs']]->codigo ?? null);
            $l['tributacaonacional'] = $trib[$l['codtributacaonacional']]->descricao ?? null;
            $l['tributacaonacionalcodigo'] = TributacaoNacional::formataCodigo($trib[$l['codtributacaonacional']]->codigo ?? null);
            // servico sem NBS ou codigo no cadastro do produto: aparece, mas nao gera
            $l['semcadastro'] = empty($l['codnbs']) || empty($l['codtributacaonacional']);
        }
        unset($l);

        $linhas = array_values($linhas);
        usort($linhas, fn($a, $b) => [$a['mes'], $a['nbscodigo'] ?? '', $a['tributacaonacionalcodigo'] ?? '']
            <=> [$b['mes'], $b['nbscodigo'] ?? '', $b['tributacaonacionalcodigo'] ?? '']);
        return $linhas;
    }

    /**
     * Gera a nota consolidada de uma linha: sem tomador, em digitacao, pelo valor confirmado na
     * janela (que nasce com a diferenca, mas o usuario pode trocar; gera mesmo com a diferenca
     * zerada). Competencia = ultimo dia do periodo dentro daquele mes.
     */
    public static function gerarConsolidado(
        int $codfilial,
        string $inicio,
        string $fim,
        string $mes,
        int $codnbs,
        int $codtributacaonacional,
        float $valor
    ): NotaFiscalServico {
        $mes = Carbon::parse($mes)->startOfMonth();
        $ini = Carbon::parse($inicio)->startOfDay();
        $fi = Carbon::parse($fim)->startOfDay();
        $ini = $ini->greaterThan($mes) ? $ini : $mes->copy();
        $fimMes = $mes->copy()->endOfMonth()->startOfDay();
        $fi = $fi->lessThan($fimMes) ? $fi : $fimMes;
        if ($fi->lessThan($ini)) {
            throw new Exception('O mês não está dentro do período!', 1);
        }
        if ($fi->greaterThan(Carbon::today())) {
            $fi = Carbon::today();
        }

        $valor = round($valor, 2);
        if ($valor <= 0) {
            throw new Exception('Informe o valor da nota consolidada!', 1);
        }

        $filial = NotaFiscalServicoService::verificarFilial($codfilial);
        Nbs::findOrFail($codnbs);
        $servico = TributacaoNacional::findOrFail($codtributacaonacional)->descricao;
        $descricao = rtrim($servico, '. ')
            . ' prestados a consumidores de ' . $ini->format('d/m/Y') . ' a ' . $fi->format('d/m/Y') . '.';

        $mesSimples = FilialSimplesService::doMes($filial->codfilial, $fi->toDateString());
        $nfs = new NotaFiscalServico([
            'codfilial' => $filial->codfilial,
            'codpessoa' => null,
            'competencia' => $fi->toDateString(),
            'codtributacaonacional' => $codtributacaonacional,
            'codnbs' => $codnbs,
            'descricao' => static::cortar($descricao),
            // o periodo vai nas observacoes (informacoes complementares)
            'observacoes' => 'Serviços executados no período entre ' . $ini->format('d/m/Y')
                . ' e ' . $fi->format('d/m/Y'),
            'valorservico' => $valor,
            'issretido' => false,
            'tributospercentual' => $mesSimples?->tributospercentual,
            'codcidadeprestacao' => $filial->Pessoa->codcidade,
        ]);
        $nfs->serie = $filial->nfseserie;
        $nfs->status = NotaFiscalServico::STATUS_DIGITACAO;
        $nfs->save();
        return $nfs;
    }
}
