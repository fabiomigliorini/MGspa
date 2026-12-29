---
id: TASK-383
title: Ajuste no login ou nas mensagens de erro precisa ser repetido em cada app
status: To Do
assignee: []
created_date: '2026-12-29 00:15'
updated_date: '2026-12-29 00:15'
labels:
  - components
dependencies: []
priority: low
type: chore
ordinal: 389000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Achado no fim da TASK-21 (28/12/2026). Vários arquivos que não são componente estão copiados, iguais ou quase, em cada app: um ajuste no login, no aviso de erro ou na seta de voltar tem que ser feito app por app, e um sempre fica para trás. Pedido do Fábio: "cria uma task pra fazer tudo".

Cópias encontradas (md5 em 28/12):

- utils/extrairErro.js: agro, contas e estoque iguais.
- boot/errorHandler.js: agro, contas e estoque iguais (o do atendimento também, mas o atendimento está congelado e fica de fora).
- utils/notify.js: contas e estoque iguais; agro e notas diferentes.
- utils/abrirPdf.js: agro e estoque iguais; contas diferente.
- utils/goBack.js: contas e estoque iguais; agro diferente.
- pages/Login.vue: agro, contas e estoque iguais; pessoas diferente; notas tem pages/LoginPage.vue.
- composables/useAuth.js: agro, contas e estoque iguais; negocios, notas e pessoas diferentes.
- stores/auth.js: contas e estoque iguais; agro, negocios, notas e pessoas diferentes.

Ficam em cada app, de propósito: App.vue, stores/index.js, src/services/api.js (a instância do axios de cada app, regra do CLAUDE.md) e os boots que só instalam o que é do app.

Cuidado com o Negócios: o login dele é diferente porque o PDV precisa funcionar sem internet. Sem conexão ele opera mesmo sem ter feito login; quando a internet volta, faz o login e sobe as vendas. A unificação não pode quebrar isso.

O atendimento antigo está congelado (24/12) e não entra.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Os utilitários copiados (extrairErro, errorHandler, notify, abrirPdf, goBack) moram num lugar só em @components e os apps usam de lá
- [ ] #2 O login (tela, useAuth e store de auth) é um só em @components para os apps que hoje têm cópia
- [ ] #3 O Negócios continua operando sem internet sem ter feito login e, quando a conexão volta, faz o login e sobe as vendas
<!-- AC:END -->
