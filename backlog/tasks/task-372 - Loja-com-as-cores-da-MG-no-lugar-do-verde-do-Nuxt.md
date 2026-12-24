---
id: TASK-372
title: Loja com as cores da MG no lugar do verde do Nuxt
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 21:51'
updated_date: '2026-12-24 22:29'
labels:
  - loja
dependencies: []
priority: low
type: enhancement
ordinal: 378000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Decisão do Fábio (24/12/2026): o app loja saiu com o verde do próprio Nuxt (#00DC82, do modelo inicial), que lembra o concorrente. Fica a opção A do mockup tirado do logotipo: os botões e destaques no azul do 'Papelaria' (#3F3FC4, o do logo quadrado, do selo e do ®) e o topo amarelo do fundo do logo (#FFEC00) com o logotipo horizontal. Os tons 50 a 950 do azul saem em OKLCH com o #3F3FC4 cravado no 500, que é o tom dos botões (texto branco em cima: contraste 7,7:1).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Botões e destaques no azul do logo: paleta própria no main.css (500 = #3F3FC4) e primary dela no app.config.ts, no lugar do verde do Nuxt
- [x] #2 Topo das cópias amarelo (#FFEC00) com o logotipo horizontal no lugar do texto MG Papelaria
- [x] #3 Filas com cores diferentes entre si: normal (primary), preferencial (secondary) e rápido (info) hoje ficariam todas azuis
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
24/12: azul e topo feitos. app/assets/css/main.css: paleta mg-azul (50 a 950, o #3F3FC4 do logo no 500) e mg-amarelo (#FFEC00) no lugar do verde do Nuxt; app/app.config.ts: primary mg-azul e neutral slate (o cinza azulado do mockup aprovado, no lugar do zinc). layouts/copias.vue: UHeader com fundo mg-amarelo também no escuro e o logotipo horizontal (public/mg-papelaria.svg, a cópia limpa do SVG do Inkscape) no lugar do título em texto; o Cópias fica text-toned / dark:text-inverted, escuro em cima do amarelo nos dois modos. Conferido no navegador, claro e escuro. Sem o verde do Nuxt, o success volta ao verde padrão do Tailwind.

24/12: decisão do Fábio, filas iguais ao PDV e ao totem: app.config.ts com secondary purple (preferencial) e info teal (rápido); normal fica no azul do logo (primary) e retirada no warning (yellow). Conferido no navegador: text-secondary e text-info saem roxo e verde-azulado. O aviso do editor da montagem (text-info) também fica verde-azulado.

24/12: secondary trocado de purple para violet: o deep-purple do PDV (#673AB7) tem o tom do violet (H 295 x 294 em OKLCH; o purple é 305), e o Fábio escolheu violet no chat da TASK-367. Combinado com a sessão da TASK-367: ela commita o layouts/copias.vue na versão dela (topo em texto), só pelo índice; o topo amarelo com o logotipo fica na árvore como diferença em cima do commit dela, para entrar no commit desta task com main.css, app.config.ts e public/mg-papelaria.svg.

24/12: decisão do Fábio: o success continua verde (o padrão do Tailwind), no Sua vez!, no Pedido salvo e no Pronto.
<!-- SECTION:NOTES:END -->
