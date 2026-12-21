---
id: TASK-353
title: App do xerox com a tabela nova e o desconto do app
status: To Do
assignee: []
created_date: '2026-12-21 02:04'
labels:
  - negocios
dependencies: []
priority: high
type: feature
ordinal: 359000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Do estudo de preço das cópias (20/12/2026, Fábio). A tabela nova muda as faixas por quantidade. No balcão nada muda no sistema: os códigos continuam separados por faixa e o Fábio treina a equipe para aplicar a tabela (hoje o balcão quase não aplica a faixa). No app de atendimento a faixa é calculada sozinha e a diferença aparece ao cliente como desconto.

## Hoje
O app usa 3 faixas (A até 99, B de 100 a 499, C 500 ou mais páginas: ATENDIMENTO_FAIXA_B/C, AtendimentoPedidoService::faixa) e os papéis do config mg.atendimento têm barras só de A, B e C. Mostra só o preço final de cada arquivo.

## Escalas novas
A faixa conta pelo total de cada produto no pedido, como hoje.
- A4 preto e branco e A4 colorido: 1 · 2–5 · 6–20 · 21–50 · acima de 50
- A4 cartão, A4 fotográfico e todo A3: 1–2 · 3–5 · 6–10 · 11–30 · acima de 30

O A4 usa os 5 códigos de hoje (A a E) com as faixas novas. O A3 tem 3 códigos por papel e ganha 2 (o Fábio cadastra).

## Desconto
Decisão do Fábio (20/12): o app mostra o preço cheio (o da primeira faixa) e a diferença como "desconto por pedir pelo app". A milhagem e o desconto do PIX, só do app, vêm depois (PIX: TASK-325).

## Ordem
Esta task fica pronta antes de os preços novos entrarem no cadastro: o app lê o preço do cadastro e, com as faixas velhas, cobraria pedidos de até 99 páginas no preço da cópia única.

## Tabela nova (R$ por página, da 1ª à 5ª faixa)
- A4 preto e branco: 1,30 · 1,25 · 1,15 · 1,00 · 0,80
- A4 colorido: 1,60 · 1,55 · 1,45 · 1,30 · 1,05
- A4 cartão: 2,60 · 2,50 · 2,40 · 2,30 · 2,00
- A4 fotográfico: 3,90 · 3,80 · 3,60 · 3,50 · 3,20
- A3 sulfite: 3,30 · 3,10 · 3,00 · 2,90 · 2,70
- A3 cartão: 10,50 · 10,00 · 9,50 · 9,00 · 7,00
- A3 fotográfico: 13,00 · 12,50 · 12,00 · 10,50 · 9,00

Encadernação, plastificação e o resto da placa sobem 20%, arredondado; o "Serviço" (valor livre) fica em R$ 1,00.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O app cobra pelas duas escalas novas, com a faixa pelo total de cada produto no pedido
- [ ] #2 O A3 tem as 5 faixas em cada papel, com os 2 códigos novos
- [ ] #3 O app mostra o preço cheio (o da primeira faixa) e a diferença como desconto por pedir pelo app
<!-- AC:END -->
