---
id: TASK-357
title: Batida sem colaborador não se acerta depois de corrigir o cadastro
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-21 17:06'
updated_date: '2026-12-21 21:18'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 363000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
A batida do relógio que chega sem dono (PIS ou Número do ponto que ninguém tem no cadastro) só é ligada ao ponto na importação: a batida nova do Henry na hora em que entra, e a do Secullum quando o arquivo é importado de novo. Depois que o RH corrige o PIS ou preenche o Número do ponto, a batida antiga fica parada como "sem colaborador" (caso da Luiza e das quatro do Secullum em 21/12/2026).

Botão na tela Relógios de Ponto que varre todos os relógios e liga ao ponto as batidas sem dia que agora casam com um colaborador contratado no dia, do mesmo jeito da importação.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Botão na tela Relógios de Ponto, só para o RH, que liga ao ponto as batidas sem colaborador que agora casam pelo PIS ou pelo Número do ponto, de todos os relógios
- [x] #2 Avisa quantas batidas foram ligadas
- [x] #3 O botão fica no card Sem colaborador e avisa também quantas batidas continuam com erro desde o início do ponto
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Botão person_search no cabeçalho da tela Relógios de Ponto (POST v1/relogio-ponto/religacao, RelogioPontoService::religar): a batida do Henry sem dia, desde o início do ponto, passa pelo diasDasBatidas (dono pelo PIS no dia, cria o dia se faltar, liga e recalcula) e a do Secullum pelo casarNumeroPonto, de todos os relógios, ativos ou não. Testado no dev em transação desfeita: sem mudar o cadastro liga 0; com o PIS posto num colaborador e o número do Secullum noutro, ligou 30 + 26 batidas nos dias certos, com os totalizadores; de novo, 0.
<!-- SECTION:NOTES:END -->
