---
id: TASK-363
title: Tela de Pagamentos do contas demora e dá Tempo esgotado
status: To Do
assignee: []
created_date: '2026-12-24 16:42'
labels:
  - contas
dependencies: []
priority: medium
type: bug
ordinal: 369000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Achado nos testes da TASK-21 (24/12/2026), sem relação com a limpeza. No contas, a lista de Pagamentos (GET v1/pagamento) leva de 4 a 11 segundos por página no dev: filial 103 11,5 s, sem filtro 7,5 s, filial 101 4,1 s, medidos direto no kernel da api. O front do contas corta em 15 s; com o banco ocupado a primeira página passa disso e aparece 'Tempo esgotado. Tente novamente.' seguido de 'Erro inesperado'. Falta investigar a consulta da listagem (PagamentoService) e o plano no Postgres.
<!-- SECTION:DESCRIPTION:END -->
