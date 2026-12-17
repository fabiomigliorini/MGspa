---
id: TASK-329
title: Atualizar a NFS-e para a versão 1.02
status: To Do
assignee: []
created_date: '2026-12-17 17:28'
updated_date: '2026-12-17 17:30'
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
- [ ] #1 Nota de serviço volta a autorizar na homologação (hoje recusa a versão 1.01 com E1235)
- [ ] #2 Emissão, consulta, cancelamento e DANFSe pelos endereços novos da 1.02 (Sefin e ADN), na homologação e na produção
- [ ] #3 Esquemas oficiais da 1.02 numa pasta só em resources/nfse/schemes (saem a 1.01 e a restrita; o README fica com a versão única)
- [ ] #4 Código numa versão só: saem leiauteRtc(), o mg.nfse_leiaute_rtc do config e o NFSE_LEIAUTE_RTC do .env.example; NfseXmlService::dps sem o parâmetro $rtc e sem os ramos do leiaute antigo; consultarDps sempre com o identificador; validar sem a escolha de pasta
- [ ] #5 Saem os comentários que apontam para a TASK-297 (NfseSefinService, config/mg.php, .env.example)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Consolidada da TASK-297 (Passar a NFS-e de produção para a NT 009 e apagar o leiaute antigo), em 17/12/2026 a pedido do Fábio: era o mesmo trabalho. A 297 (26/11) esperava que a produção recusasse o leiaute antigo em 07/12 e previa só ligar a chave NFSE_LEIAUTE_RTC; não foi o que aconteceu: a 1.02 entrou em 08/12 em endereços novos e os atuais seguem na 1.01. Os critérios de limpeza da 297 (pasta única de esquemas, código numa versão só, comentários) vieram para cá.
<!-- SECTION:NOTES:END -->
