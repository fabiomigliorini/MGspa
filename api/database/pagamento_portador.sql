-- TASK-363 Normalizacao da tblpagamento
--
-- * Um portador so': codportador no lugar de codportadororigem e
--   codportadordestino. Obrigatorio em todo pagamento efetivado. O meio que
--   nao mexe com dinheiro tem o seu: vale = Vale Compras (998, novo),
--   compensacao = Encontro de Contas (202016), folha = Acerto Folha Salarial
--   (202018) e perda = Perda por Prazo (202035), os dois reativados, e
--   permuta = Permuta (202065).
-- * Valores com sinal: principal e total positivos = entrou dinheiro,
--   negativos = saiu; juros, multa, desconto e troco sempre positivos.
--   total = principal + sinal(principal) * (juros + multa - desconto).
-- * codpessoa = quem pagou ou recebeu; na venda, o cliente da venda.
-- * Sai a coluna motivo: pagamento e' so' de venda ou de titulo.
-- * A ligacao do PIX fica so' no pagamento (codpixcob ou codpix): sai
--   tblpix.codpagamento.
-- * O historico sem portador recebe o que o contexto de cada um indica; o
--   que nao der para identificar vai para o portador Legado, inativado no fim.
--   So' o dinheiro do rascunho (pendente) fica sem: ganha no fechamento.
-- * As views tblnegocioformapagamento, vwnegocioformapagamentototais e
--   tblliquidacaotitulo devolvem o mesmo de antes, lidas da coluna nova.
--
-- Roda numa transacao so': se uma conferencia falhar, nada muda.

\set ON_ERROR_STOP on
\timing on

begin;

-- quem grava pagamento ou PIX espera a carga terminar (sem isso, o insert de
-- um PIX no meio trava com o drop column da tblpix)
lock table tblpagamento, tblpix in access exclusive mode;

-- 1. Conferencias antes de mexer
do $$
begin
    if exists (select 1 from tblpagamento where codportadororigem is not null and codportadordestino is not null) then
        raise exception 'Ha pagamento com portador de origem e de destino ao mesmo tempo';
    end if;
    -- PIX que aponta um pagamento que ja usa outro PIX
    if exists (
        select 1
        from tblpix x
        join tblpagamento p on p.codpagamento = x.codpagamento
        where not coalesce(x.codpixcob = p.codpixcob, false)
          and p.codpix is not null
          and p.codpix <> x.codpix
    ) then
        raise exception 'Ha PIX apontando para pagamento que ja usa outro PIX';
    end if;
    -- pagamento que precisaria guardar dois PIX
    if exists (
        select 1
        from tblpix x
        join tblpagamento p on p.codpagamento = x.codpagamento
        where not coalesce(x.codpixcob = p.codpixcob, false)
          and p.codpix is distinct from x.codpix
        group by x.codpagamento
        having count(*) > 1
    ) then
        raise exception 'Ha pagamento com mais de um PIX para gravar';
    end if;
    if not exists (select 1 from tblportador where codportador = 202065 and portador = 'Permuta') then
        raise exception 'Portador 202065 nao e'' o Permuta';
    end if;
    if exists (select 1 from tblportador where codportador = 998) then
        raise exception 'Codigo 998 (Vale Compras) ja usado';
    end if;
    if exists (select 1 from tblportador where portador = 'Legado') then
        raise exception 'Portador Legado ja existe';
    end if;
    if (select count(*) from tblportador where codportador in (999, 202016, 202018, 202035)) <> 4 then
        raise exception 'Carteira, Encontro de Contas, Acerto Folha Salarial ou Perda por Prazo nao encontrado';
    end if;
    if (
        select count(*)
        from tblportador
        where tipo = 'E'
          and (codfilial, codportador) in ((101, 100), (102, 202002), (103, 201001), (104, 202001), (105, 202023), (501, 202017))
    ) <> 6 then
        raise exception 'O caixa central de alguma filial nao confere';
    end if;
end $$;

-- 2. Portadores novos: o Vale Compras, o Legado e as adquirentes das
-- maquinetas que ainda nao tem portador (ativa se a pessoa tiver maquineta
-- ativa). A folha e a perda voltam a ser usadas.
insert into tblportador (codportador, portador, tipo) values (998, 'Vale Compras', 'O');
insert into tblportador (portador, tipo) values ('Legado', 'O');
update tblportador set inativo = null where codportador in (202018, 202035);

