---
id: TASK-378
title: Planejar a distribuição da nota do fornecedor entre as filiais
status: To Do
assignee: []
created_date: '2026-12-27 23:45'
labels:
  - estoque
dependencies: []
priority: low
type: feature
ordinal: 384000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: TASK-365 (Pedido de compra no sistema, conferido com a nota do fornecedor), em 27/12/2026, a pedido do Fábio.

Hoje a distribuição é a planilha de distribuição do saldo do depósito da marca: um .xlsx gravado na pasta pública pelo botão do detalhe da marca, que diz quanto do depósito mandar para cada filial. A ideia: quando a nota do fornecedor entra (NF-e de terceiro), o sistema planeja quanto mandar para cada filial, amarrado à nota, e o usuário ajusta e confirma. O planejamento da distribuição anda junto com o da compra (TASK-365).

Usar IA para planejar a compra e a distribuição do saldo.

## Levantamento
- DistribuicaoService::criarPlanilhaDistribuicaoSaldoDeposito (api/app/Mg/Estoque/MinimoMaximo/DistribuicaoService.php:299-556): cálculo e montagem do .xlsx, gravado em config mg.paths.transferencia (.env TRANSFERENCIA_PATH). Rota: PUT v1/marca/{id}/planilha/distribuicao-saldo-deposito.
- 27/12/2026: o código é o mesmo do backend antigo (o laravel/ do MGspa); no dev gerou certo (Tilibra: 8 páginas).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Quando a nota do fornecedor entra, o sistema sugere quanto mandar para cada filial, e o usuário ajusta e confirma
<!-- AC:END -->
