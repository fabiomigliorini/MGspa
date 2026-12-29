---
id: TASK-329
title: Atualizar a NFS-e para a versão 1.02
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-17 17:28'
updated_date: '2026-12-29 16:26'
labels:
  - notas
dependencies: []
priority: critical
type: chore
ordinal: 340000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Por que é Critical: a homologação do Sistema Nacional recusa a versão 1.01 (E1235, "The 'versao' attribute is invalid - The value '1.01' is invalid according to its datatype TVerNFSe"). Nenhuma nota de serviço autoriza no dev, e nada da nota de serviço consegue ser testado até a troca. A última autorizada no dev foi em 03/12/2026; a recusa apareceu em 17/12/2026 no teste da TASK-292 (nota 128).

Produção: pelo comunicado oficial (gov.br/nfse, "Releases 1, 2 e 3 da Nota Técnica 009 entram em produção", publicado em 04/12 e atualizado em 08/12/2026), a versão 1.02 está em produção desde 08/12/2026 em endereços novos (sefin.nfse.gov.br/v2 e adn.nfse.gov.br/v2), funcionando junto com os atuais da 1.01. A data de desligamento da 1.01 sai numa nova Nota Técnica; a recomendação é adequar até 01/01/2027. Endereços em gov.br/nfse > Documentação técnica > APIs Produção Restrita e Produção.

Origem: pedido do Fábio em 17/12/2026.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Nota de serviço volta a autorizar na homologação (hoje recusa a versão 1.01 com E1235)
- [ ] #2 Emissão, consulta, cancelamento e DANFSe pelos endereços novos da 1.02 (Sefin e ADN), na homologação e na produção
- [x] #3 Saem os comentários que apontam para a TASK-297 (NfseSefinService, config/mg.php, .env.example)
- [x] #4 Esquemas oficiais da 1.02 em resources/nfse/schemes/1.02, ao lado da 1.01 (sai a restrita; o README explica as duas)
- [x] #5 A versão vem do .env: NFSE_VERSAO=1.01 ou 1.02 (sem ela, 1.01) no lugar do NFSE_LEIAUTE_RTC; escolhe leiaute da DPS, XSD, endereço da Sefin (produção 1.02 em /v2) e id da consulta da DPS, igual na homologação e na produção
- [ ] #6 Quando o portal desligar a 1.01: sai a 1.01 (NFSE_VERSAO, ramos do leiaute antigo, pasta 1.01)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Consolidada da TASK-297 (Passar a NFS-e de produção para a NT 009 e apagar o leiaute antigo), em 17/12/2026 a pedido do Fábio: era o mesmo trabalho. A 297 (26/11) esperava que a produção recusasse o leiaute antigo em 07/12 e previa só ligar a chave NFSE_LEIAUTE_RTC; não foi o que aconteceu: a 1.02 entrou em 08/12 em endereços novos e os atuais seguem na 1.01. Os critérios de limpeza da 297 (pasta única de esquemas, código numa versão só, comentários) vieram para cá.

29/12/2026 — implementação:
- Esquemas: api/resources/nfse/schemes/1.02 = esquemas-xsd-v1.02-20261208.zip (Documentação atual), idêntico arquivo por arquivo ao esquemas-xsd-producao-restrita-20261208.zip. Saíram 1.01/ e restrita/. Da restrita de 24/11 para a 1.02 a DPS que montamos só muda a versao (TVerNFSe aceita só 1.02); a chave da NFS-e passa a ter 4 letras/números no fim (código aleatório), já coberta pelo chaveDfeLimpa (aceita 0-9A-Z) e pelo varchar(50).
- Endereços (swagger lido com o certificado da FDF): Sefin de produção da 1.02 = https://sefin.nfse.gov.br/v2, mesmas rotas da /SefinNacional (nfse, dps/{id}, nfse/{chave}/eventos); produção restrita segue https://sefin.producaorestrita.nfse.gov.br/SefinNacional, que só aceita a 1.02 desde 08/12. ADN: o /v2 é a 'ADN Recepção' (POST /DFe dos municípios); a API do contribuinte (contribuintes/DFe e NFSe/{chave}/Eventos) continua em /contribuintes, sem versão nova: URL_ADN não muda.
- Código: NfseXmlService::VERSAO = 1.02 (DPS e pedido de evento), dps() sem $rtc e sem os ramos antigos; NfseSefinService sem leiauteRtc(), validar() sempre na 1.02, consultarDps() sempre com o identificador de 42 números; saíram mg.nfse_leiaute_rtc e o NFSE_LEIAUTE_RTC do .env.example, e as menções à TASK-297.
- Teste: reenviar no dev a nota 159 (DPS 68 da FDF), recusada hoje com E1235.