-- quem cancela e corrige o pagamento em vale e em permuta: os mesmos papeis
-- do Encontro de Contas, onde o pagamento sem portador era autorizado
insert into tblportadorusuario (codportador, codusuario, papel)
select d.codportador, u.codusuario, u.papel
from tblportadorusuario u
cross join (values (998), (202065)) d(codportador)
where u.codportador = 202016
on conflict (codportador, codusuario) do nothing;

insert into tblportador (portador, tipo, codpessoa, inativo)
select
    left(coalesce(nullif(trim(pe.fantasia), ''), trim(pe.pessoa)), 50),
    'A',
    pe.codpessoa,
    case when exists (select 1 from tblmaquineta m where m.codpessoa = pe.codpessoa and m.inativo is null) then null else now() end
from tblpessoa pe
where pe.codpessoa in (select codpessoa from tblmaquineta)
  and not exists (select 1 from tblportador po where po.tipo = 'A' and po.codpessoa = pe.codpessoa)
order by pe.codpessoa;

-- 3. De onde sai o portador do historico
create temp table tmp_fixo on commit drop as
select (select codportador from tblportador where portador = 'Legado') as legado;

-- a adquirente da maquineta: a da filial primeiro, depois a sem filial
create temp table tmp_maquineta on commit drop as
select
    m.codmaquineta,
    (
        select po.codportador
        from tblportador po
        where po.tipo = 'A'
          and po.codpessoa = m.codpessoa
          and (po.codfilial = m.codfilial or po.codfilial is null)
        order by po.codfilial is null, po.inativo is not null, po.codportador
        limit 1
    ) as codportador
from tblmaquineta m;

do $$
begin
    if exists (select 1 from tmp_maquineta where codportador is null) then
        raise exception 'Maquineta sem adquirente cadastrada como portador';
    end if;
end $$;

-- a adquirente pela pessoa (cartao sem maquineta, com o parceiro no codpessoa)
create temp table tmp_adquirente on commit drop as
select distinct on (codpessoa) codpessoa, codportador
from tblportador
where tipo = 'A'
  and codpessoa is not null
order by codpessoa, codfilial is not null, inativo is not null, codportador;

-- o caixa central de cada filial
create temp table tmp_caixa on commit drop as
select *
from (values (101, 100), (102, 202002), (103, 201001), (104, 202001), (105, 202023), (501, 202017)) v(codfilial, codportador);

-- o PIX que aponta o pagamento; grava = a ligacao que nao se acha pela
-- cobranca nem pelo codpix e passa para tblpagamento.codpix
create temp table tmp_pix on commit drop as
select distinct on (x.codpagamento)
    x.codpagamento,
    x.codpix,
    x.codportador,
    (not coalesce(x.codpixcob = p.codpixcob, false) and p.codpix is distinct from x.codpix) as grava
from tblpix x
join tblpagamento p on p.codpagamento = x.codpagamento
order by x.codpagamento, (not coalesce(x.codpixcob = p.codpixcob, false) and p.codpix is distinct from x.codpix) desc, x.codpix;

-- o sentido da baixa de titulos: movimento negativo (credito) = entrou
create temp table tmp_movimento on commit drop as
select codpagamento, sign(sum(total)) as s
from tblmovimentotitulo
where codpagamento is not null
  and codmovimentotituloestorno is null
  and codtipomovimentotitulo < 900
group by codpagamento;

