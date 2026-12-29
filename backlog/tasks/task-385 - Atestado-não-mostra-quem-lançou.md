---
id: TASK-385
title: Atestado não mostra quem lançou
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 12:44'
updated_date: '2026-12-29 12:45'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 391000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Na tela da pessoa, o card Atestados não tinha como ver quem lançou ou alterou cada atestado (pedido do Fábio em 29/12/2026, ao procurar quem lançou o atestado de 24/12 da pessoa 26634: foi o weliton, em 24/12 às 14:38). O AtestadoResource já devolve criacao/codusuariocriacao/alteracao/codusuarioalteracao; faltava o MgInfoCriacao na linha do atestado (pessoas/src/components/ponto/CardAtestados.vue).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Cada atestado da tela da pessoa tem o botão de info (MgInfoCriacao) mostrando quem lançou e quem alterou
<!-- AC:END -->
