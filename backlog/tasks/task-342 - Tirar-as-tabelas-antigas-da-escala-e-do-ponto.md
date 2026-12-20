---
id: TASK-342
title: Tirar as tabelas antigas da escala e do ponto
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-20 08:59'
updated_date: '2026-12-20 10:13'
labels:
  - pessoas
dependencies: []
priority: medium
type: chore
ordinal: 353000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 4 da reestruturação da escala e do ponto (doc-12): saem tblescalasemana, tblescalaalteracao, tblescalaciente, tblpontociente, tblpontodsr, tblescaladiatotalizador e tbldiaria.ponto, e as colunas que o modelo novo não usa.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Saem tblescalaalteracao, tblpontodsr, tbldiaria.ponto e as colunas velhas da tblpontodia (codunidadenegocio, codsetor, horario, compensacao, confirmada, confirmacao, codusuarioconfirmacao)
- [ ] #2 Saem tblescalasemana, tblescalaciente, tblpontociente e tblpontodia.codescalasemana, depois da TASK-341
- [x] #3 Sai tblbatida.codcolaborador
<!-- AC:END -->
