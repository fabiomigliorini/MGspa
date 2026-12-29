---
id: doc-18
title: Padrão de ícone e nome dos apps
type: guide
created_date: '2026-12-26 17:50'
---

# Padrão de ícone e nome dos apps

O ícone e o nome de cada app em todo lugar onde aparecem: a aba do navegador, o app instalado no
Android e no computador, o atalho e a splash do iPhone e do iPad, o bloco do Windows e a aba fixada do
Safari. Decidido pelo Fábio na TASK-376 (26/12/2026), com os mocks lado a lado. App novo nasce assim.

## O desenho

- **Os apps** (pessoas, notas, negocios, contas, estoque, agro) e **a API**: o quadrado amarelo
  `#FFEC00` com o MG vermelho `#FF0000` **reto** e o nome do app reto embaixo, em Roboto Condensed
  Bold no azul do "Papelaria" (`#0053E2`). O MG é o do logotipo (`MGPapelariaQuadrado.svg`) sem a
  inclinação de 16,6°. Nome comprido (Negócios) estreita na horizontal até caber; a fonte não diminui.
- **O loja** (o site do cliente): o MG **inclinado** do logotipo, sem nome.
- **A barra azul das telas** (`MgPageTitle`, nos 6 apps) continua com o MG inclinado do
  `MGPapelariaQuadrado.svg`: o logotipo da MG é o mesmo em todos, e o nome da página já está ao lado.

Na aba do navegador (16 px) o nome não se lê: ali quem separa um app do outro é o título da aba. O
nome aparece a partir de 32 px (favoritos, atalho, app instalado).

## Nenhum arquivo é desenhado à mão

    python3 icones/gerar.py            # todos os apps
    python3 icones/gerar.py contas     # só um

O `icones/gerar.py` monta o desenho de cada app a partir do `icones/MGPapelariaQuadrado.svg` e do
nome, transforma o nome em curva (quem abre o SVG não precisa da fonte) e gera todos os tamanhos em
`<app>/public/`. A splash sai do `icones/MGPapelariaSelo.svg` (o Selo do login). Precisa de
Inkscape 1.x, ImageMagick 7 e das fontes Roboto Condensed Bold (o nome no ícone) e Roboto Bold (o nome
na splash) instaladas na máquina de quem roda. Os arquivos gerados vão para o git; o script só roda de novo quando o desenho
ou a lista de aparelhos mudar.

**App novo:** uma linha na lista `APPS` do script (pasta, nome, `completo`), roda o script, copia o
bloco de ícone do `index.html` de um app que já está no padrão e escreve o manifest como o dos outros.

## Os arquivos de cada app

| Onde aparece | Arquivo em `public/` |
|---|---|
| Aba do navegador | `favicon.svg` (o desenho-fonte), `favicon.ico` (16, 32 e 48) e `icons/favicon-16/32/96/128.png` |
| App instalado (Android, computador) e splash do Android | `icons/icon-128/192/256/384/512.png` e `icons/icon-maskable-512x512.png` |
| Atalho do iPhone e do iPad | `icons/apple-icon-120/152/167/180.png` |
| Splash do iPhone e do iPad | `icons/apple-splash-<largura>x<altura>.jpg`, um por tamanho de tela, em pé |
| Tela de abertura do app instalado | `icons/splash-selo.svg` e `icons/splash-nome.svg` (o loja só o Selo) |
| Bloco do Windows | `icons/ms-icon-144x144.png` |
| Aba fixada do Safari | `icons/safari-pinned-tab.svg`, em uma cor só, sem fundo |

- O **maskable** é a versão do Android: amarelo até a borda e o desenho dentro do círculo de 80% que
  o celular nunca recorta. Sem ele, o Android encolhe o quadrado dentro de um círculo branco.
- A **API** não instala: só o `favicon.ico`, que todas as páginas e relatórios dela usam sozinhos.

## A splash: o azul do login

Quem abre o app instalado vê o que vê no login: o fundo azul em degradê, o **Selo da MG Papelaria** e,
embaixo, o **nome do app em branco** (o loja só o Selo). Decidido sobre os mocks em 26/12/2026.

- **Android:** a splash é o próprio Android que monta, com a cor lisa do `background_color` do
  manifest (`#0F4EA8`, a média do degradê do login), o ícone e o nome. Não aceita imagem nem
  animação.
