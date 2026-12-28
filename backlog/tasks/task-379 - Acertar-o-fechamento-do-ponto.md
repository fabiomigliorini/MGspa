---
id: TASK-379
title: Acertar o fechamento do ponto
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-28 17:49'
updated_date: '2026-12-28 20:06'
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
<!-- AC:END -->
