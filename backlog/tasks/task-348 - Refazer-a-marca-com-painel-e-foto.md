---
id: TASK-348
title: Refazer a marca com foto
status: To Do
assignee: []
created_date: '2026-12-20 22:21'
updated_date: '2026-12-22 20:48'
labels:
  - estoque
dependencies: []
priority: high
type: feature
ordinal: 329200
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 1 do refatorar do cadastro de produtos (20/12/2026). Lista e detalhe da marca no padrão do doc-9, com a foto na midia. O painel da marca, com o ABC e os itens faltando/sobrando, ficou para a TASK-347 (decisão do Fábio em 21/12/2026: cadastro simples primeiro, painéis depois).

## Levantamento (20/12/2026)
- Os números da marca estão congelados: vendas, ABC e faltando/sobrando da tblmarca ninguém recalcula (MarcaService::calculaVenda, api/app/Mg/Marca/MarcaService.php:62-109, zera e não recalcula, sem chamador; tblmarca.dataultimacompra parou em 2017).
- v1/marca/{id}/detalhes devolve produtosAbaixoMinimo e produtosAcimaMaximo como [] fixo (MarcaService.php:119-120); MarcaService::produtos não tem rota e usa DB sem import.
- As planilhas de pedido e de distribuição devolvem um caminho de arquivo no servidor (api/app/Mg/Estoque/MinimoMaximo/ComprasService.php:386), e o window.open de estoque/src/pages/marca/Detalhe.vue:81 não abre nada.
- Criar e editar são dois dialogs copiados (marca/Index.vue:257-304 e marca/Detalhe.vue:309-351); as ações estão repetidas na lista e no detalhe.
- O update faz fill($request->all()) com fillable que inclui os campos calculados (abccategoria, vendaanovalor, itens*): o cliente pode sobrescrever.
- A foto da marca (162 marcas) está na tblimagem e não tem upload no estoque. O Woo exporta a marca: nada pode quebrar enquanto o Woo e o Mercos estiverem no ar.

## Absorve a TASK-259 (Produto aparece em marca diferente dependendo da tela)
Decisão do Fábio em 25/10/2026: eliminar a marca da variação; vale só a marca do produto. Hoje cada tela usa uma regra: ProdutoService.php:65 só p.codmarca; MarcaService.php:171 e EstoqueSaldoRelatorioService.php:136 coalesce(pv.codmarca, p.codmarca); EstoqueSaldoGridService.php:122 OR. O Detalhe do produto ainda oferece "Marca específica" na variação (Detalhe.vue:1275-1281) e a unificação copia a marca para a barra (ProdutoVariacaoService.php:176). O destino das variações com marca própria (94 ativas em 25/10) se decide aqui.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 A marca tem lista e detalhe no padrão do doc-9, com um formulário só para criar e editar
- [ ] #2 O detalhe da marca mostra a lista dos produtos da marca
- [ ] #3 A foto da marca vai para a midia, sem quebrar o Woo e o Mercos
- [ ] #4 O formulário não grava mais os campos calculados da tblmarca
- [ ] #5 As planilhas de pedido e de distribuição abrem
- [ ] #6 A marca da variação sai do sistema: as variações com marca própria têm destino decidido e todas as telas usam só a marca do produto (ex-TASK-259)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
O que o site consome deste cadastro está no doc-13 (Cadastro de produto: o que o site consome); ao fechar a fase, atualizar o doc.
<!-- SECTION:NOTES:END -->
