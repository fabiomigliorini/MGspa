---
id: TASK-349
title: Criar a hierarquia nova com foto
status: To Do
assignee: []
created_date: '2026-12-20 22:21'
updated_date: '2026-12-22 20:48'
labels:
  - estoque
dependencies: []
priority: high
type: feature
ordinal: 329300
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 2 do refatorar do cadastro de produtos (20/12/2026). O painel do nó ficou para a TASK-347 (decisão do Fábio em 21/12/2026: cadastro simples primeiro, painéis depois). A hierarquia do produto é refeita do zero; o site de pedidos vai usá-la no menu, nos filtros e na categoria do Google.

## Decisões (20/12/2026)
- Estrutura nova numa tabela só, com níveis recursivos (nó com pai), no lugar de tblsecaoproduto, tblfamiliaproduto, tblgrupoproduto e tblsubgrupoproduto. Profundidade livre.
- Produto com um nó principal e nós secundários: tblproduto.codcategoria (obrigatório) é o principal, que o painel e o Google usam; tblprodutocategoria guarda só os secundários (menu e filtro do site), sem repetir o principal.
- O principal pode ser qualquer nó, não só a ponta: produto ainda sem detalhe fica no pai, em vez de num "Classificar". O painel e o menu somam a subárvore.
- A árvore inicial (nomes e níveis) se propõe com mockup antes de cadastrar.

## Levantamento (produção, 20/12/2026)
- 11 seções, 177 famílias, 1.370 grupos e 3.443 subgrupos. 1.268 subgrupos vazios e 1.147 com 1 a 3 produtos; 854 grupos têm um subgrupo só; subgrupo usado como atributo ("Plástico", "Feminino", "A4", "10"); 575 subgrupos chamados "Classificar".
- 21.398 dos 45.704 produtos ativos (47%) e 3.945 dos 6.393 do site (62%) estão em algum nó "Classificar". Nenhum subgrupo criado desde 07/2025.
- A árvore atual (estoque/src/pages/secao-produto/Index.vue) só filtra os nós já carregados, não move nó para outro pai e não esconde inativos; HierarquiaProdutoService devolve tudo.
- Foto: as quatro tabelas têm codimagem, mas nenhuma foto cadastrada e sem upload no estoque.

## Absorve
- TASK-75 (Secao-produto: listar os produtos do no selecionado).
- AC #3 da TASK-319 (foto na seção, família, grupo e subgrupo), agora foto do nó.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Existem a tabela da hierarquia (nó com pai), a dos nós secundários do produto e o tblproduto.codcategoria
- [ ] #2 A árvore inicial foi proposta com mockup e aprovada
- [ ] #3 A tela da árvore cria, renomeia, move e inativa nós, com a foto de cada nó na midia
- [ ] #4 Cada nó mostra a lista dos seus produtos (ex-TASK-75)
- [ ] #5 Cada nó guarda a sua categoria do Google
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
O que o site consome deste cadastro está no doc-13 (Cadastro de produto: o que o site consome); ao fechar a fase, atualizar o doc.
<!-- SECTION:NOTES:END -->
