---
id: TASK-344
title: Escala não aceita turno que passa da meia-noite
status: To Do
assignee: []
created_date: '2026-12-20 10:39'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 355000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Um turno como 22:00–02:00 é recusado em Alterar o dia ("termina antes de começar"): entrada e saída são gravadas na data do dia (PontoDiaService::salvarTurnos, EscalaDiaService::normalizaTurnos). A tblpontodiahorario já guarda timestamp, mas o resto não acompanha: as batidas se arrumam em ordem cronológica e a de até as 5h vai para o dia anterior pela virada (PontoApuracaoService::VIRADA), então a batida da madrugada de um turno noturno não cai no dia certo sem remodelar a leitura das batidas. Decidido em 20/12/2026, na revisão da TASK-339: fica de fora até virar problema. O doc-12 foi ajustado para dizer que hoje o turno termina no mesmo dia.
<!-- SECTION:DESCRIPTION:END -->
