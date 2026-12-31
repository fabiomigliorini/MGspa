---
id: TASK-383
title: Ajuste no login ou nas mensagens de erro precisa ser repetido em cada app
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 00:15'
updated_date: '2026-12-31 16:25'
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

Login (decidido em 30/12/2026): um modelo só para os 6 apps, e cada rota diz se exige login ou não (como o Negócios, que opera sem login). Os 6 entram por uma janela de login em @components, que abre por cima da tela e nasce da janela do Negócios: com o servidor ou a internet fora ela só avisa, e o app continua nas rotas que não exigem login. A tela de login do servidor (api/resources/views/login.blade.php) e a janela fazem o mesmo POST /oauth/token, e o servidor grava o cookie access_token em .mgpapelaria.com.br: entrou num, entrou em todos. A tela do servidor continua só para o MG-SIS e o MG LARA. Hoje, quando a sessão expira no meio do uso, o interceptor do 401 (src/boot/axios.js) manda para o login sem guardar a tela, e a pessoa volta para o início. Ninguém pode ficar impedido de lançar a venda ou a carga porque a internet caiu e não dá para entrar. Hoje o Negócios opera sem login porque confere o aparelho (PDV cadastrado e ativado por um Administrador), e a venda sobe quando a internet volta; o Agro só opera sem internet se alguém já tinha entrado no aparelho. No Agro a carga lançada sem login fica guardada no aparelho e sobe em nome de quem fizer login depois, e o aparelho do Agro entra no mesmo cadastro de dispositivo do PDV. No aparelho fica só o token e as permissões de quem entrou, nunca senha.

O atendimento antigo está congelado (24/12) e não entra.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Os utilitários copiados (extrairErro, errorHandler, notify, abrirPdf, goBack) moram num lugar só em @components e os apps usam de lá
- [x] #2 O login é um modelo só em @components para os 6 apps, e cada rota diz se exige login ou não (como o Negócios, que opera sem login)
- [x] #3 Sem internet ninguém fica impedido de lançar a venda (Negócios) ou a carga (Agro) por não conseguir entrar, e o que foi lançado sobe quando a conexão volta
- [x] #4 No Agro, a carga lançada sem login fica guardada no aparelho e sobe em nome de quem fizer login depois
- [x] #5 O aparelho do Agro entra no mesmo cadastro de dispositivo do PDV do Negócios, cadastrado e ativado por um Administrador do mesmo jeito
- [x] #6 A seta de voltar de todas as telas, nos 6 apps, volta pelo histórico; sem página anterior do app (link direto, aba nova), vai para um destino padrão da tela
- [x] #7 O doc-9 e o resumo no CLAUDE.md trocam o destino fixo da seta de voltar pelo histórico
- [x] #8 O aviso de erro dos 6 apps mostra todos os erros de validação que o servidor devolveu, uma linha por campo, como o Notas faz hoje
- [x] #9 O aviso "Erro inesperado. Se persistir, recarregue a página." aparece nos 6 apps quando a tela quebra (hoje só no agro, contas e estoque)
- [x] #10 Os 6 apps entram por uma janela de login em @components, sem sair da tela; a tela de login do servidor continua só para o MG-SIS e o MG LARA
- [x] #11 Ao entrar, inclusive quando a sessão expira no meio do uso, a pessoa continua na tela em que estava
- [x] #12 O app que abre com o login já feito em outro app, no MG LARA ou no MG-SIS entra sem pedir a senha
- [x] #13 No Negócios, ao entrar (ou quando a conexão volta), a venda guardada no aparelho sobe e a já recebida é fechada, com uma janela mostrando venda por venda o que deu certo e o que deu errado
- [x] #14 O Negócios pede o login ao abrir, só na abertura; sem internet a pessoa fecha a janela e opera
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Feito em 30/12/2026.

