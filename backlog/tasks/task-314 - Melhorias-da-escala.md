---
id: TASK-314
title: Melhorias da escala
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-11 14:55'
updated_date: '2026-12-11 15:00'
labels:
  - pessoas
dependencies: []
priority: medium
type: enhancement
ordinal: 325000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Task guarda-chuva dos ajustes pedidos na escala de folgas (doc-10) depois de ela entrar em produção: cada pedido vira um critério de aceite aqui.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Janela do horário mostra as horas de cada trecho, o intervalo entre eles e os avisos (almoço menor que 1 h ou maior que 2 h, mais de 10 h no dia) enquanto se digita; o cadastro do colaborador mostra o aviso no horário padrão
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
AC #1 (11/12/2026): o EditorHorario (janela do horário padrão, do dia e da diária) mostra as horas ao lado de cada trecho, a linha "Intervalo de 2h30" entre um trecho e o outro e, quando todos os trechos estão digitados, os avisos em laranja. No cadastro do colaborador (CardHorarioPadrao), o horário com aviso troca o ícone pelo ⚠ laranja e escreve o aviso embaixo. Os avisos saem do avisosHorario de pessoas/src/utils/escala.js, cópia da regra do EscalaService::avisosDia da API (comentado nos dois lados). O aviso de menos de 11 h entre um dia e outro continua só na escala, porque precisa do dia anterior. Teste: pessoa 5912 (Gardenia), Horário padrão > lápis: 07:36–11:00 mostra 3h24, 13:30–18:30 mostra 5h, entre eles Intervalo de 2h30 e o aviso Almoço maior que 2 h; trocar 13:30 por 13:00 some o aviso. Fora da janela, o card mostra o aviso em laranja.
<!-- SECTION:NOTES:END -->
