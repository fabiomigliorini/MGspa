---
id: TASK-325
title: Pedido do xerox pago por PIX antes de chegar
status: To Do
assignee:
  - '@fabio'
created_date: '2026-12-15 03:17'
updated_date: '2026-12-24 17:04'
labels:
  - negocios
dependencies:
  - TASK-324
  - TASK-296
priority: low
type: feature
ordinal: 336000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 3 de 3 das senhas do xerox (fase 1: TASK-323; fase 2: TASK-324). Depende do PIX pelo Safra (TASK-296).

Decisões (14/12/2026):
- O pedido pago por PIX ainda em casa é impresso antes de o cliente chegar.
- Ao chegar, o cliente toca 'Já estou na loja' e ganha uma senha de retirada, numa fila própria com meta de espera curta (ex.: 2 min).
- Produção: o pedido pago entra na fila do rápido ou do normal (pela mesma regra de acabamento e limite de páginas da fase 2), como uma senha de quem está fora da loja, e o atendente o pega na Fila (15/12: o 'Chamar próxima' saiu; o atendente toca na senha que quer). Feito, o botão Pronto o põe no grupo Prontos (TASK-324).
- Conferência com valor diferente do PIX pago: o atendente não imprime e liga para o celular do pedido. O pedido fica parado até combinarem.
- Acerto da diferença: se faltou, a página do pedido gera um PIX só da diferença, e o pedido volta a ser impresso depois que o cliente paga. Se sobrou, a loja devolve no balcão.
- Desistência: antes de imprimir, o cliente cancela pela página do pedido e o PIX é devolvido pela API do PIX do Safra. Depois de impresso, não cancela mais: o pedido fica guardado na loja até ele vir. Hoje nenhuma integração de PIX (BB, Safra, Sicredi) pede devolução pela API; o sistema só registra a devolução que chega (PixDevolucao). A devolução pelo Safra entra nesta task.
- Devolução nas APIs (pesquisa de 15/12/2026): o BB (API v2) e o Sicredi documentam a devolução. O Safra não tem manual público, mas segue o padrão do Banco Central (PUT /pix/{e2eid}/devolucao/{id}, escopo pix.write, que a credencial da FDF tem). Decisão do Fábio: considerar resolvido nos três bancos e conferir nos testes. O sistema já guarda o e2eid (tblpix), e a tblpixdevolucao tem os campos do padrão.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Quem paga o pedido no PIX pelo app tem 5% de desconto, mostrado como desconto do app
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Estudo de preço das cópias (20/12/2026, Fábio): o desconto do PIX é só de quem paga pelo app (no balcão não tem), 5% sobre o pedido, e soma com a milhagem de 5% de quem pede pelo app (TASK-354).

24/12/2026: vai ser feita no projeto novo loja/ (Nuxt + Nuxt UI, loja.mgpapelaria.com.br), que substitui o app atendimento. O atendimento antigo está congelado desde 24/12 (só correção). Decisão do Fábio. Voltou de In Progress para To Do: nada desta fase estava programado (o 'Já estou na loja' entrou com a TASK-324, commit 376a8e8e4).
<!-- SECTION:NOTES:END -->
