---
id: TASK-351
title: Refazer o detalhe do produto
status: To Do
assignee: []
created_date: '2026-12-20 22:22'
updated_date: '2026-12-22 23:56'
labels:
  - estoque
dependencies: []
priority: high
type: feature
ordinal: 329500
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 4 do refatorar do cadastro de produtos (20/12/2026). O detalhe do produto é refeito no padrão do doc-9, e o que está quebrado volta a funcionar. O painel do produto ficou para a TASK-347 (decisão do Fábio em 21/12/2026: cadastro simples primeiro, painéis depois).

## Estrutura de hoje
estoque/src/pages/produto/Detalhe.vue tem 1.451 linhas e umas 13 responsabilidades: cabeçalho; CRUD de variação com descontinuar; de barra; de embalagem com conversão; unificar variação; unificar barra; fotos; dados; abas Estoque, NCM, Negócios/Notas/Compras, Mercos e Woo. São 6 dialogs e toda ação recarrega o produto inteiro. Não tem resumo em cards nem MgInfoCriacao, e não mostra metade do que o formulário edita (referência, unidade, marca, depósito, conferência periódica, importado, site, dimensões). Blocos que viram componentes com vida própria, no molde dos Card* da pessoa: variações com barras e os unificar; embalagens; fotos; fiscal; estoque; movimento (Negócios, Notas e Compras são a mesma tabela); integrações (Mercos e Woo). Um formulário só para criar e editar cada um.

## Quebrado (20/12/2026)
- Excluir produto: estoque/src/pages/produto/Index.vue:45 chama DELETE v1/produto/{id}, que não existe na api (405).
- Unificar variações: api/app/Mg/Produto/ProdutoVariacaoService.php:158 usa EstoqueSaldoRepository, que não existe; chama o MGLara por file_get_contents (:145,151) e nada está em transação.
- Código bipado com "-" (código-quantidade): ProdutoService.php:393 tem count($arr == 2), TypeError no PHP 8. Derruba a busca por barras na conferência, na etiqueta, no PDV e na nota de terceiro.
- Ao editar a variação, o select da marca mostra o nome da variação (Detalhe.vue:60).
- Exportar ao Mercos produto nunca exportado devolve 0 e a tela diz "disparada" (MercosProdutoService::atualizaProduto).
- Selects crus (Detalhe.vue:1345,1384,1419; Form.vue:227), formatação local (Detalhe.vue:21-23), unidade da embalagem limitada a 20 opções (Detalhe.vue:481), preço da embalagem calculado no front (Detalhe.vue:835), N+1 na listagem (ProdutoResource.php:41-42), fill($request->all()) em ProdutoService.php:114,167.

## Do MGLara (decisão de 20/12: vem tudo)
- Regras que sumiram na api: descrição única no cadastro todo (na api, só dentro do subgrupo: ProdutoController.php:183-184), marca dentro da descrição (validaMarca), NCM com 8 dígitos (validaNcm) e uma só variação em branco por produto (a api aceita várias). Decidir com o Fábio e aplicar.
- Marcar produto como revisado (tblproduto.revisao; MGLara ProdutoController.php:848-861) e os cards de última compra e última venda.
- O estoque por local com venda, previsão de 15 dias e dias de estoque (tela EstoqueLocalProdutoVariacao do MGLara) depende da base de estatística e foi para a TASK-347.

Depois desta fase vêm as fotos do produto (TASK-319) e as tasks que já existem: TASK-79 (histórico de preços), TASK-76 (mínimo/máximo à mão) e TASK-80 (transferir variação).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O detalhe segue o doc-9: resumo em cards no topo, e variações com barras, embalagens, fiscal, estoque, movimento e integrações em componentes com vida própria
- [ ] #2 Excluir produto, unificar variações e o código bipado com "-" funcionam
- [ ] #3 As regras do MGLara que sumiram (descrição única no cadastro todo, marca na descrição, NCM com 8 dígitos, uma só variação em branco) foram decididas com o Fábio e aplicadas
- [ ] #4 Dá para marcar o produto como revisado, e o detalhe mostra a última compra e a última venda
- [ ] #5 Ao cadastrar a barra, a tela avisa quando o dígito do EAN está errado, mas grava assim mesmo
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
O que o site consome deste cadastro está no doc-13 (Cadastro de produto: o que o site consome); ao fechar a fase, atualizar o doc.

21/12/2026, decisão do Fábio: o cadastro aceita hoje qualquer código de barras (o dígito do EAN só é conferido para gerar o código interno e na etiqueta, api/app/Mg/Produto/Barras.php), e no dev 690 barras de produtos ativos estão com o dígito errado. O Google recusa esse código e o interno que começa com 2. A tela avisa e grava, nunca recusa: fornecedor às vezes imprime o código errado na embalagem, e ele tem de estar no cadastro para o caixa conseguir bipar (Fábio, 21/12); o filtro do que vai para o Google está no doc-13.
<!-- SECTION:NOTES:END -->
