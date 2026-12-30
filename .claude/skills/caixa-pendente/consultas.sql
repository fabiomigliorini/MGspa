-- Consultas para resolver caixa pendente. Rodam em PRODUÇÃO, só leitura, com o usuário claude_ro.
-- Copie o bloco para um arquivo no scratchpad, troque os {MARCADORES} e rode:
--   docker run --rm -i --network host -v /home/usuario/.pgpass:/root/.pgpass:ro postgres:14.1-alpine \
--     psql -h 10.2.3.203 -U claude_ro -d mgsis < arquivo.sql
-- {CODFILIAL}: 102 = Botânico (tblfilial). {PERIODO}: codportadorperiodo.
-- Horários em Cuiabá. Valores do dinheiro com sinal: entrada +, saída -.

-- 1) Pendentes da filial: período com fim e sem fechamento. Rode no começo e depois de cada
--    "feito". O que está pendente só porque o anterior está pendente aparece aqui com
--    diferença dentro da tolerância.
select p.portador, p.codportador, pp.codportadorperiodo id,
       to_char(pp.inicio, 'DD/MM HH24:MI:SS') inicio, to_char(pp.fim, 'DD/MM HH24:MI:SS') fim,
       pp.saldoinicial, pp.saldofinal, pp.diferenca, p.tolerancia,
       pp.contagemfinal is null and pp.contagemitensfinal is null sem_contagem
  from tblportadorperiodo pp
  join tblportador p on p.codportador = pp.codportador
 where p.codfilial = {CODFILIAL} and p.tipo = 'E'
   and pp.fim is not null and pp.fechamento is null
 order by p.portador, pp.inicio;

-- 2) Períodos de um caixa, com o contado e o movimento. contini/contfin = cédulas e moedas
--    mais os itens (fichas de recarga contam como cédula). st: F fechado, P pendente, A aberto.
--    Falta num dia e sobra do mesmo tamanho no seguinte = contagem errada no meio (passo 3).
with pp as (
  select * from tblportadorperiodo
   where codportador = {CODPORTADOR} and inicio >= '{DESDE}'
), c as (
  select pp.codportadorperiodo,
    (select coalesce(sum(k::numeric * v::numeric), 0)
       from jsonb_each_text(case when jsonb_typeof(pp.contageminicial) = 'object' then pp.contageminicial else '{}'::jsonb end) e(k, v))
    + (select coalesce(sum((i->>'preco')::numeric * (i->>'quantidade')::numeric), 0)
       from jsonb_each(case when jsonb_typeof(pp.contagemitensinicial) = 'object' then pp.contagemitensinicial else '{}'::jsonb end) t(k, arr),
            jsonb_array_elements(t.arr) i) contini,
    (select coalesce(sum(k::numeric * v::numeric), 0)
       from jsonb_each_text(case when jsonb_typeof(pp.contagemfinal) = 'object' then pp.contagemfinal else '{}'::jsonb end) e(k, v))
    + (select coalesce(sum((i->>'preco')::numeric * (i->>'quantidade')::numeric), 0)
       from jsonb_each(case when jsonb_typeof(pp.contagemitensfinal) = 'object' then pp.contagemitensfinal else '{}'::jsonb end) t(k, arr),
            jsonb_array_elements(t.arr) i) contfin,
    (select coalesce(sum(valor), 0) from tblportadormovimento m
      where m.codportadorperiodo = pp.codportadorperiodo and m.inativo is null
        and coalesce(m.estado, 'E') <> 'C') mov
  from pp
)
select pp.codportadorperiodo id, to_char(pp.inicio, 'DD/MM HH24:MI') ini, to_char(pp.fim, 'DD/MM HH24:MI') fim,
       case when pp.fechamento is not null then 'F' when pp.fim is not null then 'P' else 'A' end st,
       pp.saldoinicial si, c.contini, c.mov, pp.saldofinal sf, c.contfin, pp.diferenca dif
  from pp join c using (codportadorperiodo)
 order by pp.inicio;

-- 3) A contagem nota a nota de um caixa, para comparar com os dias vizinhos. Uma nota ou moeda
--    que some num dia só (29/12: nenhuma nota de R$ 2 em 19/12, 13 em 18/12 e 26 em 21/12)
--    é a contagem que esqueceu aquela nota. R$ 1 é moeda.
select codportadorperiodo id, to_char(fim, 'DD/MM HH24:MI:SS') fim, contagemfinal, contagemitensfinal,
       to_char(alteracao, 'DD/MM HH24:MI') alteracao, codusuarioalteracao
  from tblportadorperiodo
 where codportador = {CODPORTADOR} and inicio >= '{DESDE}'
 order by inicio;

