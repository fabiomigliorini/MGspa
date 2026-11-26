---
id: TASK-296
title: Integrar o PIX pelo Safra
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-11-26 15:55'
updated_date: '2026-11-26 22:08'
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

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Implementação (26/11/2026), no molde do Sicredi:
- api/app/Mg/Pix/Safra: PixSafraApiService (token OAuth2 client_credentials com Basic bbclientid:bbclientsecret, PUT/GET /cob/{txid}, GET /pix, certificado mTLS em toda chamada) e PixSafraService (token em cache pela metade do expires_in, erro no padrão BACEN, importa os PIX recebidos).
- PixService: case 422 em transmitirPixCob, consultarPixCob, consultarPix e pdf.
- config/services.php 'safra' lê SAFRA_URL_OAUTH, SAFRA_URL_PIX, SAFRA_CERTIFICADO, SAFRA_CERTIFICADO_KEY e SAFRA_CERTIFICADO_SENHA.
- criarPixCobPdv sem mudança: o PDV já manda o PIX padrão do dispositivo (tblpdv.codportadorpix) como codportador; o fallback do BB só vale para PDV sem PIX padrão. Os PDVs da FDF levam o portador Safra da FDF como PIX padrão.
- Portador Safra da FDF: banco 422 (codbanco 65), pixdict = chave PIX, bbclientid/bbclientsecret = credenciais da API (mesmas colunas que o Sicredi usa, por SQL).

Pendências (26/11/2026): o Fábio pediu no Safra a documentação da API Pix e as credenciais; o banco leva 2 dias úteis (previsão: 30/11/2026). Retomar com o material:
- Manual da API de Recebimento Pix do Safra e credenciais de homologação: Client ID, Client Secret e certificado (a Kobana, que integra com o Safra, diz que o banco pede esses três para o PIX).
- O código acima foi escrito pelo padrão da API Pix do Banco Central, sem o manual. Conferir com ele:
  - URLs do token e do Pix. A API de boleto do Safra (ACBrBoletoW_Safra.pas, no ACBr) fica em https://api.safranegocios.com.br/gateway (homologação: api-hml.safranegocios.com.br), com o token em /gateway/v1/oauth2/token. O PIX pode estar no mesmo gateway.
  - Formato do token: o código usa client_credentials com Basic client_id:secret; o boleto do Safra usa grant_type=password com client_id, username e password no corpo.
  - Escopos; origem do certificado (portal do banco ou e-CNPJ); se ele vale para a conta ou para o CNPJ (no código é um só, no .env).
  - Cabeçalho Safra-Correlation-ID: o boleto do Safra manda em toda chamada.
  - Formato de erro: o boleto devolve violacoes (codigo, razao, propriedade, valor), ou codigo/mensagem, ou code/message.
  - Se a cob devolve pixCopiaECola: o retorno do boleto do Safra não traz o EMV (código do ACBr e relato no fórum). Sem ele o PDV fica sem QR Code.
- O ACBr oficial não tem PIX do Safra. O 'Manual_API de Recebimento Pix Safra V2.18 jan26' e o ACBrPIXPSPSafra.pas de um usuário estão só no fórum do ACBr (tópico 89847), que pede login.
<!-- SECTION:NOTES:END -->