-- 4. Os valores novos de cada pagamento
create temp table tmp_pagamento on commit drop as
select
    p.codpagamento,
    p.codpagamentoorigem,
    p.codnegocio is null and p.codportadororigem is null and p.codportadordestino is null and p.principal <> 0 as segue_original,
    coalesce(
        p.codportadordestino,
        p.codportadororigem,
        case
            when p.meio = 12 then 998                                               -- Vale Compras
            when p.meio = 91 then 202016                                            -- Encontro de Contas
            when p.meio = 92 then 202018                                            -- Acerto Folha Salarial
            when p.meio = 93 then 202065                                            -- Permuta
            when p.meio = 94 then 202035                                            -- Perda por Prazo
            when pc.codportador is not null then pc.codportador                     -- PIX da cobranca
            when px.codportador is not null then px.codportador                     -- PIX usado
            when tp.codportador is not null then tp.codportador                     -- PIX que aponta o pagamento
            when p.codmaquineta is not null then tm.codportador                     -- cartao: adquirente da maquineta
            when p.meio in (3, 4, 99) and ta.codportador is not null then ta.codportador -- cartao: adquirente do parceiro
            when p.meio = 2 then 999                                                -- cheque: Carteira
            when p.estado = 'P' then null                                           -- rascunho: o dinheiro ganha no fechamento
            when p.meio = 1 then coalesce(pdv.codportador, cx.codportador, f.legado) -- gaveta do PDV, senao caixa central
            else f.legado
        end
    ) as codportador,
    case
        when p.principal = 0 then 1
        -- venda: o pagamento da venda (saida) entra, o da compra e da
        -- devolucao (entrada) sai; o estorno ao contrario
        when p.codnegocio is not null then
            (case when n.codoperacao = 1 then -1 else 1 end) * (case when p.codportadororigem is not null then -1 else 1 end)
        -- compensacao de titulos: desde 09/10 o lado gravado e' sempre o
        -- destino, para qualquer sentido; vale o movimento dos titulos
        when p.meio = 91 and p.codperiodocolaboradoracerto is null and mv.s < 0 then 1
        when p.meio = 91 and p.codperiodocolaboradoracerto is null and mv.s > 0 then -1
        when p.codportadororigem is not null then -1
        when p.codportadordestino is not null then 1
        -- acerto do RH: saldo positivo, a empresa paga
        when p.codperiodocolaboradoracerto is not null then case when a.saldo > 0 then -1 else 1 end
        when mv.s < 0 then 1
        when mv.s > 0 then -1
        else 1
    end as sinal,
    case when p.codnegocio is not null then n.codpessoa else p.codpessoa end as codpessoa,
    case when p.codpix is null and tp.grava then tp.codpix else p.codpix end as codpix
from tblpagamento p
cross join tmp_fixo f
left join tblnegocio n on n.codnegocio = p.codnegocio
left join tblpixcob pc on pc.codpixcob = p.codpixcob
left join tblpix px on px.codpix = p.codpix
left join tmp_pix tp on tp.codpagamento = p.codpagamento
left join tmp_maquineta tm on tm.codmaquineta = p.codmaquineta
left join tmp_adquirente ta on ta.codpessoa = p.codpessoa
left join tblpdv pdv on pdv.codpdv = coalesce(p.codpdv, n.codpdv)
left join tmp_caixa cx on cx.codfilial = coalesce(p.codfilial, n.codfilial)
left join tblperiodocolaboradoracerto a on a.codperiodocolaboradoracerto = p.codperiodocolaboradoracerto
left join tmp_movimento mv on mv.codpagamento = p.codpagamento;

create unique index on tmp_pagamento (codpagamento);
analyze tmp_pagamento;

-- o contrario fora da venda sem portador gravado: o sentido oposto ao do
-- original
update tmp_pagamento c
set sinal = -o.sinal
from tmp_pagamento o
where c.codpagamentoorigem = o.codpagamento
  and c.segue_original;

-- 5. A coluna nova e os valores com sinal
alter table tblpagamento drop constraint tblpagamento_valores_check;
alter table tblpagamento drop constraint tblpagamento_motivo_check;
drop index idx_tblpagamento_codportadordestino;
drop index idx_tblpagamento_codportadororigem;
alter table tblpagamento add column codportador bigint;

-- o update reescreve todas as linhas: sem os indices ele leva minutos, com
-- eles mais de meia hora no dev. Saem (menos a chave) e voltam iguais
create temp table tmp_indice on commit drop as
select i.indexname, i.indexdef
from pg_indexes i
where i.schemaname = current_schema()
  and i.tablename = 'tblpagamento'
  and i.indexname <> 'pk_tblpagamento';

do $$
declare
    r record;
begin
    for r in select indexname from tmp_indice loop
        execute format('drop index %I', r.indexname);
    end loop;
end $$;

update tblpagamento p
set codportador = t.codportador,
    principal = t.sinal * p.principal,
    total = t.sinal * p.total,
    codpessoa = t.codpessoa,
    codpix = t.codpix
from tmp_pagamento t
where t.codpagamento = p.codpagamento;

