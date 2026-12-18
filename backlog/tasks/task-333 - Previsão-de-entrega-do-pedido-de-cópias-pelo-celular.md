---
id: TASK-333
title: Previsão de entrega do pedido de cópias pelo celular
status: To Do
assignee: []
created_date: '2026-12-18 23:41'
labels:
  - negocios
dependencies:
  - TASK-324
priority: low
type: feature
ordinal: 344000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: conversa com o Luiz (TI) em 15/12/2026, no teste do pedido pelo celular no Centro (TASK-324). O cliente manda o pedido de longe e acha que em cinco minutos está pronto, mesmo pedindo 20 fotográficos ou A3, e às vezes já pagou (TASK-325). O fotográfico segura a impressora por bastante tempo, e cada loja tem uma impressora A3 só. O Luiz sugeriu limitar o que o cliente pode pedir e já pagar; o Fábio prefere dar uma previsão de entrega calculada por uma fórmula e respeitar o horário de funcionamento da loja.

O horário da loja já existe no sistema, vindo da escala (TASK-314): o padrão por dia da semana (tblunidadenegociohorario) e o da data (tblescalaabertura.horario). O setor de cópias chega à loja pelo tblsetor.codunidadenegocio.

A decidir quando fizer: a fórmula, e o que acontece com o pedido feito com a loja fechada ou perto de fechar (recusar ou jogar a previsão para o próximo dia aberto).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Todo pedido mostra uma previsão de entrega antes de ser enviado ou pago, calculada pela fila da loja e pelo tempo de cada papel (o fotográfico e o A3 seguram a impressora; uma A3 por loja)
- [ ] #2 O pedido respeita o horário de funcionamento da loja: o cliente não manda pedido contando com a loja aberta quando ela já fechou ou está para fechar
<!-- AC:END -->
