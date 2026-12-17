---
id: TASK-297
title: Passar a NFS-e de produção para a NT 009 e apagar o leiaute antigo
status: To Do
assignee: []
created_date: '2026-11-26 23:09'
updated_date: '2026-12-17 17:30'
labels:
  - notas
dependencies: []
priority: high
type: chore
ordinal: 308000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Os releases 1 e 2 da NT 009 da NFS-e Nacional entram em produção em 07/12/2026 (comunicado do CGNFS-e de 25/11/2026 em gov.br/nfse; release 3 também em 07/12, release 4 em 24/12). Hoje o sistema fala as duas versões: a homologação roda a nova (leiaute da reforma tributária com finNFSe, xDescServ no fim do cServ, indDest; consulta GET /dps/{id} só com os 42 números) e a produção a antiga, escolhida pela chave NFSE_LEIAUTE_RTC do .env (NfseSefinService::leiauteRtc). Prazo externo: depois da troca, a produção recusa a DPS antiga (E1235) e a consulta com 'DPS' no id (E2400) até a chave ser ligada. Ligada a chave e confirmada a emissão em produção, o caminho antigo vira lixo e sai. Origem: TASK-279 (notas de 26/11/2026).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 No dia 07/12/2026 (ou antes, se a produção recusar com E1235 ou E2400), NFSE_LEIAUTE_RTC=true no .env do api de produção, com uma NFS-e emitida e consultada em produção
- [ ] #2 Esquemas da produção conferidos com os que o portal publicar para a NT 009 e uma pasta só em resources/nfse/schemes (sai a 1.01 e o README fica com a versão única)
- [ ] #3 Código numa versão só: saem leiauteRtc(), o mg.nfse_leiaute_rtc do config e o NFSE_LEIAUTE_RTC do .env e do .env.example; NfseXmlService::dps sem o parâmetro $rtc e sem os ramos do leiaute antigo; consultarDps sempre com o identificador; validar sem a escolha de pasta
- [ ] #4 Saem os comentários que apontam para esta task (NfseSefinService, config/mg.php, .env.example)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Consolidada na TASK-329 (Atualizar a NFS-e para a versão 1.02) em 17/12/2026: mesmo trabalho. Contexto e critérios foram para lá.
<!-- SECTION:NOTES:END -->
