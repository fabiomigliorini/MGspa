---
id: TASK-332
title: Imprimir a senha do totem no PDA
status: To Do
assignee: []
created_date: '2026-12-18 22:58'
labels:
  - negocios
dependencies: []
priority: low
type: feature
ordinal: 343000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: conversa de 18/12/2026. O Fábio quer usar um PDA Android com impressora embutida como totem de senhas do xerox (TASK-323): só a tela do /totem e a impressão da senha.

Aparelho comprado para o teste: Gertec TSG810 (Android 11, térmica de 58 mm a 80 mm/s, bobina de até 40 mm, NFC), na loja oficial da Gertec no Mercado Livre, com entrega em 26–27/12/2026.

Hoje a senha sai pela API → Ably → MGprint num computador com a térmica (PDF de 80 mm). O MGprint não alcança a impressora embutida do PDA: a impressão tem que acontecer no próprio aparelho, sem a janela de impressão do Android (o cliente não vai tocar em Imprimir).

Caminhos, nesta ordem:
1. RawBT (app Android de impressão ESC/POS): a página manda a senha para ele por link e ele imprime, sem código nativo. Primeiro teste quando o aparelho chegar: se ele aceita instalar o RawBT e se o RawBT enxerga a impressora.
2. Se não der: um app Android que abre o /totem e imprime pelo kit da Gertec (GEDI, developer.gertec.com.br). Esse caminho também sabe quando acaba o papel.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 A senha tocada no totem do PDA sai na impressora dele, sem a janela de impressão do Android
- [ ] #2 A senha impressa cabe nos 58 mm, com o número, a fila e o QR
<!-- AC:END -->
