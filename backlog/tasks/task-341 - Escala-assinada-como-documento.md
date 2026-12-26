---
id: TASK-341
title: Escala assinada como documento
status: To Do
assignee: []
created_date: '2026-12-20 08:59'
updated_date: '2026-12-24 21:44'
labels:
  - pessoas
dependencies:
  - TASK-337
priority: medium
type: feature
ordinal: 352000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 3 da reestruturação da escala e do ponto (doc-12). Quando o RH quiser, emite a escala do período (ex. o mês) como documento do módulo de Documentos, um por colaborador; os dias vão para a tblescaladia presos ao coddocumento, só para mostrar o dia que diverge do último assinado. O ciente da escala e o do espelho do ponto viram documento. Depende da TASK-337.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 A janela do dia não avisa mais "semana publicada: o colaborador dá o ciente" ao alterar um dia: desde a TASK-339 a alteração não pede ciente (pessoas/src/components/escala/DialogAlterarDia.vue, a legenda e o comentário do topo)
<!-- AC:END -->
