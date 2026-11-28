---
id: TASK-296
title: Integrar o PIX pelo Safra
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-11-26 15:55'
updated_date: '2026-11-28 13:03'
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
- api/app/Mg/Pix/Safra: PixSafraApiService (token OAuth2 client_credentials com Basic bbclientid:bbclientsecret, PUT/GET /cob/{txid}, GET /pix, com o e-CNPJ da filial do portador em toda chamada: o mesmo arquivo das notas, via CertificadoService::opcoesCurlMTls, sem cópia) e PixSafraService (token em cache pela metade do expires_in, erro no padrão BACEN, importa os PIX recebidos).
- PixService: case 422 em transmitirPixCob, consultarPixCob, consultarPix e pdf.
- config/services.php 'safra' lê SAFRA_URL_OAUTH e SAFRA_URL_PIX.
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

Credencial (27/11/2026): o Safra criou a credencial da API Pix de PRODUÇÃO da FDF, com os escopos do padrão do Banco Central: cob, cobv, lotecobv, payloadlocation, pix e webhook (read/write). Os quatro que o código pede (cob.read, cob.write, pix.read, pix.write) estão entre eles. O ClientSecret vem por SMS. O e-mail não traz as URLs, o certificado, o manual nem credencial de homologação: pedir à Mesa de Implantação do Safra ((11) 3175-4790 / 0300-371-4601) ou ao gerente.

Conta Safra da FDF aberta (27/11/2026), com duas chaves Pix aleatórias ativas; o portador usa uma delas no pixdict.

Credencial completa (27/11/2026): o SMS trouxe o ClientId (4 letras, o mesmo do e-mail) e o ClientSecret (8 letras). Vão no tblportador.bbclientid/bbclientsecret do portador Safra da FDF, por SQL, sem passar pelo git. Falta só o que o e-mail não trouxe: URLs, certificado, manual e homologação.

Teste de conexão (27/11/2026, produção, só token e consulta):
- API Pix do Safra em https://api.pix.safra.com.br, no padrão do Banco Central na raiz: GET /pix respondeu {parametros, paginacao, pix: []}. Homologação provável em https://api.pix-h.safra.com.br (também pede certificado; a credencial que temos é de produção).
- Token: POST https://api.pix.safra.com.br/oauth/token, Basic ClientId:ClientSecret, grant_type=client_credentials, scope 'cob.read cob.write pix.read pix.write'. Volta Bearer com expires_in 3600 (emissor 'autbank').
- Exige certificado do cliente (mTLS), ao contrário do que disse a atendente: sem ele tudo volta 401 mtls_status missing. Funcionou com o e-CNPJ A1 da FDF (filial 201), o mesmo que o PIX do BB já usa via CertificadoService::opcoesCurlMTls. O servidor aceita a cadeia ICP-Brasil inteira.
- Falta ver se a cob devolve pixCopiaECola: só criando uma cobrança.

Go-live: pôr no api/.env de produção SAFRA_URL_OAUTH=https://api.pix.safra.com.br/oauth/token e SAFRA_URL_PIX=https://api.pix.safra.com.br (em dev já estão, desde 27/11).

Teste de ponta a ponta (27/11/2026, produção): PIX de R$ 1,00 do negócio #04549224 pelo PDV Teste com o portador Safra FDF como PIX padrão. O Safra devolveu o copia-e-cola (o QR apareceu), o PIX foi pago, voltou na consulta e virou o pagamento #80248517.

Tela de PIX do Contas (27/11/2026, no mesmo commit da TASK-296, por decisão do Fábio):
- Três colunas, cada uma com a sua paginação de 50 e o botão de recolher (lembrado no navegador): Aguardando pagamento (cobrança ATIVA, sem PIX e no prazo; rota nova GET v1/pix/pendentes), Novos (o 'sem uso' da TASK-219) e Utilizados. No celular, recolher os Novos deixa chegar aos Utilizados.
- As pendentes vêm de consulta própria: no union com a listagem a consulta ia de 61 ms para 4,1 s.
- Linha enxuta (logo do banco, nome/CPF ou 'Cliente não identificado', quem gerou o QR, valor e hora); o resto e as ações (baixar títulos, adiantamento, marcar como utilizado, desmarcar) numa janela de detalhes.
- Filtro por portador; o filtro 'Uso' saiu (as colunas substituem). Link do negócio aponta para o app Negócios, não mais para o MGsis.
- Totalizador no título do card: quantos já vieram, com + enquanto houver mais.
<!-- SECTION:NOTES:END -->
