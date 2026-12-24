---
id: TASK-371
title: Ocorrência reaberta não pede o motivo nem guarda o histórico
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 21:32'
updated_date: '2026-12-24 22:19'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 377000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 24/12/2026, nas Ocorrências do Ponto do Pessoas: ao reabrir (estornar) uma ocorrência conferida, o sistema não pede justificativa e apaga quem conferiu, quando e a observação, sem deixar rastro. O Reabrir é o mesmo do livro de ocorrências do contas (TASK-205), então vale nos dois.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Reabrir uma ocorrência conferida exige o motivo, no ponto e no livro de ocorrências do contas
- [x] #2 A reabertura fica no histórico da ocorrência: quem tinha conferido, quando, a observação, quem reabriu, quando e o motivo
- [x] #3 As telas mostram o histórico de reaberturas da ocorrência
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Feito em 24/12/2026.

Servidor: OcorrenciaService::reabrir exige a justificativa (required|string|min:15|max:300 no OcorrenciaController e no PontoAparelhoController, o mesmo mínimo da reabertura do negócio, TASK-30) e grava a auditoria do próprio registro: tblauditoria tabela tblocorrencia, codigo = codocorrencia, tipo 26 (AuditoriaService::TIPO_OCORRENCIA_REABERTA, 'Ocorrência reaberta'). O antes guarda a conferência desfeita (conferencia, codusuarioconferencia, observacao) e a justificativa é o motivo. Não entra na tblocorrenciaauditoria: aquela amarra o fato que o gerente confere, e a justificativa do fato continuaria misturada com a da reabertura. OcorrenciaService::reaberturasDe monta o histórico (da mais antiga para a mais nova, com o nome de quem tinha conferido); vai no campo reaberturas da linha do livro (OcorrenciaService::linha) e das Ocorrências do Ponto (PontoOcorrenciaService::linhas).

Telas: o Reabrir abre a janela 'Reabrir a conferência' (dialogReabrir em components/ocorrencia.js, $q.dialog com prompt, no mínimo 15 caracteres), nas Ocorrências do Ponto do Pessoas e na lista e no detalhe do livro de ocorrências do contas. O MgOcorrenciaItem mostra cada reabertura antes da conferência atual; o card das Ocorrências do Ponto mostra um item por reabertura (quando e quem reabriu, o motivo e a conferência desfeita).

Teste no servidor (transação desfeita, ocorrência 338): reabrir sem motivo é recusado; reabrir, conferir de novo e reabrir de novo deixa as duas reaberturas no histórico, com a conferência de cada uma; a justificativa do livro não muda.

Teste na tela: Pessoas, Ocorrências do Ponto, Situação Todas; numa conferida, Reabrir pede o motivo (o botão Reabrir só libera com 15 caracteres); o card passa a mostrar a reabertura. No contas, Ocorrências: o mesmo na lista e no detalhe.
<!-- SECTION:NOTES:END -->
