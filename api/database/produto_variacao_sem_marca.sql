-- TASK-348: a marca é só do produto. Saem a marca da variação (tblprodutovariacao.codmarca)
-- e a do código de barras (tblprodutobarra.codmarca); a vwprodutobarra, que o MGLara lê,
-- passa a usar só a marca do produto.
--
-- Antes de rodar: acertar as variações com marca diferente da do produto. O script recusa
-- enquanto sobrar alguma e diz quais produtos são. A marca do código de barras some sem
-- conferência (decisão do Fábio, 28/12/2026).

begin;

do $$
declare
    qtd integer;
    produtos text;
begin
    select count(*), string_agg(distinct lpad(pv.codproduto::text, 6, '0'), ', ')
      into qtd, produtos
      from tblprodutovariacao pv
      join tblproduto p on (p.codproduto = pv.codproduto)
     where pv.codmarca is not null
       and pv.codmarca <> p.codmarca;
    if qtd > 0 then
        raise exception '% variações com marca diferente da do produto. Acerte antes os produtos: %', qtd, produtos;
    end if;
end
$$;

create or replace view vwprodutobarra as
SELECT tblprodutobarra.codprodutobarra,
    tblprodutoembalagem.codprodutoembalagem,
    tblproduto.codproduto,
    tblproduto.produto,
    (COALESCE(tblproduto.produto, ''::character varying)::text || COALESCE(' '::text || tblprodutovariacao.variacao::text, ''::text)) || COALESCE(' C/'::text || rtrim(to_char(tblprodutoembalagem.quantidade, 'FM999G999G999G990D9999'::text), '.'::text), ''::text) AS descricao,
    COALESCE(tblprodutobarra.referencia, tblprodutovariacao.referencia, tblproduto.referencia) AS referencia,
    COALESCE(tblprodutoembalagem.preco, tblproduto.preco * COALESCE(tblprodutoembalagem.quantidade, 1::numeric)) AS preco,
    tblunidademedida.sigla,
    tblprodutoembalagem.quantidade,
    tblproduto.importado,
    tblncm.ncm,
    tblprodutobarra.barras,
    tblprodutobarra.variacao,
    COALESCE(tblprodutovariacao.inativo, tblproduto.inativo::timestamp without time zone)::date AS inativo,
    tblmarca.codmarca,
    tblmarca.marca,
    tblproduto.codtributacao,
    tbltributacao.tributacao,
    tbltributacao.aliquotaicmsecf,
    tblproduto.site,
    tblsubgrupoproduto.codsubgrupoproduto,
    tblsubgrupoproduto.subgrupoproduto,
    tblgrupoproduto.codgrupoproduto,
    tblgrupoproduto.grupoproduto,
    tblfamiliaproduto.codfamiliaproduto,
    tblfamiliaproduto.familiaproduto,
    tblsecaoproduto.codsecaoproduto,
    tblsecaoproduto.secaoproduto,
    tblprodutovariacao.descontinuado,
    tblimagem.observacoes AS imagem
   FROM tblprodutobarra
     JOIN tblprodutovariacao ON tblprodutovariacao.codprodutovariacao = tblprodutobarra.codprodutovariacao
     JOIN tblproduto ON tblproduto.codproduto = tblprodutovariacao.codproduto
     LEFT JOIN tblprodutoembalagem ON tblprodutoembalagem.codprodutoembalagem = tblprodutobarra.codprodutoembalagem
     JOIN tblunidademedida ON tblunidademedida.codunidademedida = COALESCE(tblprodutoembalagem.codunidademedida, tblproduto.codunidademedida)
     JOIN tblmarca ON tblmarca.codmarca = tblproduto.codmarca
     JOIN tbltributacao ON tbltributacao.codtributacao = tblproduto.codtributacao
     JOIN tblncm ON tblncm.codncm = tblproduto.codncm
     JOIN tblsubgrupoproduto ON tblsubgrupoproduto.codsubgrupoproduto = tblproduto.codsubgrupoproduto
     JOIN tblgrupoproduto ON tblgrupoproduto.codgrupoproduto = tblsubgrupoproduto.codgrupoproduto
     JOIN tblfamiliaproduto ON tblfamiliaproduto.codfamiliaproduto = tblgrupoproduto.codfamiliaproduto
     JOIN tblsecaoproduto ON tblsecaoproduto.codsecaoproduto = tblfamiliaproduto.codsecaoproduto
     LEFT JOIN tblprodutoimagem ON tblprodutoimagem.codprodutoimagem = tblprodutovariacao.codprodutoimagem
     LEFT JOIN tblimagem ON tblimagem.codimagem = tblprodutoimagem.codimagem;

alter table tblprodutovariacao drop column codmarca;
alter table tblprodutobarra drop column codmarca;

commit;