-- 4) Transferências fora do fluxo normal na filial (Troco -> Caixa -> Central -> Financeiro).
--    Do Central para um caixa é quase sempre lançamento invertido. estado C = já cancelada.
with t as (
  select m.codportadormovimento id, m.transacao, m.estado, -m.valor valor,
         o.portador de, d.portador para, m.codportadorperiodo per_de, par.codportadorperiodo per_para,
         left(coalesce(m.observacoes, m.justificativa, ''), 50) obs, u.usuario
    from tblportadormovimento m
    join tblportador o on o.codportador = m.codportador
    join tblportadormovimento par on par.codportadormovimento = m.codportadormovimentopar
    join tblportador d on d.codportador = par.codportador
    left join tblusuario u on u.codusuario = m.codusuariocriacao
   where m.tipo = 'T' and m.valor < 0 and m.inativo is null and m.transacao >= '{DESDE}'
     and (o.codfilial = {CODFILIAL} or d.codfilial = {CODFILIAL})
     and not (
           (o.portador ilike 'Troco%' and d.portador ilike 'Caixa%' and d.portador not ilike 'Caixa Central%' and d.portador not ilike 'Caixa Financeiro%')
        or (o.portador ilike 'Caixa%' and o.portador not ilike 'Caixa Central%' and o.portador not ilike 'Caixa Financeiro%' and d.portador ilike 'Caixa Central%')
        or (o.portador ilike 'Caixa Central%' and d.portador ilike 'Caixa Financeiro%')
     )
)
select id, to_char(transacao, 'DD/MM HH24:MI:SS') quando, coalesce(estado, '') e, valor, de, para,
       per_de, per_para, obs, usuario
  from t
 order by transacao;

-- 5) As transferências e os itens de um período (tudo menos venda), com o outro lado.
--    criado muito depois da transacao = lançado depois, com data para trás.
select m.codportadormovimento id, to_char(m.transacao, 'DD/MM HH24:MI:SS') quando, m.tipo t,
       coalesce(m.estado, '') e, m.valor, pp.portador contra, par.codportadorperiodo per_contra,
       left(coalesce(m.observacoes, m.justificativa, ''), 60) obs, u.usuario,
       to_char(m.criacao, 'DD/MM HH24:MI') criado
  from tblportadormovimento m
  left join tblportadormovimento par on par.codportadormovimento = m.codportadormovimentopar
  left join tblportador pp on pp.codportador = par.codportador
  left join tblusuario u on u.codusuario = m.codusuariocriacao
 where m.codportadorperiodo = {PERIODO} and m.tipo <> 'P' and m.inativo is null
 order by m.transacao, m.codportadormovimento;

-- 6) As vendas do período por forma de pagamento, inclusive o que o PDV do caixa recebeu em
--    cartão e PIX (vão para outros portadores). meio: 1 dinheiro, 3 crédito, 4 débito, 12 vale,
--    17 PIX. pix_sem_banco > 0 ou cartao_sem_lote > 0 = olhar de perto. estado C = cancelado.
--    {CODPDV}: o PDV do caixa (o codpdv dos pagamentos em dinheiro dele).
with per as (select * from tblportadorperiodo where codportadorperiodo = {PERIODO})
select pg.codpdv, pg.meio, coalesce(pg.estado, '') e, pg.codportador, count(*) n,
       sum(pg.total) total, sum(pg.valortroco) troco,
       count(*) filter (where pg.meio = 17 and pg.codpix is null and pg.codpixcob is null) pix_sem_banco,
       count(*) filter (where pg.meio in (3, 4) and pg.codmaquinetalote is null) cartao_sem_lote
  from tblpagamento pg, per
 where (pg.codpdv = {CODPDV} or pg.codportador = per.codportador)
   and pg.transacao between per.inicio and per.fim
 group by 1, 2, 3, 4
 order by 1, 2, 3, 4;