- **iPhone e iPad:** uma imagem para cada tela (`apple-splash-*.jpg`): um quadro parado do fundo do
  login com o Selo e o nome. Vai em JPEG porque o degradê não comprime em PNG (1,8 MB cada imagem,
  contra 130 KB, sem diferença que se veja). A lista de aparelhos fica no `SPLASHES` do script
  **e** nos links do `index.html` (no loja, no `app.vue`): aparelho novo entra nos dois lugares e o
  script roda de novo. Tela que não está na lista abre branca, sem erro. Essas imagens ficam **fora do cache do service
  worker** (`globIgnores` no `quasar.config.js`): o iPhone baixa as dele quando a pessoa põe o app na
  tela inicial, e o cache baixaria uns 2 MB de splash em cada aparelho.
- **Depois da splash do sistema, enquanto o app carrega:** a tela `#mg-splash` do `index.html`, com o
  fundo do login **andando** (uma volta a cada 6 s; o login leva 20 s), o Selo e o nome. Só aparece no
  app instalado (`@media (display-mode: standalone)`): no navegador ninguém vê. Some sozinha, sem
  JavaScript, quando o Vue põe a primeira tela no `#q-app` (`#q-app:not(:empty) ~ #mg-splash`). Fica
  abaixo das janelas e dos avisos do Quasar (z-index 5000): um aviso antes da primeira tela, como o
  de loop no login, aparece por cima dela em vez de ficar escondido. No
  loja, a mesma tela é o `app/spa-loading-template.html`, que o Nuxt tira quando a página monta; ela
  só existe nas páginas que rodam no navegador (cópias e documento), que são as que o app instalado
  abre.

O Selo da splash é o do login com o azul do "Papelaria" do ícone (`#0053E2`); o nome vai em Roboto
Bold branco, em curva, como no ícone.

## O `index.html` dos apps Quasar

As tags de ícone e nome estão **escritas no `index.html`**, iguais nos 6 apps (só o nome muda, pelo
`<%= productName %>`), com `injectPwaMetaTags: false` no `quasar.config.js`. O Quasar injetava as dele
com o nome longo do manifest no `apple-mobile-web-app-title`, e o iPhone mostrava "Contas - MG…"
embaixo do ícone; também apontava para arquivos que nem existiam em contas, estoque e agro.

Os `href` vão relativos (`icons/…`): o Quasar põe o `publicPath` na frente. O `content` dos `meta`
ele não corrige, por isso o `msapplication-TileImage` vai com a barra (`/icons/…`).

O loja (Nuxt) põe as mesmas tags no `useHead` do `app/app.vue`.

## Os nomes

| Onde | Padrão | Exemplo |
|---|---|---|
| Título da aba | Nome do app — página | Contas — Títulos |
| `productName` do `package.json` | Nome do app, com acento | Negócios |
| Nome do app instalado (`name` do manifest) | Nome do app - MG Papelaria | Contas - MG Papelaria |
| Embaixo do ícone no celular (`short_name` e `apple-mobile-web-app-title`) | Nome do app | Contas |

- O título da aba é o `afterEach` do router de cada app, com o `meta.title` da rota; rota sem título
  fica só o nome do app. O pessoas ainda não tem título nas rotas e fica "Pessoas".
- O loja dá o título por página (`useSeoMeta`, "Página · MG Papelaria") e se chama "MG Papelaria"
  instalado e embaixo do ícone.

## As cores do manifest

- `background_color`: `#0F4EA8`, o azul do login, que é a cor da splash do Android.
- `theme_color` (a barra do celular e da janela do app instalado): a cor do topo do app. Nos apps
  Quasar, o azul da barra (`#1976D2`). O **loja não tem `theme_color` no manifest**: o Android pinta com
  ele a faixa de baixo (a dos botões), numa cor só para o claro e o escuro, e sem ele a faixa segue o
  tema do celular. A barra de cima do loja sai do `theme-color` do `app.vue`: o amarelo do topo no
  claro, o azul-marinho `#002269` no escuro.
- `msapplication-TileColor`: o amarelo. Cor da aba fixada do Safari (`mask-icon`): a do `theme_color`
  nos apps; o vermelho do MG no loja, que no amarelo do topo sumiria.
