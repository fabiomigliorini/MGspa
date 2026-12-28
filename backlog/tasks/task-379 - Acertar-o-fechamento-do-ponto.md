---
id: TASK-379
title: Acertar o fechamento do ponto
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-28 17:49'
updated_date: '2026-12-28 22:56'
labels:
  - pessoas
dependencies: []
priority: high
type: feature
ordinal: 385000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Erros e pedidos achados em 28/12/2026 no fechamento do primeiro período do ponto (26/11 a 25/12), decididos um a um com o Fábio. O horário solto em Ocorrências do espelho (barra curta) fica como está.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Quem tinha dois turnos na escala e só veio em um (falta ou atestado) não leva Intervalo não feito; turno único de mais de 4 h continua com os 15 min (Maria Jose, 23/12)
- [x] #2 Mais de 2:00 a mais no dia: 2:00 no banco e o resto em hora extra, com o percentual normal da convenção
- [x] #3 Diferença dentro da tolerância vai para o banco, a mais e a menos (Nelsa 21/12 +0:04, Leticia 17/12 -0:01); quem não tem banco continua desconsiderado
- [x] #4 Fechar e reabrir o ponto de um colaborador no período, na tela do colaborador; fechado, nada do período dele muda
- [x] #5 Enviar para assinar em botão separado, só com o ponto do colaborador fechado; fechar o período não envia mais os espelhos
- [x] #6 O período só fecha com todos os colaboradores fechados; senão recusa e diz quem falta
- [x] #7 Marcar o dia como conferido, por unidade, na tela do dia, com quem e quando; não trava nada
- [x] #8 Tirar o digitar batidas da tela do dia; batida se inclui na janela do dia
- [x] #9 Card Batida ímpar no topo da tela do colaborador, com a quantidade e os dias
- [x] #10 A hora trabalhada sem intervalo, ou sem as 11 h de descanso, vai inteira para o saldo, sem Desconsiderado; o Intervalo não feito e a Interjornada continuam à parte (Arthur 22/12: banco +1:05)
- [x] #11 Tolerância de 15 min nos limites de 4 h e 6 h do intervalo e no aviso Mais de 6 h direto (Arthur 22/12, 6:05: intervalo não feito 0:15, não 1:00)
- [x] #12 O botão Usar a sugestão das Contas do dia passa a se chamar Recalcular
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
28/12/2026 — Reaberta a pedido do Fábio (Arthur, 22/12: trabalhou 12:03–18:08 direto, escala 13:00–18:00; o ponto sugeria banco +0:05, Desconsiderado +1:00 e Intervalo não feito 1:00, e o RH corrigia à mão dia por dia para banco +1:05). Causa: no PontoApuracaoService o almoço curto e a interjornada tiravam do saldo, como desconsiderado, a mesma hora lançada à parte, como se ele não tivesse trabalhado; a indenização do intervalo e a hora trabalhada são devidas as duas. Saiu o desconsiderado dos dois: a hora fica no saldo, e o intervalo e a interjornada continuam à parte. Tolerância de 15 min (TOLERANCIA_INTERVALO, decidida pelo Fábio) nos limites de 4 h e 6 h do intervalo e no aviso Mais de 6 h direto (o aviso de intervalo maior que 2 h continua com 10 min, FOLGA_AVISO). Arthur 22/12 passa a: banco +1:05 e intervalo não feito 0:15. Botão Usar a sugestão das Contas do dia (DialogContasDia.vue) virou Recalcular; faz o mesmo: apaga a correção e volta à conta do ponto. doc-10 (Almoço curto) acertado.

28/12/2026 — Testado no dev com batidas simuladas sobre o contexto do Arthur (cálculo puro, sem gravar): 6:05 direto dá banco +1:05 e intervalo 0:15; 6:15 dá 0:15 sem aviso; 6:19 dá 1:00 com o aviso Mais de 6 h direto de 19 min; 4:15 sem intervalo e 4:16 com 0:15; interjornada de 3:30 fica à parte e as 8 h do dia ficam inteiras no saldo. Na prod, o Luiz e o Arthur já estão com o ponto fechado no período 26/11 a 25/12 (o Arthur com as correções à mão); fechado não muda.
<!-- SECTION:NOTES:END -->
