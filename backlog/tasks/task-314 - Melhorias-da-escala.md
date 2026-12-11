---
id: TASK-314
title: Melhorias da escala
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-11 14:55'
updated_date: '2026-12-11 15:15'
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
- [x] #2 Horário padrão diferente por dia da semana (hoje só o sábado pode ser diferente de segunda a sexta)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
AC #1 (11/12/2026): o EditorHorario (janela do horário padrão, do dia e da diária) mostra as horas de cada trecho, o intervalo e os avisos enquanto se digita; no cadastro do colaborador (CardHorarioPadrao), o horário com aviso troca o ícone pelo ⚠ laranja e escreve o aviso embaixo. Os avisos saem do avisosHorario de pessoas/src/utils/escala.js, cópia da regra do EscalaService::avisosDia da API (comentado nos dois lados). O aviso de menos de 11 h entre um dia e outro continua só na escala, porque precisa do dia anterior. Primeira versão no commit a4efde4cc; ele achou feia (horas desalinhadas, o aviso mudando o tamanho da janela). Refeito: entrada e saída com o texto no centro, as horas de cada trecho num campo desabilitado Horas ao lado da saída, o total do dia num campo desabilitado Total embaixo da mesma coluna, o intervalo escrito embaixo da saída (Intervalo 2h01) e os avisos à esquerda do Total, na linha que já existe, então a janela não muda de tamanho ao digitar. Teste: pessoa 5912 (Gardenia), Horário padrão > lápis: 08:00–11:30 e 13:31–18:24 mostram 3h30, 4h53, Intervalo 2h01, Total 8h23 e o aviso Almoço maior que 2 h; trocar 13:31 por 13:30 some o aviso sem a janela mexer.

AC #2 (11/12/2026): ele escolheu um horário para cada dia de segunda a sábado, com um botão para copiar do dia anterior (em vez de um horário base com exceções). tblcolaboradorhorario.sabado virou diasemana (1 segunda … 6 sábado, como o dayOfWeekIso) em api/database/escala_horario_dia.sql, que já rodou no dev: o horário que existia é repetido de segunda a sexta, e o sábado fica com o de sábado ou, se não tinha, com o de segunda a sexta (era o que a escala usava), então a escala monta igual a antes. A API devolve e recebe dias = {1: [...], …, 6: [...]}; montagem do rascunho, janela do dia e Usar o horário padrão pegam o horário do próprio dia. No cadastro do colaborador, dias seguidos com o mesmo horário ficam numa linha (Segunda a sexta, Sábado). Na janela, os seis dias rolam entre o título e os botões; do segundo dia em diante, o botão de copiar (content_copy) copia os trechos do dia anterior. Teste: pessoa 5912 > Horário padrão > lápis: digitar segunda, copiar em terça a sexta, mudar a sexta, salvar; o card mostra Segunda a quinta, Sexta e Sábado. Depois Montar rascunho de uma semana da unidade dela: a sexta sai com o horário da sexta.
<!-- SECTION:NOTES:END -->
