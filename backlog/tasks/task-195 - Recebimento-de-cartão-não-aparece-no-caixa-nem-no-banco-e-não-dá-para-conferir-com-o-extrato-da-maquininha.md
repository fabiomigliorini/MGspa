---
id: TASK-195
title: >-
  Recebimento de cartão não aparece no caixa nem no banco e não dá para conferir
  com o extrato da maquininha
status: To Do
assignee: []
created_date: '2026-10-03 15:13'
updated_date: '2026-11-28 20:20'
labels:
  - contas
  - api
dependencies:
  - TASK-39
priority: medium
type: feature
ordinal: 208000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Milestone M14 do plano do fechamento de caixa (backlog/docs/doc-3 - Plano-do-fechamento-de-caixa-por-milestones.md, seção M14). Hoje o razão do portador (M10) lança dinheiro, PIX, depósito, transferência e boleto, mas não crédito/débito: a venda no cartão não aparece na adquirente, o repasse ao banco não é lançado e não há como conferir com o extrato da adquirente nem com a fatura do cartão da empresa. Escopo a definir em detalhe quando chegar a vez; ligar PortadorMovimentoService::lancar para os meios crédito e débito.

A conciliação do banco (extrato do OFX e da API do BB) é a TASK-301 e vem antes; o crédito dos cartões ficou de fora dela (28/11/2026).

### Período da maquineta (era a TASK-223, consolidada aqui em 28/11/2026)

Pedido do Fábio (13/10/2026), na investigação do painel (TASK-203): criar a tabela de movimento do período da maquineta, igual à do portador.

Hoje o período da maquineta (tblmaquinetalote) não tem tabela filha: o pagamento aponta direto para ele por duas colunas, tblpagamento.codmaquinetalote (onde o cartão entrou) e tblpagamento.codmaquinetalotecancelamento (onde o cancelamento caiu). Quem precisa do conteúdo do período lê o pagamento: MaquinetaLoteService::sistema (o sistema do borderô), ::totais, ::resumo (lista de Maquinetas e painel: período aberto com cartão) e a troca de período ao alterar a data (TASK-204, LancamentoDataService).

O período do caixa (tblportadorperiodo) tem a filha tblportadormovimento (codportadorperiodo): pagamento (tipo P), transferência (T), ajuste (A) e itens do caixa (I/M), além de tblpagamento.codportadorperiodo.

São duas conferências: o período da maquineta se confere com o borderô; o razão da adquirente, com o extrato dela.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Prazos e taxas cadastrados por adquirente/maquineta
- [ ] #2 Venda no cartão lança na adquirente por parcela, na data em que cai (D+1 débito, D+30… crédito)
- [ ] #3 Repasse da adquirente para o banco lançado como transferência
- [ ] #4 Taxas e débitos da adquirente lançados como pagamento sem documento
- [ ] #5 Fatura do cartão da empresa como período com vencimento, compras parceladas caindo nas faturas futuras
- [ ] #6 Conciliação do razão com o extrato, com importação do extrato da adquirente e da fatura
- [ ] #7 Tabela de movimento do período da maquineta, como a tblportadormovimento: o cartão e o cancelamento viram movimento do período
- [ ] #8 Conferência do borderô, lista de Maquinetas, painel e alterar data leem o movimento do período em vez do pagamento direto
- [ ] #9 Períodos que já existem ganham os movimentos dos pagamentos que apontam para eles
<!-- AC:END -->
