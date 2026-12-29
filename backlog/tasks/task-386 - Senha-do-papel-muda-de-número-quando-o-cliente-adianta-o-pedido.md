---
id: TASK-386
title: Senha do papel muda de número quando o cliente adianta o pedido
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 15:19'
updated_date: '2026-12-29 16:07'
labels:
  - negocios
dependencies: []
priority: medium
type: bug
ordinal: 392000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: teste do Fábio na produção em 29/12/2026, no Botânico. Ele imprimiu a senha N003 no totem, leu o QR do papel no celular e montou o pedido; a senha virou R001. O atendente chama R001 e o cliente, com N003 no papel, não sabe que é ele.

Causa: decisão de 20/12 da TASK-343 (AC #8). Quando o pedido adiantado pela senha normal cabe na fila rápida (até 50 páginas, sem acabamento), AtendimentoPedidoService::criar troca a fila para rápido e renumera (AtendimentoSenhaService::numerar), guardando a senha impressa em tblatendimento.senhapapel. O aviso só aparece na página do cliente no loja (components/copias/atendimento/Vez.vue: 'Sua senha mudou: era N003 no papel, agora é R001'); a tela da fila do atendente mostra só a R.

Decisão de 29/12/2026: o número do papel nunca muda. Quem adianta um pedido pequeno pela senha normal continua com a senha do papel (N003), mas é chamado no ritmo da fila rápida. O atendente chama o mesmo número que está no papel, e sai o aviso 'Sua senha mudou'.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 A senha impressa no papel não muda de número quando o cliente adianta o pedido pelo QR
- [x] #2 O pedido adiantado que cabe na fila rápida é chamado no ritmo da fila rápida, sem perder a espera do papel
- [x] #3 O atendente e a página do cliente mostram o mesmo número do papel; sai o aviso Sua senha mudou
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
29/12: a senha ficou com duas filas. A fila continua sendo onde a senha está (a ordem, a meta, o ícone, o resumo e os números do dia). A coluna nova tblatendimento.filanumero é a fila do contador que deu o número, e é dela que sai a letra da senha. O AtendimentoSenhaService::numerar grava as duas iguais, e o desfazer do adiantado limpa as duas. No AtendimentoPedidoService::criar, a senha normal do papel que adianta um pedido que cabe na fila rápida só muda a fila: o número e a emissão continuam os do papel. A letra (model, linha da fila, Últimas, listagem, busca por N005 e linha do tempo), o contador (numerar, numeroEmUso, primeiroLivre, Reabrir e Desfazer cancelamento) e o índice único uk_tblatendimento_numero_aberto passaram a usar a filanumero. A coluna senhapapel saiu, e o loja perdeu o aviso 'Sua senha mudou' (Vez.vue). O texto do Confira o pedido passou a 'Você passa para a fila rápida com a mesma senha N003, sem perder o tempo que já esperou.'

29/12: api/database/atendimento_senha_papel.sql, idempotente, já rodou no dev (88 senhas com filanumero igual à fila; nenhuma tinha trocado de número). Ele devolve o número do papel às senhas que já tinham trocado, menos quando outra senha em aberto já tem aquele número depois do contador zerado. Na produção, em 29/12, eram duas: a 700 (Botânico, N003 que virou R001, aberta) e a 318 (setor 5, N221 que virou R041, entregue). Testado numa transação desfeita no dev, simulando as duas situações (voltou para N023 na fila rápida; com conflito, ficou R902).
<!-- SECTION:NOTES:END -->
