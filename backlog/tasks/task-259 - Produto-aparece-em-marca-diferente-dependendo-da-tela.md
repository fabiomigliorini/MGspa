---
id: TASK-259
title: Produto aparece em marca diferente dependendo da tela
status: Done
assignee: []
created_date: '2026-10-25 22:55'
updated_date: '2026-12-20 22:22'
labels:
  - estoque
dependencies: []
priority: low
type: chore
ordinal: 268000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
A variação pode ter marca própria (tblprodutovariacao.codmarca, 94 variações ativas em 25/10/2026), e cada tela usa uma regra: MarcaService usa coalesce(pv.codmarca, p.codmarca), o PDF de transferências e o saldo usam p.codmarca. Decisão do Fábio (25/10): eliminar a marca da variação do sistema; vale só a marca do produto. O destino das 94 variações com marca própria (virar produto próprio ou ficar na marca do produto) se decide aqui. Surgiu no plano da TASK-258.
<!-- SECTION:DESCRIPTION:END -->

## Comments

<!-- COMMENTS:BEGIN -->
created: 2026-12-20 22:22
---
Absorvida pela TASK-348 (Refazer a marca com painel e foto), decisão do Fábio em 20/12/2026: a marca da variação sai na fase da marca, como AC #6. Fechada como duplicada; nada foi implementado aqui.
---
<!-- COMMENTS:END -->
