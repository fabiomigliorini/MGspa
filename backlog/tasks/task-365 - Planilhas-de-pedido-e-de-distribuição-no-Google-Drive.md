---
id: TASK-365
title: 'Pedido de compra no sistema, conferido com a nota do fornecedor'
status: To Do
assignee: []
created_date: '2026-12-24 17:07'
updated_date: '2026-12-28 01:47'
labels:
  - estoque
dependencies: []
priority: low
type: feature
ordinal: 371000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: TASK-348 (Refazer a marca com foto), em 24/12/2026, como "planilhas no Google Drive". Trocada em 27/12/2026 pelo pedido no sistema (decisão do Fábio).

Hoje o pedido ao fornecedor é a planilha de pedido da marca: um .xlsx gravado na pasta pública pelo botão do detalhe da marca, e depois disso o sistema não sabe do pedido. A ideia: o sistema monta o pedido com os itens sugeridos (o mesmo cálculo da planilha), o usuário ajusta e confirma, o pedido fica gravado com os itens e, quando a nota do fornecedor entra (NF-e de terceiro), ela casa com o pedido.

Usar IA para planejar a compra e a distribuição do saldo. A distribuição da nota entre as filiais é a TASK-378 (Planejar a distribuição da nota do fornecedor entre as filiais) e anda junto com o planejamento da compra.

Antes de codar: pesquisar como os ERPs fazem o pedido de compra e a conferência com a nota, e trazer a proposta com prévia.

## Levantamento
- Pedido: ComprasService::criarPlanilhaPedido (api/app/Mg/Estoque/MinimoMaximo/ComprasService.php:135-386), que faz o cálculo da sugestão e a montagem do .xlsx.
- Distribuição do saldo do depósito (TASK-378): DistribuicaoService::criarPlanilhaDistribuicaoSaldoDeposito (DistribuicaoService.php:299-556).
- As duas gravam .xlsx com o PhpSpreadsheet na pasta pública (config mg.paths.pedido e mg.paths.transferencia; .env PEDIDO_PATH e TRANSFERENCIA_PATH). Rotas: PUT v1/marca/{id}/planilha/pedido e PUT v1/marca/{id}/planilha/distribuicao-saldo-deposito.
- O comando estoque:calcular-minimo-maximo gera a de pedido quando roda à mão com --codmarca e --gerar-pedido (api/app/Console/Commands/EstoqueCalcularMinimoMaximo.php:72); a rotina noturna não gera planilha.
- 27/12/2026: o código das duas é o mesmo do backend antigo (o laravel/ do MGspa, que saiu em maio); só o link do produto e a pasta passaram a vir da config. No dev as duas geraram certo (Tilibra: pedido com 12 páginas, distribuição com 8).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O pedido ao fornecedor nasce no sistema com os itens sugeridos pelo mesmo cálculo da planilha de pedido, e o usuário ajusta e confirma
- [ ] #2 A nota do fornecedor que entra casa com o pedido
<!-- AC:END -->

## Implementation Plan

<!-- SECTION:PLAN:BEGIN -->
Proposta de 27/12/2026 (prévia em /tmp/claude-marca/pedido/mock.html, não guardada), a partir da pesquisa (Odoo, Tiny/Olist, Omie, Bling, Senior, Protheus, SAP B1):
1. Novo pedido: pelo botão do carrinho no detalhe da marca, uma janela com marca, fornecedor (sugerido: o da última compra da marca), entrega (Depósito) e previsão. Cria o rascunho com os itens que a conta de hoje sugere (o que falta até o máximo, em lotes de compra).
2. Detalhe do pedido: resumo (situação, itens, valor, previsão), card Pedido, itens com estoque, mín/máx, sugestão e a quantidade editável no rascunho; incluir produto pelo MgInputProdutoBarras (F1). Botões: criado/alterado, PDF para mandar ao fornecedor, confirmar, editar, excluir o rascunho.
3. Confirmado, o pedido entra no "chegando" da sugestão (hoje só conta nota que já existe e não entrou).
4. A nota do fornecedor casa no app Notas, em cascata: pelo número do pedido e do item na nota (xPed/nItemPed); sem eles, pelo pedido aberto do mesmo fornecedor e produto, o mais antigo; senão, à mão. Divergência de quantidade e de preço só avisa, nunca trava.
5. Situação sai das quantidades: Rascunho, Aberto, Parcial, Atendido; Encerrar o saldo e Cancelar são botões à parte.
6. Lista de pedidos com filtro por fornecedor, marca, número e situação.
Fases: 1 = pedido (AC #1); 2 = casar a nota (AC #2); IA depois, como revisão da sugestão (volta às aulas, ruptura, excesso), junto com a TASK-378.
Modelo pensado: tblpedidocompra (fornecedor, local de entrega, marca de origem, previsão, observações, confirmado, encerrado, cancelado) e tblpedidocompraitem (item, variação, quantidade, custo); tblnfeterceiroitem ganha codpedidocompraitem.
<!-- SECTION:PLAN:END -->
