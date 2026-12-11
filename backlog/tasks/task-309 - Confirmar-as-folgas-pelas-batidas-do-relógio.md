---
id: TASK-309
title: Confirmar as folgas pelas batidas do relógio
status: To Do
assignee: []
created_date: '2026-12-11 03:05'
labels:
  - pessoas
dependencies: []
priority: medium
type: feature
ordinal: 320000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Resto da fase 4 da escala de folgas (doc-10). Hoje o gerente ou o RH confirma à mão toda folga que passou (Tirou / Não tirou). A importação mínima dos relógios Henry (TASK-307) só mostra as batidas na tela Relógios de Ponto; esta task usa as batidas para confirmar a folga e tira esse trabalho do gerente. Decidido em 10/12/2026: o sistema só olha se houve batida no dia da folga, sem calcular jornada (não vira programa de ponto da Portaria 671).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Importar as batidas sozinho, num horário agendado
- [ ] #2 Confirmar a folga pela batida: sem batida no dia, tirada; com batida, destaque para o gerente decidir; quem não bate ponto (marcação no colaborador) continua confirmado à mão
- [ ] #3 Mostrar as batidas do dia nas telas da escala
- [ ] #4 Mostrar o nome de quem bateu e não é colaborador, pelo cadastro de empregados do relógio
- [ ] #5 Inativar relógio
<!-- AC:END -->
