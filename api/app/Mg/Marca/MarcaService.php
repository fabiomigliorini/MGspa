<?php

namespace Mg\Marca;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mg\Midia\MidiaService;
use Mg\MgService;

class MarcaService extends MgService
{
    /**
     * A lista da marca (TASK-348): nome, codigo, situacao, no site e
     * controlada, em ordem alfabetica, com os produtos ativos e quantos deles no
     * site. Os filtros pelos numeros congelados (faltando/sobrando, ABC) sairam
     * com a tela; voltam com o painel da TASK-347.
     */
    public static function pesquisar(?array $filter = null, ?array $sort = null, ?array $fields = null)
    {
        $qry = Marca::query();

        if (!empty($filter['codmarca'])) {
            $qry->where('codmarca', $filter['codmarca']);
        }

        if (!empty($filter['inativo'])) {
            $qry->AtivoInativo($filter['inativo']);
        }

        if (!empty($filter['marca'])) {
            $qry->palavras('marca', $filter['marca']);
        }

        // sim/nao; vazio e' todas (o filter_var leria o vazio como nao)
        foreach (['site', 'controlada'] as $campo) {
            if (($filter[$campo] ?? '') === '') {
                continue;
            }
            $valor = filter_var($filter[$campo], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($valor !== null) {
                $qry->where($campo, $valor);
            }
        }

        $qry->orderBy('marca');
        $qry = self::qryColunas($qry, $fields);
        return $qry;
    }

    /**
     * A pesquisa com as contagens de produtos da linha da lista.
     */
    public static function pesquisarComProdutos(?array $filter = null)
    {
        return static::pesquisar($filter)
            ->select('tblmarca.*')
            ->selectRaw('(
                select count(*) from tblproduto p
                where p.codmarca = tblmarca.codmarca and p.inativo is null
            ) as produtosativos')
            ->selectRaw('(
                select count(*) from tblproduto p
                where p.codmarca = tblmarca.codmarca and p.inativo is null and p.site
            ) as produtossite');
    }

    public static function autocompletar(array $params): array
    {
        $qry = static::pesquisar($params)
            ->select('codmarca', 'marca')
            ->take(20);
        $ret = [];
        foreach ($qry->get() as $item) {
            $ret[] = [
                'label' => $item->marca,
                'value' => $item->codmarca,
                'id' => $item->codmarca,
            ];
        }
        return $ret;
    }

    public static function calculaVenda()
    {
        // Limpa dados do ultimo calculo
        Marca::query()->update([
            'dataultimacompra' => null,
            'itensabaixominimo' => null,
            'itensacimamaximo' => null,
            'vendabimestrevalor' => null,
            'vendasemestrevalor' => null,
            'vendaanovalor' => null,
            'vendaanopercentual' => null,
        ]);

        // Monta classificacao ABC
        $totalvendaano_geral = Marca::sum('vendaanovalor');
        $totalvendaano = Marca::where('abcignorar', '=', false)->sum('vendaanovalor');
        $posicao = 0;
        $percentual_acumulado = 0;

        foreach (Marca::orderByRaw('vendaanovalor DESC NULLS LAST')->orderBy('marca', 'ASC')->get() as $marca) {
            $abccategoria = 0;
            $abcposicao = null;

            if (!$marca->abcignorar) {
                $posicao++;
                $abcposicao = $posicao;
                $percentual_acumulado += (($marca->vendaanovalor / $totalvendaano) * 100);
                if ($percentual_acumulado <= 20) {
                    $abccategoria = 3;
                } elseif ($percentual_acumulado <= 50) {
                    $abccategoria = 2;
                } elseif ($percentual_acumulado <= 90) {
                    $abccategoria = 1;
                } else {
                    $abccategoria = 0;
                }
            }

            $marca->update([
                'abccategoria' => $abccategoria,
                'abcposicao' => $abcposicao,
                'vendaanopercentual' => (($marca->vendaanovalor / $totalvendaano_geral) * 100),
            ]);

            $afetados++;
        }

        return $afetados;
    }

    /**
     * O detalhe da marca, com o resumo dos produtos: ativos, no site, inativos
     * e sem foto (ativos sem nenhuma imagem). Os fornecedores vem pela rota
     * propria, para nao segurar o detalhe.
     */
    public static function detalhes(int $id): Marca
    {
        $model = Marca::findOrFail($id);
        $sql = "
            select
                count(*) filter (where p.inativo is null) as ativos,
                count(*) filter (where p.inativo is null and p.site) as site,
                count(*) filter (where p.inativo is not null) as inativos,
                count(*) filter (
                    where p.inativo is null
                    and not exists (select 1 from tblprodutoimagem pi where pi.codproduto = p.codproduto)
                ) as semfoto
            from tblproduto p
            where p.codmarca = :codmarca
        ";
        $resumo = DB::selectOne($sql, ['codmarca' => $model->codmarca]);
        $model->resumo = [
            'ativos' => (int) $resumo->ativos,
            'site' => (int) $resumo->site,
            'inativos' => (int) $resumo->inativos,
            'semfoto' => (int) $resumo->semfoto,
        ];
        return $model;
    }

    /**
     * Grava os campos do formulario (MarcaRequest); os calculados nao entram.
     */
    public static function salvar(Marca $marca, array $dados): Marca
    {
        $marca->fill([
            'marca' => $dados['marca'],
            'descricaosite' => $dados['descricaosite'] ?? null,
            'site' => $dados['site'],
            'controlada' => $dados['controlada'],
            'abcignorar' => $dados['abcignorar'],
        ]);
        $marca->save();
        return $marca->refresh();
    }

    /**
     * Exclui a marca; o logotipo vai para a lixeira da midia junto. Marca com
     * produto nao sai: o banco recusa pela chave e a tela recebe o 409.
     */
    public static function excluir(Marca $marca): void
    {
        $midia = $marca->Midia;
        $marca->delete();
        if ($midia) {
            MidiaService::excluir($midia);
        }
    }

    /**
     * Quem vendeu produtos da marca para nos (TASK-348): as NF-e de terceiro
     * autorizadas e nao ignoradas, de compra ou ainda sem natureza, sem as
     * nossas filiais. Por pessoa: a ultima compra, as notas e o valor dos
     * produtos da marca no periodo. Agrupado pelo grupo economico, no estilo da
     * listagem do Pessoas: o grupo (ou a pessoa sem grupo) de maior valor
     * primeiro, e dentro dele a pessoa de maior valor.
     *
     * $anos: 1 ou 2 anos para tras; nulo, tudo.
     */
    public static function fornecedores(Marca $marca, ?int $anos): array
    {
        $params = ['codmarca' => $marca->codmarca];
        $periodo = '';
        if ($anos) {
            $periodo = 'and nt.emissao >= :desde';
            $params['desde'] = Carbon::today()->subYears($anos)->toDateString();
        }

        $sql = "
            with forn as (
                select
                    nt.codpessoa,
                    max(nt.emissao) as ultimacompra,
                    count(distinct nt.codnfeterceiro) as notas,
                    sum(i.vprod) as valor
                from tblproduto pr
                inner join tblprodutobarra pb on (pb.codproduto = pr.codproduto)
                inner join tblnfeterceiroitem i on (i.codprodutobarra = pb.codprodutobarra)
                inner join tblnfeterceiro nt on (nt.codnfeterceiro = i.codnfeterceiro)
                left join tblnaturezaoperacao nat on (nat.codnaturezaoperacao = nt.codnaturezaoperacao)
                where pr.codmarca = :codmarca
                and nt.indsituacao = 1
                and nt.ignorada = false
                and coalesce(nat.compra, true)
                and nt.codpessoa not in (select f.codpessoa from tblfilial f where f.codpessoa is not null)
                {$periodo}
                group by nt.codpessoa
            )
            select
                f.codpessoa,
                p.fantasia,
                p.pessoa,
                p.fisica,
                p.inativo,
                p.codgrupoeconomico,
                ge.grupoeconomico,
                f.ultimacompra,
                f.notas,
                f.valor,
                e.endereco,
                e.numero,
                e.complemento,
                e.bairro,
                c.cidade,
                es.sigla as uf,
                sum(f.valor) over (partition by coalesce('g' || p.codgrupoeconomico, 'p' || f.codpessoa)) as valorgrupo
            from forn f
            inner join tblpessoa p on (p.codpessoa = f.codpessoa)
            left join tblgrupoeconomico ge on (ge.codgrupoeconomico = p.codgrupoeconomico)
            left join lateral (
                select pe.endereco, pe.numero, pe.complemento, pe.bairro, pe.codcidade
                from tblpessoaendereco pe
                where pe.codpessoa = p.codpessoa
                and pe.nfe
                and pe.inativo is null
                order by pe.ordem
                limit 1
            ) e on true
            left join tblcidade c on (c.codcidade = e.codcidade)
            left join tblestado es on (es.codestado = c.codestado)
            order by
                valorgrupo desc,
                coalesce('g' || p.codgrupoeconomico, 'p' || f.codpessoa),
                f.valor desc
        ";

        return array_map(function ($l) {
            return [
                'codpessoa' => (int) $l->codpessoa,
                'fantasia' => $l->fantasia,
                'pessoa' => $l->pessoa,
                'fisica' => (bool) $l->fisica,
                'inativo' => $l->inativo,
                'codgrupoeconomico' => $l->codgrupoeconomico ? (int) $l->codgrupoeconomico : null,
                'grupoeconomico' => $l->grupoeconomico,
                'ultimacompra' => $l->ultimacompra,
                'notas' => (int) $l->notas,
                'valor' => (float) $l->valor,
                'endereco' => $l->endereco ? [
                    'endereco' => $l->endereco,
                    'numero' => $l->numero,
                    'complemento' => $l->complemento,
                    'bairro' => $l->bairro,
                    'cidade' => $l->cidade,
                    'uf' => $l->uf,
                ] : null,
            ];
        }, DB::select($sql, $params));
    }

    public static function produtosAcimaMaximo($model)
    {
        return static::produtos($model, 'acimaMaximo');
    }

    public static function produtosAbaixoMinimo($model)
    {
        return static::produtos($model, 'abaixoMinimo');
    }

    public static function produtos($model, $filtro)
    {
        $sql = "
            select
                p.codproduto,
                pv.codprodutovariacao,
                p.produto,
                p.preco,
                um.sigla as unidademedida,
                pv.variacao,
                coalesce(pv.referencia, p.referencia) as referencia,
                sld.estoqueminimo,
                sld.estoquemaximo,
                sld.saldoquantidade,
                sld.vendadiaquantidadeprevisao,
                case when coalesce(sld.vendadiaquantidadeprevisao, 0) != 0 then (sld.saldoquantidade / sld.vendadiaquantidadeprevisao) else null end as dias,
                sld.saldovalor,
                pv.dataultimacompra,
                pv.custoultimacompra,
                pv.quantidadeultimacompra,
                i.arquivo as imagem
            from tblprodutovariacao pv
            inner join tblproduto p on (p.codproduto = pv.codproduto)
            inner join tblunidademedida um on (um.codunidademedida = p.codunidademedida)
            inner join (
                select elpv.codprodutovariacao
                , sum(coalesce(elpv.estoqueminimo, 0)) as estoqueminimo
                , sum(coalesce(elpv.estoquemaximo, 0)) as estoquemaximo
                , sum(coalesce(es.saldoquantidade, 0)) as saldoquantidade
                , sum(coalesce(es.saldovalor, 0)) as saldovalor
                , sum(coalesce(elpv.vendadiaquantidadeprevisao, 0)) as vendadiaquantidadeprevisao
                from tblestoquelocalprodutovariacao elpv
                inner join tblestoquesaldo es on (es.codestoquelocalprodutovariacao = elpv.codestoquelocalprodutovariacao and es.fiscal = false)
                group by elpv.codprodutovariacao
                ) sld on (sld.codprodutovariacao = pv.codprodutovariacao)
            left join tblprodutoimagem pi on (pi.codprodutoimagem = coalesce(pv.codprodutoimagem, p.codprodutoimagem))
            left join tblimagem i on (i.codimagem = pi.codimagem)
            where coalesce(pv.codmarca, p.codmarca) = {$model->codmarca}
            and p.inativo is null
            ";

        switch ($filtro) {
            case 'abaixoMinimo':
                $sql .= "
                    and coalesce(sld.saldoquantidade, 0) < coalesce(sld.estoqueminimo, 0)
                ";
                break;

            case 'acimaMaximo':
                $sql .= "
                    and coalesce(sld.saldoquantidade, 0) > coalesce(sld.estoquemaximo, 0)
                ";
                break;
        }
        $sql .= "
            order by p.produto, pv.variacao
        ";

        $prods = DB::select($sql);

        foreach ($prods as $i => $prod) {
            if (!empty($prod->imagem)) {
                $prods[$i]->imagem = url(asset("imagens/{$prod->imagem}"));
            }
        }

        return $prods;
    }
}
