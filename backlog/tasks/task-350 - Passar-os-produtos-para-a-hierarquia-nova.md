---
id: TASK-350
title: Passar os produtos para a hierarquia nova
status: To Do
assignee: []
created_date: '2026-12-20 22:21'
updated_date: '2026-12-20 23:10'
labels:
  - estoque
dependencies:
  - TASK-349
priority: high
type: feature
ordinal: 329400
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Fase 4 do refatorar do cadastro de produtos (20/12/2026). Passa os produtos da hierarquia velha (seção, família, grupo, subgrupo) para a hierarquia nova da TASK-349.

## Números (produção, 20/12/2026)
- 45.704 produtos ativos. Uns 24 mil já classificados passam em lote, por de/para do nó velho para o nó novo.
- 21.398 estão em algum nó "Classificar" (3.945 dos 6.393 do site) e precisam ser classificados à mão, por uma tela de classificar em lote.

## Quem lê a hierarquia velha
As quatro tabelas e o tblproduto.codsubgrupoproduto só saem quando nada mais as ler: formulário, filtros e relatórios do estoque (ProdutoFiltrosDrawer, ProdutoService, EstoqueSaldoGridService, relatórios), o MGLara e o que o Woo e o Mercos exportam. O Woo e o Mercos continuam no ar até o site entrar: nada pode quebrar os dois.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O de/para dos nós velhos para os nós novos foi aprovado e aplicado em lote
- [ ] #2 Uma tela classifica em lote os produtos sem nó: filtra, seleciona vários e põe no nó
- [ ] #3 Todo produto ativo tem nó principal
- [ ] #4 Telas, relatórios e integrações da api e do estoque leem só a hierarquia nova
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
O que o site consome deste cadastro está no doc-13 (Cadastro de produto: o que o site consome); ao fechar a fase, atualizar o doc.
<!-- SECTION:NOTES:END -->
