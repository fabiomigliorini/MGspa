---
id: TASK-353
title: App do xerox com a tabela nova e o desconto do app
status: To Do
assignee: []
created_date: '2026-12-21 02:04'
updated_date: '2026-12-24 17:04'
labels:
  - negocios
dependencies: []
priority: high
type: feature
ordinal: 359000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Do estudo de preço das cópias (20 a 22/12/2026, Fábio). A tabela nova muda as faixas por quantidade. No balcão nada muda no sistema: os códigos continuam separados por faixa e o Fábio treina a equipe para aplicar a tabela (hoje o balcão quase não aplica a faixa). No app de atendimento a faixa é calculada sozinha e a diferença aparece ao cliente como desconto.

## Hoje
O app usa 3 faixas (A até 99, B de 100 a 499, C 500 ou mais páginas: ATENDIMENTO_FAIXA_B/C, AtendimentoPedidoService::faixa) e os papéis do config mg.atendimento têm barras só de A, B e C. Mostra só o preço final de cada arquivo.

## Escalas novas
A faixa conta pelo total de cada produto no pedido, como hoje.
- A4 preto e branco e A4 colorido (6 faixas): 1 · 2–5 · 6–20 · 21–50 · 51–100 · acima de 100
- A4 cartão, A4 fotográfico e todo A3 (5 faixas): 1–2 · 3–5 · 6–10 · 11–30 · acima de 30

O A4 usa os códigos de hoje (A a E) com as faixas novas; o preto e branco e o colorido ganham 1 código cada (F, acima de 100). O A3 tem 3 códigos por papel e ganha 2 (D e E). O Fábio cadastra os códigos novos.

## Desconto
Decisão do Fábio (20/12): o app mostra o preço cheio (o da primeira faixa) e a diferença como "desconto por pedir pelo app". A milhagem e o desconto do PIX, só do app, vêm depois (PIX: TASK-325; milhagem: TASK-354).

## Ordem
Esta task fica pronta antes de os preços novos entrarem no cadastro: o app lê o preço do cadastro e, com as faixas velhas, cobraria pedidos de até 99 páginas no preço da cópia única.

## Tabela nova (R$ por página, da 1ª à última faixa; preços de 0,25 em 0,25)
- A4 preto e branco: 1,75 · 1,50 · 1,25 · 1,00 · 0,75 · 0,50
- A4 colorido: 2,25 · 2,00 · 1,75 · 1,25 · 1,00 · 0,75
- A4 cartão: 2,75 · 2,50 · 2,25 · 2,00 · 1,75
- A4 fotográfico: 4,00 · 3,75 · 3,50 · 3,25 · 3,00
- A3 sulfite: 3,50 · 3,25 · 3,00 · 2,75 · 2,50
- A3 cartão: 10,00 · 9,50 · 9,25 · 9,00 · 8,50
- A3 fotográfico: 13,00 · 12,50 · 12,00 · 11,00 · 10,00

O escaneamento (só no balcão) segue a escala do preto e branco: 1,50 · 1,25 · 1,00 · 0,75 · 0,50 · 0,40. Encadernação (até 50 · 100 · 200 · 300 folhas): A4 7,50 · 10,00 · 15,00 · 25,00; A3 10,00 · 15,00 · 25,00. Plastificação (até 10 · acima de 10 folhas): Ofício/A4 10,00 · 8,00; A3 25,00 · 20,00. O resto da placa sobe 20%, arredondado; o "Serviço" (valor livre) fica em R$ 1,00; ajustar foto vai a 1,25.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O app cobra pelas duas escalas novas, com a faixa pelo total de cada produto no pedido
- [ ] #2 O A3 tem as 5 faixas em cada papel, com os 2 códigos novos
- [ ] #3 O app mostra o preço cheio (o da primeira faixa) e a diferença como desconto por pedir pelo app
- [ ] #4 O preto e branco e o colorido têm a 6ª faixa (acima de 100), com o código novo de cada um
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
24/12/2026: vai ser feita no projeto novo loja/ (Nuxt + Nuxt UI, loja.mgpapelaria.com.br), que substitui o app atendimento. O atendimento antigo está congelado desde 24/12 (só correção). Decisão do Fábio.
<!-- SECTION:NOTES:END -->