do $$
declare
    r record;
begin
    for r in select indexdef from tmp_indice order by indexname loop
        execute r.indexdef;
    end loop;
end $$;

alter table tblpagamento
    add constraint fk_tblpagamento_tblportador foreign key (codportador) references tblportador (codportador) on update cascade;

alter table tblpagamento add constraint tblpagamento_valores_check check (
    (principal <> 0 or meio = 91)
    and juros >= 0
    and multa >= 0
    and desconto >= 0
    and total = principal + (case when principal < 0 then -1 else 1 end) * (juros + multa - desconto)
    and coalesce(valortroco, 0) >= 0
);

alter table tblpagamento add constraint tblpagamento_portador_check check (
    estado <> 'E' or codportador is not null
);

create index idx_tblpagamento_codportador_transacao on tblpagamento (codportador, transacao, codpagamento);
create index idx_tblpagamento_codpix on tblpagamento (codpix) where codpix is not null;

-- 6. As views, com a mesma saida de antes
create or replace view tblnegocioformapagamento as
select
    p.codpagamento as codnegocioformapagamento,
    p.codnegocio,
    case
        when p.codpixcob is not null then 5604
        when p.codpagarmepedido is not null then 5605
        when p.codsauruspedido is not null then 5608
        when p.codliopedido is not null then 5603
        when p.meio = 1 then 1010
        when p.meio = 2 then 1020
        when p.meio = 12 then 1030
        when p.meio = 99 and p.codmaquineta is null and p.codportador = 202046 then 5607
        else 2010
    end::bigint as codformapagamento,
    (
        (case when n.codoperacao = 1 then -1 else 1 end)
        * (p.principal + (case when p.principal < 0 then -1 else 1 end) * coalesce(p.valortroco, 0))
    )::numeric(14,2) as valorpagamento,
    p.alteracao,
    p.codusuarioalteracao,
    p.criacao,
    p.codusuariocriacao,
    p.codliopedido,
    p.codpixcob,
    p.codpagarmepedido,
    nullif(p.juros, 0) as valorjuros,
    p.valortroco,
    true as avista,
    p.meio as tipo,
    p.autorizacao,
    p.bandeira,
    p.codpixcob is not null or p.codpagarmepedido is not null or p.codsauruspedido is not null or p.codliopedido is not null as integracao,
    coalesce(m.codpessoa, po.codpessoa) as codpessoa,
    p.uuid,
    (
        (case when n.codoperacao = 1 then -1 else 1 end)
        * (p.total + (case when p.principal < 0 then -1 else 1 end) * coalesce(p.valortroco, 0))
    )::numeric(14,2) as valortotal,
    p.parcelas,
    null::numeric(14,2) as valorparcela,
    p.codtitulo,
    p.codsauruspedido,
    null::smallint as dias,
    m.serial as serialmaquineta,
    p.cmc7,
    p.chequevencimento,
    p.chequecnpj,
    p.chequeemitente,
    p.codmaquineta
from tblpagamento p
join tblnegocio n on n.codnegocio = p.codnegocio
left join tblmaquineta m on m.codmaquineta = p.codmaquineta
left join tblportador po on po.codportador = p.codportador
where p.estado <> 'C'
union all
select
    - min(np.codnegocioparcela) as codnegocioformapagamento,
    np.codnegocio,
    case np.condicao
        when 'F' then 3020
        when 'P' then 5100
        when 'B' then 4100
        when 'E' then 1099
        when 'X' then 5606
        when 'V' then 1030
        else null::integer
    end::bigint as codformapagamento,
    (sum(np.valor) - sum(np.juros))::numeric(14,2) as valorpagamento,
    max(np.alteracao) as alteracao,
    min(np.codusuarioalteracao) as codusuarioalteracao,
    min(np.criacao) as criacao,
    min(np.codusuariocriacao) as codusuariocriacao,
    null::bigint as codliopedido,
    null::bigint as codpixcob,
    null::bigint as codpagarmepedido,
    nullif(sum(np.juros), 0)::numeric(14,2) as valorjuros,
    null::numeric(14,2) as valortroco,
    false as avista,
    case np.condicao
        when 'B' then 15
        when 'X' then 16
        when 'V' then 90
        else 5
    end::smallint as tipo,
    null::character varying(40) as autorizacao,
    null::smallint as bandeira,
    false as integracao,
    null::bigint as codpessoa,
    min(np.uuid::text)::uuid as uuid,
    sum(np.valor)::numeric(14,2) as valortotal,
    count(*)::smallint as parcelas,
    min(np.valor)::numeric(14,2) as valorparcela,
    null::bigint as codtitulo,
    null::bigint as codsauruspedido,
    null::smallint as dias,
    null::character varying(50) as serialmaquineta,
    null::character varying(50) as cmc7,
    null::date as chequevencimento,
    null::character varying(14) as chequecnpj,
    null::character varying(100) as chequeemitente,
    null::bigint as codmaquineta
