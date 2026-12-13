---
id: TASK-321
title: Padronizar as versões das bibliotecas nos apps
status: To Do
assignee: []
created_date: '2026-12-13 03:07'
updated_date: '2026-12-13 03:07'
labels: []
dependencies: []
priority: low
type: chore
ordinal: 332000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Os seis apps (agro, contas, estoque, negocios, notas, pessoas) estão com versões diferentes das mesmas bibliotecas. O Fábio quer todos nas mesmas versões de tudo.

Origem: o deploy do estoque mostrava em vermelho o aviso INVALID_ANNOTATION do Rolldown. Era um defeito do @vueuse/core 14.3.0, corrigido na 14.4.0. O agro ainda está na 14.3.0 e mostra o mesmo aviso.

Diferenças em 12/12/2026 (versão do package-lock), na ordem agro / contas / estoque / negocios / notas / pessoas:

- vue: 3.5.35 / 3.5.32 / 3.5.35 / 3.5.34 / 3.5.26 / 3.5.34
- @quasar/app-vite: 2.6.2 / 2.6.0 / 2.6.1 / 2.6.0 / 2.6.0 / 2.6.0
- axios: 1.17.0 / 1.15.0 / 1.16.1 / 1.16.1 / 1.13.2 / 1.16.1
- @vueuse/core: 14.3.0 / 14.2.1 / 14.4.0 / - / 14.1.0 / -
- @quasar/extras: 1.18.0 em todos, menos o notas (1.17.0)
- autoprefixer: 10.5.0 em todos, menos o notas (10.4.23)
- eslint e @eslint/js: 9.39.4 em todos, menos o notas (9.39.2)
- eslint-plugin-vue: 10.9.2 / 10.8.0 / 10.9.1 / 10.9.1 / 10.6.2 / 10.9.1
- vue-eslint-parser: 10.4.1 / 10.4.0 / 10.4.0 / 10.4.0 / 10.2.0 / 10.4.0
- prettier: 3.8.3 em todos, menos o notas (3.7.4)

O npm i roda dentro do container de cada app (Alpine/musl), não no host.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Estoque no @vueuse/core 14.4.0: o deploy para de avisar INVALID_ANNOTATION
- [ ] #2 Os seis apps com a mesma versão de cada biblioteca, build de cada um sem aviso novo
<!-- AC:END -->