-- 7) Lotes da maquineta do caixa: informado (borderô) x sistema. Diferença aqui é da skill
--    diferenca-maquineta, não deste roteiro. {CODMAQUINETA}: tblpagamento.codmaquineta das
--    vendas em cartão do PDV.
select codmaquinetalote, to_char(abertura, 'DD/MM HH24:MI') abertura, to_char(fim, 'DD/MM HH24:MI') fim,
       quantidadeinformada qi, totalinformado ti, quantidadesistema qs, totalsistema ts,
       totalinformado - totalsistema dif
  from tblmaquinetalote
 where codmaquineta = {CODMAQUINETA} and abertura >= '{DESDE}'
 order by abertura;

-- 8) Venda a venda em dinheiro no período: total, troco e as outras formas da mesma venda.
--    Troco maior que o que a nota permite, venda cancelada com o dinheiro, recebimento de título.
with per as (select * from tblportadorperiodo where codportadorperiodo = {PERIODO})
select to_char(pg.transacao, 'DD/MM HH24:MI') q, pg.codnegocio neg, n.valortotal vtot, pg.total,
       pg.valortroco troco, m.valor mov, coalesce(pg.estado, '') e, n.codnegociostatus st,
       (select string_agg(p2.meio || ':' || p2.total, ' ') from tblpagamento p2
         where p2.codnegocio = pg.codnegocio and p2.codpagamento <> pg.codpagamento
           and coalesce(p2.estado, '') <> 'C') outros,
       pg.codtitulo tit, left(pe.fantasia, 22) cliente, left(coalesce(pg.justificativa, ''), 30) just,
       u.usuario
  from tblpagamento pg
  join per on pg.transacao between per.inicio and per.fim
  left join tblportadormovimento m on m.codpagamento = pg.codpagamento and m.inativo is null
  left join tblnegocio n on n.codnegocio = pg.codnegocio
  left join tblpessoa pe on pe.codpessoa = coalesce(n.codpessoa, pg.codpessoa)
  left join tblusuario u on u.codusuario = pg.codusuariocriacao
 where pg.codportador = per.codportador and pg.meio = 1
 order by pg.transacao;

-- 9) Vendas a prazo e na entrega da filial sem confissão de dívida assinada, com o título.
--    condicao: F fechamento, P crediário, B boleto, E pagamento na entrega, X PIX a receber,
--    V vale. Título de entrega em aberto pode ter sido pago no malote (29/12: o título de 33,18
--    veio com R$ 50 e o troco de 16,82 saiu de um caixa).
select n.codnegocio, to_char(n.lancamento, 'DD/MM HH24:MI') lanc, pdv.apelido pdv,
       left(pe.fantasia, 28) cliente, n.valortotal total, np.condicao c, np.valor parcela,
       to_char(np.vencimento, 'DD/MM') venc, np.codtitulo, t.saldo saldo_tit,
       n.confissao is not null confissao, u.usuario
  from tblnegocio n
  join tblnegocioparcela np on np.codnegocio = n.codnegocio and np.inativo is null
  left join tblpessoa pe on pe.codpessoa = n.codpessoa
  left join tblpdv pdv on pdv.codpdv = n.codpdv
  left join tbltitulo t on t.codtitulo = np.codtitulo
  left join tblusuario u on u.codusuario = n.codusuario
 where n.codfilial = {CODFILIAL} and n.codnegociostatus = 2
   and n.lancamento between '{DESDE}' and '{ATE}'
   and np.condicao <> 'F' and (n.confissao is null or np.condicao = 'E')
 order by n.lancamento;

-- 10) O que mudou desde {DESDE_HORA} nos caixas da filial (conferir o "feito"): lançamento novo,
--     cancelado ou editado, e período fechado, unificado ou com a tolerância mexida.
select m.codportadormovimento id, p.portador, m.codportadorperiodo per,
       to_char(m.transacao, 'DD/MM HH24:MI:SS') quando, m.tipo t, coalesce(m.estado, '') e, m.valor,
       left(coalesce(m.observacoes, m.justificativa, ''), 60) obs, u.usuario,
       to_char(m.criacao, 'DD/MM HH24:MI') criado, to_char(m.alteracao, 'DD/MM HH24:MI') alterado
  from tblportadormovimento m
  join tblportador p on p.codportador = m.codportador
  left join tblusuario u on u.codusuario = m.codusuariocriacao
 where p.codfilial = {CODFILIAL} and p.tipo = 'E' and m.tipo <> 'P'
   and (m.criacao >= '{DESDE_HORA}' or m.alteracao >= '{DESDE_HORA}')
 order by m.criacao, m.codportadormovimento;
