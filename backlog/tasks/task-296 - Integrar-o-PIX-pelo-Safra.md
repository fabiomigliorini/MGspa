---
id: TASK-296
title: Integrar o PIX pelo Safra
status: To Do
assignee: []
created_date: '2026-11-26 15:55'
labels:
  - api
dependencies: []
priority: high
type: feature
ordinal: 307000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
A conta da FDF para receber PIX e cartões vai ser no Safra. Hoje o sistema só gera e confere PIX pelo Banco do Brasil e pelo Sicredi: precisa da integração do PIX pelo Safra para os PDVs de xerox da FDF (TASK-292).

Como está hoje:
- O PixService escolhe a integração pelo banco do portador (numerobanco 1 = PixBbService, 748 = PixSicrediService) em transmitirPixCob, consultarPixCob e consultarPix; outro banco dá 'Sem integração definida para o Banco'. O Safra (422) entra no mesmo switch, seguindo o padrão do Sicredi (api/app/Mg/Pix/Sicredi: token, transmitirPixCob, consultarPixCob, consultarPix).
- Webhook em POST pix/webhook (PixController@webhook).
- PixService::criarPixCobPdv, sem codportador, só procura conta do BB (codbanco 1) da filial: os PDVs da FDF levam o portador PIX do Safra no tblpdv.codportadorpix, ou o fallback passa a aceitar o Safra.

Pendente de fora: conta Safra da FDF, chave PIX, credenciais e documentação da API Pix do Safra.

Origem: pedido do Fábio em 26/11/2026, durante a especificação da TASK-292 (doc-8). Prioridade alta porque a conversão da TASK-292 depende dela.
<!-- SECTION:DESCRIPTION:END -->
