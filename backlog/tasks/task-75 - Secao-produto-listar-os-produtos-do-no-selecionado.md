---
id: TASK-75
title: 'Secao-produto: listar os produtos do no selecionado'
status: Done
assignee: []
created_date: '2026-09-12 15:56'
updated_date: '2026-12-20 22:22'
labels:
  - estoque
dependencies: []
priority: medium
type: feature
ordinal: 78000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: estoque/docs/BLUEPRINT_MIGRACAO_MGLARA.md — Fase A. A arvore em estoque/src/pages/secao-produto/Index.vue ja inativa nos e filtra; falta listar os produtos do no.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O nó da árvore de seções abre a listagem de produtos já filtrada por ele (filtro na URL)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Revisão do backlog com o Fábio (10/10/2026, 2ª varredura): a listagem de produtos já filtra por seção/família/grupo/subgrupo no drawer (ProdutoFiltrosDrawer, ProdutoService); falta o caminho: o nó não navega e produto/Index.vue não lê route.query.
<!-- SECTION:NOTES:END -->

## Comments

<!-- COMMENTS:BEGIN -->
created: 2026-12-20 22:22
---
Absorvida pela TASK-349 (Criar a hierarquia nova com painel e foto), decisão do Fábio em 20/12/2026: a hierarquia é refeita do zero e a lista dos produtos do nó é o AC #4 de lá. Fechada como duplicada; nada foi implementado aqui.
---
<!-- COMMENTS:END -->
