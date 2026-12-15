---
id: TASK-8
title: Trocar o PDV de setor muda o setor das vendas antigas
status: Done
assignee:
  - '@fabio'
created_date: '2026-09-12 15:53'
updated_date: '2026-12-15 12:50'
labels:
  - pessoas
dependencies: []
priority: medium
type: feature
ordinal: 11000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: pessoas/todo, seção "Metas Novas" ("Campo Alocação do PDV"). Nas metas novas a alocação do PDV virou o setor do PDV (tblpdv.codsetor, já editável no diálogo do PDV). Mas a tblnegocio não guarda o setor: listagem e detalhe do negócio mostram o setor ATUAL do PDV, então trocar o PDV de setor muda o setor de todas as vendas antigas. Pedido do Fábio (10/10/2026, revisão do backlog): o negócio guarda o setor em que foi feito. Absorve a TASK-27 (setor na listagem) e a TASK-28 (setor na identificação do usuário).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 O negócio grava o setor do PDV na venda (tblnegocio.codsetor), com carga dos negócios antigos pelo setor atual do PDV
- [x] #2 Listagem e detalhe do negócio e indicadores do RH leem o setor gravado no negócio (ex-TASK-27)
- [x] #3 Trocar o setor de um negócio já feito, com os indicadores do RH acompanhando (ex-TASK-87, transferência de venda entre setores)
- [x] #4 Venda reaberta que deixa de contar no RH (trocada para natureza que não é venda) sai dos indicadores ao fechar de novo
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Conferido no código (14/12/2026): AC #1 feito na TASK-292 (tblnegocio.codsetor no nfse_negocio.sql, com a carga dos antigos pelo setor atual do PDV; NegocioService::preencherSetor grava o do PDV quando o negócio chega sem setor). AC #4: o setor se troca no diálogo do local/natureza do negócio (DetalheNegocio); no negócio fechado, pela reabertura do gerente, com auditoria (auditarTroca inclui codsetor); ao fechar de novo, o ProcessarVendaJob reprocessa e o limparLancamentosOrfaos tira o lançamento do setor antigo. Falta: a listagem (NegocioListagemResource) ainda lê o setor atual do PDV, e a identificação do usuário não mostra setor.

Critério 'A identificação do usuário no PDV mostra o setor' (ex-TASK-28) retirado pelo Fábio em 14/12/2026: o setor é do PDV, não do usuário.

AC #2 (14/12/2026): NegocioListagemResource passou a ler o setor gravado ($this->Setor) em vez do atual do PDV. Testado no dev: API (listagem, detalhe, PDV trocado de setor, negócio trocado de setor, negócio sem setor, orçamentos) dentro de transação com rollback; reprocessamento dos indicadores do RH ao trocar o setor (move unidade, setor, vendedor e caixa; idempotente; volta ao original); tela /listagem no navegador mostrando o setor gravado (#4549202: Vendas Centro, com o PDV hoje em Xerox Centro).

AC #4 (15/12/2026): o ProcessarVendaService saía antes de limpar quando a venda deixava de contar (natureza que não é venda, aberta, sem setor), e os lançamentos antigos ficavam no indicador. Agora lê os lançamentos automáticos no começo e apaga os que existiam nesses returns; o manual nunca sai. Testado no dev com rollback: venda trocada para Transferência Saída sai do indicador e o acumulado desconta; reprocessar não mexe; voltando para venda, volta igual; transferência que nunca contou segue sem nada; troca de setor (AC #3) segue passando.

AC #3 (15/12/2026, revisão): a venda fechada deixa trocar setor, natureza e vendedor direto na janela do negócio, sem reabrir; esse PUT (PdvNegocioService::negocioFechado) não recalculava o RH. Agora agenda o ProcessarVendaJob depois do commit. Teste ponta a ponta pela API do PDV (com rollback): PUT da venda fechada com setor novo agenda o recálculo e os indicadores vão para a unidade nova; voltando, voltam; venda aberta não agenda; reabrir -> PUT -> fechar também move. Sem o fix o teste falha no agendamento.
<!-- SECTION:NOTES:END -->
