---
id: TASK-341
title: Escala assinada como documento
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-20 08:59'
updated_date: '2026-12-28 20:15'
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
- [x] #2 O espelho do ponto se assina como documento: Enviar para assinar emite, com o QR code e a mensagem no card Cientes, e ele aparece em Meus documentos; a pessoa vê e assina o próprio PDF do espelho; reabrir o ponto cancela o que falta assinar
<!-- AC:END -->
