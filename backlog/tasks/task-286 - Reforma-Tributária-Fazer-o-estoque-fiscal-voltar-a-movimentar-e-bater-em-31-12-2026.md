---
id: TASK-286
title: >-
  Reforma Tributária: Fazer o estoque fiscal voltar a movimentar e bater em
  31/12/2026
status: To Do
assignee: []
created_date: '2026-11-19 16:34'
updated_date: '2026-12-20 23:09'
labels:
  - estoque
dependencies: []
priority: high
type: bug
ordinal: 297000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
**Problema:** no banco local (cópia de produção), o estoque fiscal quase parou de movimentar em abril de 2026: 164 mil movimentos em janeiro, 22 em abril, enquanto o físico segue normal. O estoque fiscal de 31/12/2026 é a base do crédito de 9,25% da CBS e do inventário que vai para o contador. Se estiver parado também em produção, os dois saem errados.

**Escopo:** confirmar em produção, achar a causa, reprocessar desde abril de 2026 e conferir o saldo de 31/12/2026.

**Prazo:** antes da apuração do crédito do estoque (até 30/06/2027).

Coordenação: decisões, premissas e informações técnicas no doc-7 (Reforma Tributária: decisões, premissas e informações técnicas). Ao fechar, registrar lá o que foi decidido.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 O acerto do estoque fiscal negativo do MGLara (EstoqueAjustaFiscalCommand: transferir o saldo de outra variação do mesmo produto e local, de outro produto do mesmo NCM, ou gerar nota de transferência entre filiais) vem para a api
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
20/12/2026 (chat do refatorar do cadastro, TASK-347 a 351): o "cobrir estoque negativo" do MGLara (rota produto/cobre-estoque-negativo) aponta para um método que não existe mais; o que sobrou é o comando /opt/www/MGLara/app/Console/Commands/EstoqueAjustaFiscalCommand.php, que acerta o estoque fiscal negativo. Decisão do Fábio: vem para cá, como critério. No mesmo levantamento, em produção, itens de nota com movimento de estoque: set/2026 75.097 de 96.441; out 46.779 de 128.896; nov 28 de 93.655.
<!-- SECTION:NOTES:END -->