29/12/2026 — decisão do Fábio, revendo a nota acima: em vez de uma versão só no código, a versão fica no .env (NFSE_VERSAO=1.01 ou 1.02, sem a variável vale a 1.01). Assim o deploy não muda a versão da produção, e voltar para a 1.01 é uma linha do .env. Com isso a pasta 1.01/ e o ramo antigo da DPS voltaram e só saem quando o portal desligar a 1.01 (critério 6): a task fica aberta até lá. A pasta restrita/ (1.01 da reforma) saiu, porque nenhum endereço aceita mais aquele leiaute. Código: NfseSefinService::versao() (config mg.nfse_versao); URL_SEFIN por versão e ambiente (1.01 produção /sefinnacional, 1.02 produção /v2, restrita /SefinNacional nas duas); validar() na pasta da versão (DPS_v{versao}.xsd, pedRegEvento_v{versao}.xsd); consultarDps() com o identificador de 42 números na 1.02 e o Id inteiro na 1.01; NfseXmlService::dps() e cancelamento() recebem a versão. .env do dev com NFSE_VERSAO=1.02 (backup em api/.env.backup.20261229).

29/12/2026 — testes no dev (NFSE_VERSAO=1.02, homologação):
- XML: DPS de 10 notas (com/sem tomador, com substituição, com/sem observações) montada e assinada nas duas versões, válida no XSD de cada uma (1.01 sem finNFSe/indDest e xDescServ antes do cNBS; 1.02 com finNFSe, indDest e xDescServ no fim). Pedido de cancelamento válido nas duas, menos um caso: nota emitida na 1.02 (chave com letras) não passa no XSD da 1.01 (chNFSe [0-9]{50}): voltar o .env para 1.01 não cancela nota que saiu na 1.02.
- Ao vivo: nota 159 (DPS 68) autorizada pelo Fábio às 12:10 (NFS-e 58, chave ...N1WZ7); consulta OK; DANFSe OK. Cópia 160 (DPS 69, sem vínculo com negócio, fila falsa para não mandar e-mail): autorizada (NFS-e 59, chave ...2F5J3), DANFSe, cancelada, DANFSe com a tarja, consulta devolve cancelada. Ficou no dev como CAN.
- ADN: eventos pela chave com letras OK (159 entrou na caixa, 234, lida com número, emitente, tomador, valor e vínculo com a nota); a 160 logo depois de emitida dava E2241 (o ADN ainda não tinha recebido da Sefin), a 127 antiga segue OK.
- DANFSe (sped-da 1.1.7, igual no master): lê o finNFSe do infDPS, mas o dest só dentro do IBSCBS e ignora o indDest; com indDest=0 imprime 'DESTINATÁRIO DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e' em vez de 'O DESTINATÁRIO É O PRÓPRIO TOMADOR/ADQUIRENTE DA OPERAÇÃO'. O mesmo texto que a produção 1.01 já imprime hoje.
- Front: formataChave agrupa de 4 em 4 qualquer caractere, mostra a chave com letras.

29/12/2026 — decisões do Fábio sobre os achados dos testes: (1) DANFSe com 'destinatário não identificado' na 1.02: deixar como está, até a biblioteca corrigir (é o texto de hoje na produção). (2) Nota emitida na 1.02 não cancela com o .env voltado para 1.01: deixar como está; para cancelar, o .env volta para 1.02.
<!-- SECTION:NOTES:END -->
