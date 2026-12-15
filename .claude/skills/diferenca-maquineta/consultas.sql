-- SQLs para o Fábio rodar em PRODUÇÃO (não temos acesso). Troque os {MARCADORES}
-- pelos dados do cruzamento e teste a sintaxe no dev antes de entregar:
--   cat arquivo.sql | docker exec -i mgdb-mgdb-1 psql -U mgsis -d mgsis
-- Horários em Cuiabá. {DATA} = 'AAAA-MM-DD'; {NSU} sem os zeros à esquerda.

-- 1) O pagamento está lançado em algum lugar? Qualquer maquineta, inclusive cancelado.
--    Achou com estado C e indevido = true: alguém cancelou como "o cartão não passou".
--    Achou em outra maquineta (apelido): foi lançado no lugar errado (09/12: na MultVale Site).
--    Sem NSU nem autorização (a diferença só aparece no total de uma bandeira do borderô),
--    deixe só "p.total = {VALOR}": "like '%'" de NSU vazio traz o dia inteiro.
select p.codpagamento, p.estado, p.meio, p.total, p.transacao, p.codmaquineta, m.apelido,
       p.codnegocio, p.nsu, p.autorizacao, p.codmaquinetalote, p.codmaquinetalotecancelamento,
       p.cancelamento, p.indevido
  from tblpagamento p
  left join tblmaquineta m on m.codmaquineta = p.codmaquineta
 where p.transacao >= '{DATA}' and p.transacao < date '{DATA}' + 1
   and (p.nsu like '%{NSU}' or p.autorizacao ilike '{AUT}' or p.total = {VALOR})
 order by p.transacao;

-- 2) A integração (Saurus) registrou a cobrança? Parte do pedido: a cobrança cancelada antes
--    de pagar não tem tblsauruspagamento (09/12: "Cartão credit canceled · POS BOT Alfa" na
--    venda, e o cartão passado depois fora da integração).
--    statuspedido: 0 pendente, 1 processando, 2 aprovado, 3 cancelado.
--    criacao muito depois da transacao = a resposta não voltou ao caixa na hora.
--    codnegocio vazio = a cobrança foi solta da venda (cancelarIntegrado).
--    Sem NSU nem autorização, deixe só os dois "= {VALOR}" (veja o 1).
select pe.codsauruspedido, pe.status as statuspedido, pe.valortotal as valorpedido, pe.codnegocio,
       pe.criacao as criacaopedido, sp.codsauruspagamento, sp.status, sp.nsu, sp.autorizacao,
       sp.cartao, sp.valor, sp.transacao, sp.criacao
  from tblsauruspedido pe
  left join tblsauruspagamento sp on sp.codsauruspedido = pe.codsauruspedido
 where pe.criacao >= '{DATA}' and pe.criacao < date '{DATA}' + 1
   and (sp.nsu like '%{NSU}' or sp.autorizacao ilike '{AUT}'
        or pe.valortotal = {VALOR} or sp.valor = {VALOR})
 order by pe.criacao;

-- 3) Vendas do caixa em volta do horário do cartão, com as formas de pagamento.
--    {VENDA_VIZINHA} = uma venda do mesmo caixa perto do horário (sai do PDF).
select n.codnegocio, n.lancamento, n.valortotal, ns.negociostatus,
       string_agg(fp.formapagamento || ' ' || nfp.valorpagamento, ' + ' order by nfp.codnegocioformapagamento) as pagamentos
  from tblnegocio n
  join tblnegociostatus ns on ns.codnegociostatus = n.codnegociostatus
  left join tblnegocioformapagamento nfp on nfp.codnegocio = n.codnegocio
  left join tblformapagamento fp on fp.codformapagamento = nfp.codformapagamento
 where n.codpdv = (select codpdv from tblnegocio where codnegocio = {VENDA_VIZINHA})
   and n.lancamento >= '{DATA} {HORA_INICIO}' and n.lancamento < '{DATA} {HORA_FIM}'
 group by n.codnegocio, n.lancamento, n.valortotal, ns.negociostatus
 order by n.lancamento;

-- 4) Quem cancelou o pagamento e qual justificativa deu.
--    tipo 23 = cancelado no caixa (integrado); tipo 4 = registro indevido na conferência.
select a.criacao, a.tipo, a.antes, a.depois, a.justificativa, u.usuario
  from tblauditoria a
  left join tblusuario u on u.codusuario = a.codusuariocriacao
 where a.tabela = 'tblpagamento' and a.codigo = {CODPAGAMENTO}
 order by a.criacao;

-- 5) Vendas do mesmo valor perto do horário (o cliente pagou de novo?): caixa, usuário,
--    pagamentos e itens. {CODNEGOCIOS} = os codnegocio que apareceram no 1 (PIX, dinheiro…).
select n.codnegocio, n.lancamento, pdv.apelido as pdv, ns.negociostatus, n.valortotal, u.usuario,
       (select string_agg(fp.formapagamento || ' ' || nfp.valorpagamento, ' + ')
          from tblnegocioformapagamento nfp
          join tblformapagamento fp on fp.codformapagamento = nfp.codformapagamento
         where nfp.codnegocio = n.codnegocio) as pagamentos,
       (select string_agg(pr.produto || ' ' || npb.quantidade::numeric(14,2) || ' = ' || npb.valortotal, ' | ')
          from tblnegocioprodutobarra npb
          join tblprodutobarra pb on pb.codprodutobarra = npb.codprodutobarra
          join tblproduto pr on pr.codproduto = pb.codproduto
         where npb.codnegocio = n.codnegocio and npb.inativo is null) as itens
  from tblnegocio n
  join tblnegociostatus ns on ns.codnegociostatus = n.codnegociostatus
  left join tblpdv pdv on pdv.codpdv = n.codpdv
  left join tblusuario u on u.codusuario = n.codusuario
 where n.codnegocio in ({CODNEGOCIOS})
 order by n.codnegocio;

-- 6) Linha do tempo da venda: quando o item entrou e saiu (inativo) e quando o pagamento
--    entrou e foi cancelado. Venda de PDV offline: a criacao pode ser a hora do envio.
select 'item' as o_que, npb.criacao, npb.inativo as excluido, npb.alteracao, uc.usuario as criou,
       ua.usuario as alterou, pr.produto as descricao, npb.valortotal as valor
  from tblnegocioprodutobarra npb
  join tblprodutobarra pb on pb.codprodutobarra = npb.codprodutobarra
  join tblproduto pr on pr.codproduto = pb.codproduto
  left join tblusuario uc on uc.codusuario = npb.codusuariocriacao
  left join tblusuario ua on ua.codusuario = npb.codusuarioalteracao
 where npb.codnegocio = {CODNEGOCIO}
union all
select 'pagamento ' || p.estado, p.transacao, p.cancelamento, p.alteracao, uc.usuario, ua.usuario,
       'meio ' || p.meio || coalesce(' nsu ' || p.nsu, ''), p.total
  from tblpagamento p
  left join tblusuario uc on uc.codusuario = p.codusuariocriacao
  left join tblusuario ua on ua.codusuario = p.codusuariocancelamento
 where p.codnegocio = {CODNEGOCIO}
union all
select 'venda', n.lancamento, null, n.alteracao, null, null, 'total', n.valortotal
  from tblnegocio n
 where n.codnegocio = {CODNEGOCIO}
 order by 2;
