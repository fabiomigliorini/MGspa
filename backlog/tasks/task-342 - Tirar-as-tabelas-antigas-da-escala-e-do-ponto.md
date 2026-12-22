---
id: TASK-342
title: Tirar as tabelas antigas da escala e do ponto
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-20 08:59'
updated_date: '2026-12-22 17:10'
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
- [x] #4 Ponto começa no PONTO_INICIO do .env (16/12/2026): relatório, banco de horas e apuração do 1º período começam nele
- [x] #5 Importação do relógio e dos arquivos do Secullum deixa de fora a batida de antes do início do ponto, e o aviso diz quantas
<!-- AC:END -->