from tblnegocioparcela np
where np.inativo is null
group by np.codnegocio, np.condicao;

create or replace view vwnegocioformapagamentototais as
select
    x.codnegocio,
    sum(x.avista) as valorpagamentoavista,
    sum(x.aprazo) as valorpagamentoaprazo,
    sum(x.avista + x.aprazo) as valorpagamentototal
from (
    select
        p.codnegocio,
        (case when n.codoperacao = 1 then -1 else 1 end)::numeric
            * (p.principal + (case when p.principal < 0 then -1 else 1 end) * coalesce(p.valortroco, 0)) as avista,
        0::numeric as aprazo
    from tblpagamento p
    join tblnegocio n on n.codnegocio = p.codnegocio
    where p.estado <> 'C'
    union all
    select
        np.codnegocio,
        0::numeric as "numeric",
        np.valor - np.juros as "numeric"
    from tblnegocioparcela np
    where np.inativo is null
) x
group by x.codnegocio;

create or replace view tblliquidacaotitulo as
select
    coalesce(p.codliquidacaotituloantigo, p.codpagamento) as codliquidacaotitulo,
    p.transacao::date as transacao,
    p.codportador,
    p.observacoes::character varying(200) as observacao,
    p.codusuarioefetivacao as codusuario,
    p.cancelamento as estornado,
    p.codusuariocancelamento as codusuarioestorno,
    p.alteracao,
    p.codusuarioalteracao,
    p.criacao,
    p.codusuariocriacao,
    m.debito,
    m.credito,
    p.codpessoa,
    p.codpdv,
    (- p.total)::numeric(14,2) as valor,
    p.codpagamento
from tblpagamento p
join (
    select
        tblmovimentotitulo.codpagamento,
        sum(greatest(tblmovimentotitulo.total, 0))::numeric(14,2) as debito,
        sum(greatest(- tblmovimentotitulo.total, 0))::numeric(14,2) as credito
    from tblmovimentotitulo
    where tblmovimentotitulo.codpagamento is not null
      and tblmovimentotitulo.codmovimentotituloestorno is null
      and tblmovimentotitulo.codtipomovimentotitulo < 900
    group by tblmovimentotitulo.codpagamento
) m on m.codpagamento = p.codpagamento
where p.codnegocio is null
  and p.codperiodocolaboradoracerto is null
  and not exists (
      select 1
      from tblmovimentotitulo b
      where b.codpagamento = p.codpagamento
        and (b.codtituloboleto is not null or b.codboletoretorno is not null)
  );

-- todo PIX que apontava um pagamento continua achado por ele (cobranca ou codpix)
do $$
begin
    if exists (
        select 1
        from tblpix x
        join tblpagamento p on p.codpagamento = x.codpagamento
        where not coalesce(x.codpixcob = p.codpixcob, false)
          and p.codpix is distinct from x.codpix
    ) then
        raise exception 'PIX que apontava um pagamento nao se acha mais pelo pagamento';
    end if;
end $$;

-- 7. Saem as colunas antigas
alter table tblpagamento drop column motivo;
alter table tblpagamento drop column codportadororigem;
alter table tblpagamento drop column codportadordestino;
alter table tblpix drop column codpagamento;

-- 8. O Legado so' guarda o historico
update tblportador set inativo = now() where portador = 'Legado';

-- 9. Conferencias depois
do $$
begin
    if exists (select 1 from tblpagamento where codportador is null and (estado <> 'P' or meio in (12, 91, 92, 93, 94))) then
        raise exception 'Pagamento ficou sem portador';
    end if;
end $$;

commit;

analyze tblpagamento;
analyze tblpix;
analyze tblportador;
