---
id: TASK-355
title: Importação do Secullum recusa o arquivo da exportação de batidas
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-21 15:49'
updated_date: '2026-12-21 15:50'
labels:
  - pessoas
dependencies: []
priority: low
type: bug
ordinal: 361000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Em 21/12/2026 o RH gerou no Secullum, na Exportação de batidas com o layout próprio, o arquivo do Centro, o do André Maggi e o do celular (Luiz e Gardenia). Em Relógios de Ponto, no Secullum Legado, qualquer um deles, sozinho ou juntos, recusava com 'Suba juntos os AFD dos 2 equipamentos do Secullum'. A importação da TASK-86 (19/12) só aceitava esse layout como arquivo do celular, ao lado de 2 AFD com cabeçalho. Decidido em 21/12: só o layout, sem AFD; o 'importado até' é a última batida dos arquivos.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Aceita os arquivos no layout da exportação de batidas (Centro, André Maggi e celular), um ou vários, sem AFD
- [x] #2 A mesma pessoa no mesmo minuto entra uma vez: em dois arquivos, no mesmo arquivo de novo ou já importada por AFD; a batida manual (M) fica de fora
- [x] #3 Sem buraco: a primeira batida é do dia da última importação ou antes, e a leitura vale até a última batida dos arquivos
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
21/12/2026:
- RelogioPontoService::lerArquivos lê só o layout (lerLayoutSecullum: 0000000003 DDMMAAAA HHMM número (12) [M, A ou em branco]), um ou vários arquivos; saíram o ARQUIVOS_SECULLUM, o cabecalhoAfd e a recusa de equipamento repetido e de período diferente. Batida com NSR 0, única pela pessoa e o minuto (chave do tblbatida); a já gravada com NSR (o AFD de 19/12, no dev) fica de fora e conta como repetida. Sem buraco pela primeira batida; 'ate' = última batida (gravar não volta a leitura com arquivo antigo).
- Modelo renomeado para 'Secullum (arquivo)'; textos do DialogImportarArquivo, DialogRelogioPonto e da notificação do store.
- Testado em 21/12 pela API, em transação desfeita, com os arquivos do RH (10 = celular do Luiz e da Gardenia, 11 e 12 = equipamentos): cada um sozinho e os 3 juntos aceitos; de novo não duplica (0 pessoa+minuto repetidos); as 370 do AFD ficam de fora; 5 manuais de fora; AFD, buraco, só manuais, vazio e data inválida recusam; arquivo antigo grava sem voltar o 'importado até'. No dev, os números 2100561, 21005669, 21005686, 21005690, 21005693 e 21005698 não estão em colaborador nenhum.
<!-- SECTION:NOTES:END -->
