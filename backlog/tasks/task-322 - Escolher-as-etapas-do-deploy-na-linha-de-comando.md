---
id: TASK-322
title: Escolher as etapas do deploy na linha de comando
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-13 04:15'
updated_date: '2026-12-13 04:16'
labels:
  - api
dependencies: []
priority: low
type: feature
ordinal: 333000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
O deploy.sh pergunta etapa por etapa. Passando as etapas na linha de comando (-git, -composer, -optimize, -fila, -<app>, -tudo), ele roda só essas sem perguntar. Sem nada, continua perguntando como hoje.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Sem opção pergunta etapa por etapa, como hoje
- [x] #2 Com opções (-git, -composer, -optimize, -fila, -<app>, -tudo) roda só essas, sem perguntar, na ordem do script
- [x] #3 Opção desconhecida recusa antes de começar, mostrando as válidas
<!-- AC:END -->