**Onde mora (@components):**
- `notify.js` (notifySuccess/Warning/Error; o erro com vários campos sai um por linha, em html escapado; o 3º argumento vai junto para o Notify, o PDV usa timeout 0 e o X), `extrairErro.js` (todos os erros de validação, um por linha; lê também o `{ erro }` dos controllers do RH), `errorHandler.js`, `goBack.js` e `abrirPdf.js`. A cópia do `extrairErro` do `pessoas/src/utils/rhFormatters.js` e a do feriado/Cargos saíram.
- `auth/`: `authStore.js` (token, permissões, cookie `access_token` do domínio, renovação), `instalarAuth.js` (interceptors do 401 e o guard de `meta.auth`/`meta.permissions`), `useAuth.js`, `MgLoginDialog.vue` (a janela), `MgLoginForm.vue` e `MgLoginPage.vue` (a rota `/login?volta=` de cada app). As cópias de `stores/auth.js`, `composables/useAuth.js` e `Login.vue` dos 6 apps saíram.
- `MgBotaoVoltar.vue`: a seta, que volta pelo histórico e usa o `meta.voltar` (ou o `para`) quando não há página anterior do app.
- `dispositivo.js`: a localização obrigatória e a plataforma do cadastro de dispositivo, que era só do `negocios/src/stores/sincronizacao.js` e agora o agro usa também.
- Cada `quasar.config.js` ganhou o alias do `axios` (o `authStore.js` fica fora da raiz do app; sem o alias o build de produção não acha o pacote, como já era com o pinia).

**Agro sem login:** o pátio (`carga/:uuid?`) tem `meta.dispositivo`. Sem login abre só em aparelho cadastrado e ativo (`agro/src/stores/dispositivo.js`, a mesma `tblpdv` do PDV, `POST`/`PUT v1/pdv/dispositivo`); senão vai para o Meu Dispositivo (`/dispositivo`), onde o aparelho se cadastra (exige login, como no negocios) e mostra a situação. Quem ativa é um Administrador, na tela Dispositivos do negocios. O servidor confere o aparelho uma vez por abertura; inativado, o layout leva para o Meu Dispositivo. Sem login a `stores/sincronizacao.js` não chama o servidor: a carga fica pendente e sobe quando alguém entra (o `watch` do login dispara o ciclo), em nome de quem entrou. 401/403 deixam a carga pendente, não marcam `syncerro`.

**Achado para o Fábio decidir:** ativar o aparelho exige Local de Estoque e Natureza de Operação (`PdvService::OBRIGATORIOS_ATIVAR`), que o pátio do agro não usa.

**Testes (headless, dev, fabio e o PDV 514):** login e volta para a tela nos 6 apps; sessão expirada no meio abre a janela e fica na tela; login feito em outro app e na tela do servidor entra sem senha; logout; Negócios e pátio do Agro sem internet e sem login; carga pendente sobe com o token de quem entrou (envio interceptado, sem gravar carga); aparelho inativado vai para o Meu Dispositivo; seta e Cancelar pelo histórico (contas, estoque, notas, pessoas); aviso com dois erros de validação, um por linha (pessoas); "Erro inesperado" nos 6 apps; Sem permissão > Sair vai para o login; build de produção dos 6 apps.

31/12/2026: a tela e a janela de login usam o mesmo cartão (MgLoginForm), no desenho da tela do servidor. No Negócios sem login a venda segue sem a janela abrir: skipLogin nos pedidos que rodam sozinhos; a venda sincronizada abre a cópia do aparelho quando o servidor não responde ou recusa; receber o total sem login guarda a venda e o F3 pede para entrar.

31/12/2026: envio das vendas guardadas em negocios/src/stores/envioVendas.js e DialogEnvioVendas.vue (no MainLayout). Fecha só a venda recebida por inteiro; a com valor a receber, a reaberta e a sem financeiro sobem e ficam em aberto. A que sobe e não fecha não é tentada de novo: fecha no F3. O login da abertura fica no UsuarioConectado.vue.

31/12/2026: o envio relê a venda na vez dela e, se ela mudar durante o envio, deixa pendente. negocio.js: um PUT por vez para cada negócio (itens bipados em sequência numa venda nova davam 500 e ela ficava sem sincronizar).
<!-- SECTION:NOTES:END -->
