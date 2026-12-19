---
id: TASK-333
title: Aviso de prazo e indicadores da fila de cópias
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-18 23:41'
updated_date: '2026-12-19 23:12'
labels:
  - negocios
dependencies:
  - TASK-324
priority: low
type: feature
ordinal: 344000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: conversa com o Luiz (TI) em 15/12/2026, no teste do pedido pelo celular no Centro (TASK-324). O cliente manda o pedido de longe e acha que em cinco minutos está pronto, mesmo pedindo 20 fotográficos ou A3, e às vezes já pagou (TASK-325). O fotográfico segura a impressora por bastante tempo, e cada loja tem uma impressora A3 só. O Luiz sugeriu limitar o que o cliente pode pedir e já pagar.

Decisão do Fábio (19/12/2026): não há previsão calculada nem limite. O pedido mostra um aviso fixo dizendo que o prazo é a equipe que decide, que o pedido perto do fechamento pode ficar para o próximo turno e que trabalho grande às vezes não fica pronto nem no dia seguinte.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 No app do cliente, o resumo do passo a passo (perto do Enviar) e a página do pedido mostram o aviso fixo: "O prazo de entrega é definido pela equipe. Pedidos enviados perto do horário de fechamento podem ficar para o próximo turno, e trabalhos grandes podem não ficar prontos nem no dia seguinte."
- [x] #2 A fila da direita vira uma lista só, junto com os pedidos de quem está fora da loja (sem o grupo Fora da loja), e o ícone de cada linha mostra a fila dela (preferencial, rápido, normal ou retirada) ou o celular, para quem está fora da loja; de onde o pedido veio (WhatsApp, celular) passa para o texto da linha. Ordem: o peso de hoje (espera ÷ meta); o pedido de fora conta a espera desde o envio e a meta do rápido ou do normal (pela regra do acabamento), mas o selo 'próxima' fica sempre numa senha de quem está na loja. Clique duplo: Atender na senha, Adiantar no pedido de fora
- [x] #3 Cards de indicadores do dia no painel da direita da fila, junto dos números que já estão lá (em atendimento, prontos, entregues hoje): senhas emitidas, espera típica e quantas ficaram dentro da meta, atendimento típico, retirada típica, desistências (canceladas) e páginas P&B, coloridas e em outros papéis (A3, cartão e fotográfico). Os tempos são a mediana, não a média
- [x] #4 Na fila e nos painéis da esquerda, a senha com pedido mostra o nome e o celular do cliente e as páginas P&B, coloridas e em outros papéis (A3, cartão e fotográfico)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Decisões de 19/12/2026:
- Sem previsão calculada: só o aviso fixo do AC #1. Trabalho grande às vezes não sai nem no dia seguinte, então número nenhum seria promessa.
- O indicador é por páginas, contadas como no contador da impressora: página × cópias (10 páginas em 3 cópias = 30). Folha fica de fora.
- Os indicadores saem das horas que a senha já grava (emissao, chamada, pronto, atendida, cancelada), sem coluna nova: espera = emissão até a chamada; atendimento = chamada até o pronto; retirada = pronto até a entrega.
- As páginas P&B e coloridas de cada arquivo já são separadas na conta do preço (AtendimentoPedidoService); o fotográfico e o cartão não têm P&B nem colorido e entram como grupo à parte.
- Origem da fila única: o T003 da Retirada ficou esquecido no fim do painel (agrupado por fila) mesmo marcado como próxima.

Base de 18/12/2026 (Cópias Centro, produção, 123 senhas, 2 atendentes):
- 99 entregues e 24 canceladas (19 depois de chamadas).
- Espera: mediana 3 min, p90 14, máx. 35; fora da meta só N076, N092 (normal) e P011 (preferencial).
- Atendimento (chamada até pronto): mediana 10 min, média 18. A média sobe porque o pronto foi marcado em lote (09:11, 11:08 e 16:11) e a entrega também (12:10 a 12:36); por vazão dá ~12 min por senha por atendente.
- Só 10 das 99 entregues tinham páginas, todas cartão ou fotográfico A4 (1 a 10 páginas), e o tempo não acompanhou o tamanho (10 cartões em 2 min, 1 foto em 62).

Indicadores de tempo pela mediana (19/12): o pronto marcado em lote puxa a média (18/12: média 18 min, mediana 10).

Implementação (19/12/2026):
- O A3 sulfite também tem um preço só (sem P&B e colorido), como o cartão e o fotográfico: o terceiro grupo de páginas virou "outros papéis" (A3, cartão e fotográfico).
- Servidor: AtendimentoPedidoService::impressoesPorTipo (página × cópias por grupo; o paginascor que não se lê conta tudo colorido, para não derrubar a fila) e ::filaDoPedido (a fila que o pedido de fora teria, a regra do envio e do Adiantar); AtendimentoSenhaService::fila mistura senhas e pedidos de fora pelo peso e manda os indicadores (::indicadores, percentile_cont). As Últimas trazem celular e páginas.
- Tela: FilaRightDrawer (lista única, ícone da fila com tooltip, cards), FilaLeftDrawer (cliente e páginas), helpers cliente() e paginas() no store atendimento; no app atendimento, AvisoPrazo.vue no resumo (fora do balcão) e na página do pedido (aberto, na fila ou chamado).
- Teste: GET /fila de ponta a ponta numa transação desfeita (ordem, medianas, meta, páginas, Últimas) e as telas no navegador headless (PDV com a resposta real; celular até o Confira o pedido, sem enviar; página de pedido aberto com o aviso e entregue sem).
<!-- SECTION:NOTES:END -->
