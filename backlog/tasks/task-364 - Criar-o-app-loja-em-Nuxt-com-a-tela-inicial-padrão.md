---
id: TASK-364
title: Criar o app loja em Nuxt com a tela inicial padrão
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 17:07'
updated_date: '2026-12-24 17:20'
labels:
  - loja
dependencies: []
priority: medium
type: feature
ordinal: 370000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Etapa 1 do projeto loja/ (decisões de 24/12/2026, Fábio): o app público do cliente em Nuxt + Nuxt UI, no domínio loja.mgpapelaria.com.br, que vai substituir o app atendimento (congelado desde 24/12) e depois receber as páginas da loja (o site de pedidos que aposenta o Mercos e o Woo).

Nesta etapa só a estrutura vazia, para o Fábio ver como é: o projeto inicial oficial do Nuxt UI do jeito que vem, num container como o dos outros apps (porta 8090). Nada ligado à API, nada convertido do atendimento, sem o nginx de loja.mgpapelaria.com.br.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Pasta loja/ com o projeto inicial do Nuxt UI, sem conversão nem chamada à API
- [x] #2 Container loja (Dockerfile, docker-compose.yml, start e stop) com o dev server em https na porta 8090, aberto por loja-dev.mgpapelaria.com.br:8090
<!-- AC:END -->
