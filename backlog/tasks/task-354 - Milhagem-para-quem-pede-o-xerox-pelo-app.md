---
id: TASK-354
title: Milhagem para quem pede o xerox pelo app
status: To Do
assignee: []
created_date: '2026-12-21 09:47'
updated_date: '2026-12-24 17:04'
labels:
  - negocios
dependencies: []
priority: low
type: feature
ordinal: 360000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Do estudo de preço das cópias (20/12/2026, Fábio). Quem pede pelo app de atendimento ganha milhagem: 5% do valor do pedido vira crédito em reais para o próximo pedido pelo app. Vale só para quem pede pelo app; no balcão não tem milhagem.

Junto com o desconto de 5% de quem paga no PIX pelo app (TASK-325), o app fica até uns 10% mais barato que o balcão. O desconto da faixa de quantidade aparece como desconto do app desde a TASK-353.

O crédito em reais (e não "a cada N impressões, ganha 1") vale igual para preto e branco, foto, encadernação e plastificação, sem a dúvida de qual impressão sai grátis.

Pré-requisito: o app precisa saber quem é o cliente de um pedido para o outro e guardar o saldo dele.

A decidir com o Fábio antes de implementar: validade do crédito, se o crédito também gera milhagem e se pode usar só parte do saldo.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Quem pede pelo app ganha 5% do valor do pedido como crédito para o próximo pedido pelo app
- [ ] #2 O app mostra o saldo do cliente e usa o crédito no pedido seguinte
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
24/12/2026: vai ser feita no projeto novo loja/ (Nuxt + Nuxt UI, loja.mgpapelaria.com.br), que substitui o app atendimento. O atendimento antigo está congelado desde 24/12 (só correção). Decisão do Fábio.
<!-- SECTION:NOTES:END -->
