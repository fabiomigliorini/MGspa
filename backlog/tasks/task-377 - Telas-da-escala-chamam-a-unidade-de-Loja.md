---
id: TASK-377
title: Telas da escala chamam a unidade de Loja
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-26 19:27'
updated_date: '2026-12-26 19:29'
labels:
  - pessoas
dependencies: []
priority: low
type: bug
ordinal: 383000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Nas telas da escala, o horário de funcionamento da unidade aparece como "Loja" (ex.: "Loja · horário padrão · 10h30" no Dia de todos), e a regra da casa é nunca usar "loja" na tela: usa-se a entidade (Unidade de Negócio). Achado no teste da TASK-375 com os dados da produção em 26/12/2026; o Fábio escolheu "Horário da unidade". Só o texto da tela muda: os nomes no código (DialogHorarioLoja, campo loja da API) ficam.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Dia de todos (EscalaDia): a linha "Loja" vira "Horário da unidade"
- [x] #2 Horário padrão (EscalaHorario): a linha "Loja" vira "Horário da unidade", "Na loja" vira "Na unidade" e o aviso do sábado diz "a unidade abrir"
- [x] #3 Janelas do horário (padrão e da data): o título e os textos dizem "unidade" no lugar de "loja"
<!-- AC:END -->
