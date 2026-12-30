---
id: TASK-383
title: Ajuste no login ou nas mensagens de erro precisa ser repetido em cada app
status: To Do
assignee: []
created_date: '2026-12-29 00:15'
updated_date: '2026-12-30 16:42'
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

Login (decidido em 30/12/2026): um modelo só para os 6 apps, e cada rota diz se exige login ou não (como o Negócios, que opera sem login). Os 6 entram pela tela de login única do servidor (api/resources/views/login.blade.php), que agro, contas, estoque, notas e pessoas já usam; o Negócios deixa a janela própria de usuário e senha. Hoje, quando a sessão expira no meio do uso, o interceptor do 401 (src/boot/axios.js) manda para o login sem guardar a tela, e a pessoa volta para o início; só o guard do router guarda. Ninguém pode ficar impedido de lançar a venda ou a carga porque a internet caiu e não dá para entrar. Hoje o Negócios opera sem login porque confere o aparelho (PDV cadastrado e ativado por um Administrador), e a venda sobe quando a internet volta; o Agro só opera sem internet se alguém já tinha entrado no aparelho. No Agro a carga lançada sem login fica guardada no aparelho e sobe em nome de quem fizer login depois, e o aparelho do Agro entra no mesmo cadastro de dispositivo do PDV. No aparelho fica só o token e as permissões de quem entrou, nunca senha.

O atendimento antigo está congelado (24/12) e não entra.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Os utilitários copiados (extrairErro, errorHandler, notify, abrirPdf, goBack) moram num lugar só em @components e os apps usam de lá
- [ ] #2 O login é um modelo só em @components para os 6 apps, e cada rota diz se exige login ou não (como o Negócios, que opera sem login)
- [ ] #3 Sem internet ninguém fica impedido de lançar a venda (Negócios) ou a carga (Agro) por não conseguir entrar, e o que foi lançado sobe quando a conexão volta
- [ ] #4 No Agro, a carga lançada sem login fica guardada no aparelho e sobe em nome de quem fizer login depois
- [ ] #5 O aparelho do Agro entra no mesmo cadastro de dispositivo do PDV do Negócios, cadastrado e ativado por um Administrador do mesmo jeito
- [ ] #6 A seta de voltar de todas as telas, nos 6 apps, volta pelo histórico; sem página anterior do app (link direto, aba nova), vai para um destino padrão da tela
- [ ] #7 O doc-9 e o resumo no CLAUDE.md trocam o destino fixo da seta de voltar pelo histórico
- [ ] #8 O aviso de erro dos 6 apps mostra todos os erros de validação que o servidor devolveu, uma linha por campo, como o Notas faz hoje
- [ ] #9 O aviso "Erro inesperado. Se persistir, recarregue a página." aparece nos 6 apps quando a tela quebra (hoje só no agro, contas e estoque)
- [ ] #10 Os 6 apps entram pela tela de login única do servidor; o Negócios deixa a janela própria de usuário e senha
- [ ] #11 Depois do login a pessoa volta para a tela em que estava, inclusive quando a sessão expira no meio do uso
<!-- AC:END -->
