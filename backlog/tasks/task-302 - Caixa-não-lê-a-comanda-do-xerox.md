---
id: TASK-302
title: Caixa não lê a comanda do xerox
status: Done
assignee:
  - '@fabio'
created_date: '2026-11-28 20:16'
updated_date: '2026-11-28 20:37'
labels:
  - negocios
dependencies: []
priority: high
type: bug
ordinal: 313000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
O caixa da loja recusa a comanda do xerox com "Negócio e Comanda são de Estoques diferentes!".

Na TASK-292 o servidor (NegocioComandaService::unificar) passou a conferir pela unidade de negócio, mas o PDV (negocios/src/components/offline/InputBarras.vue, unificarComanda) ainda compara o codestoquelocal antes de chamar o servidor. Xerox no local Fdf e caixa no local da loja nunca passam.

Achado nos prints do treinamento (28/11/2026).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 O caixa lê a comanda do xerox da mesma unidade de negócio; a conferência fica só no servidor
- [x] #2 Comanda só com itens excluídos é recusada, em vez de cancelada com "Comanda Lida!"
- [x] #3 Falha no meio da leitura não deixa itens duplicados no negócio
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
28/11/2026: saiu do unificarComanda (negocios/src/components/offline/InputBarras.vue) a comparação do codestoquelocal. Quem recusa é só o NegocioComandaService::validarUnidade, e a mensagem dele já aparece no PDV (sSinc.unificarComanda).

Roteiro: (1) comanda do xerox no Fdf lida no caixa da loja da mesma unidade, com o negócio do caixa vazio e com itens: lê, e o negócio fica no local e na filial do caixa; (2) comanda de outra unidade: recusa com 'A comanda é da unidade X e este negócio é da unidade Y!'.

28/11/2026, testes a pedido do Fábio: 17 cenários no servidor (rota real, com rollback) e 4 na tela (quasar dev, PDV 511). Corrigido: (a) unificar contava item inativo como item (NegocioComandaService); (b) unificar não tinha transação: falha no meio deixava parte dos itens no negócio e a comanda aberta (DB::transaction no PdvController::unificarComanda e no NegocioController::unificar). Fica como está, decisão do Fábio (28/11/2026): comanda com pagamento efetivado continua sendo lida. Com o caixa vazio, o pagamento vai junto e segue na filial dele; com o caixa com itens, a comanda é cancelada e o pagamento fica nela. Rever só se virar problema recorrente.
<!-- SECTION:NOTES:END -->
