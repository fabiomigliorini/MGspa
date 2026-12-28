---
id: TASK-381
title: Ponto fechado ainda deixa mudar o DSR e não aparece na tela do dia
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-28 20:48'
updated_date: '2026-12-28 20:58'
labels:
  - pessoas
dependencies: []
priority: high
type: bug
ordinal: 387000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Relato do Fábio em 28/12/2026, logo depois de fechar o ponto do Luiz no período 26/11 a 25/12.

1. Na janela do dia 23/12 do Luiz, com o ponto dele fechado, o RH conseguiu marcar e desmarcar Desconta o DSR. Fechado, o servidor tem que recusar qualquer alteração e a tela não pode oferecer a opção.
Causa: a marca do DSR (PontoDecisaoService::diaDoDsr e o podedsr do PontoVisaoService::dia) conferia só o período do domingo da semana (27/12, do período 26/12 a 25/01, aberto), decisão da TASK-375. A marca deixada no Luiz em 23/12 ficou 'não desconta', o mesmo que o ponto marcava (só atraso), e não muda conta nenhuma.

2. Na tela do dia da escala, nada mostra que o ponto do colaborador já está fechado (a tela do mês tem o cadeado ao lado do nome desde a TASK-379).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Com o ponto do colaborador fechado no período do dia, o servidor recusa marcar e desfazer o DSR do dia, mesmo com o período do domingo aberto
- [x] #2 A janela do dia fechado não oferece marcar nem desfazer o DSR: só mostra o que vale
- [x] #3 A tela do dia mostra o cadeado ao lado do nome de quem está com o ponto fechado naquele dia
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Servidor: PontoDecisaoService::diaDoDsr recusa com o ponto fechado em qualquer dia entre o dia e o domingo da semana (recusaPeriodoFechado); o podedsr do PontoVisaoService::dia leva o !fechado do dia. Janela do dia: o toggle do DSR só aparece com podedsr (o desfazer já seguia). Tela do dia: PontoVisaoService::diaTodos devolve fechado (o fechadoate da apuração) e o EscalaDia mostra o cadeado depois do nome, com o nome encurtando para os ícones ficarem à vista; legenda ganha 'ponto fechado'.
<!-- SECTION:NOTES:END -->
