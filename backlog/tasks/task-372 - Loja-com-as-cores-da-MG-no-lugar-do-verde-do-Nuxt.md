---
id: TASK-372
title: Loja com as cores da MG no lugar do verde do Nuxt
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-24 21:51'
updated_date: '2026-12-26 17:16'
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
- [x] #1 Botões e destaques em azul: paleta própria no main.css (500 = #0053E2, o azul da Walmart) e primary dela no app.config.ts, no lugar do verde do Nuxt
- [x] #2 Topo das cópias amarelo (#FFEC00) com o logotipo horizontal no lugar do texto MG Papelaria
- [x] #3 Filas com cores diferentes entre si: normal (primary), preferencial (secondary) e rápido (info) hoje ficariam todas azuis
- [x] #4 Lista Sistema/Claro/Escuro no topo para o cliente trocar o tema (UColorModeSelect), guardada no navegador; sem escolher, segue o sistema
- [x] #5 Escuro com o fundo preto azulado e o mesmo azul do claro (#0053E2) nos botões, com letra branca
- [x] #6 Papelaria e ® do logotipo no azul dos botões (#0053E2)
- [x] #7 No escuro, o topo azul-marinho (mg-azul-900) com o logotipo original no quadro amarelo de cantos arredondados, e o Cópias e os botões do topo em cinza claro
- [x] #8 Ícone da aba do navegador com o selo da MG no lugar do verde do Nuxt
- [x] #9 Instalar na tela inicial do celular com o selo da MG e o nome MG Papelaria (só o manifesto, sem service worker)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
24/12: azul e topo feitos. app/assets/css/main.css: paleta mg-azul (50 a 950, o #3F3FC4 do logo no 500) e mg-amarelo (#FFEC00) no lugar do verde do Nuxt; app/app.config.ts: primary mg-azul e neutral slate (o cinza azulado do mockup aprovado, no lugar do zinc). layouts/copias.vue: UHeader com fundo mg-amarelo também no escuro e o logotipo horizontal (public/mg-papelaria.svg, a cópia limpa do SVG do Inkscape) no lugar do título em texto; o Cópias fica text-toned / dark:text-inverted, escuro em cima do amarelo nos dois modos. Conferido no navegador, claro e escuro. Sem o verde do Nuxt, o success volta ao verde padrão do Tailwind.

24/12: decisão do Fábio, filas iguais ao PDV e ao totem: app.config.ts com secondary purple (preferencial) e info teal (rápido); normal fica no azul do logo (primary) e retirada no warning (yellow). Conferido no navegador: text-secondary e text-info saem roxo e verde-azulado. O aviso do editor da montagem (text-info) também fica verde-azulado.

24/12: secondary trocado de purple para violet: o deep-purple do PDV (#673AB7) tem o tom do violet (H 295 x 294 em OKLCH; o purple é 305), e o Fábio escolheu violet no chat da TASK-367. Combinado com a sessão da TASK-367: ela commita o layouts/copias.vue na versão dela (topo em texto), só pelo índice; o topo amarelo com o logotipo fica na árvore como diferença em cima do commit dela, para entrar no commit desta task com main.css, app.config.ts e public/mg-papelaria.svg.

24/12: decisão do Fábio: o success continua verde (o padrão do Tailwind), no Sua vez!, no Pedido salvo e no Pronto.

24/12: lista do tema (AC 4) em layouts/copias.vue: UColorModeSelect variant none, texto escuro em cima do amarelo nos dois modos; no celular o botão mostra só o ícone (value hidden sm:inline) e a lista abre na largura dos nomes. Conferido a 360, 390 e 800 px: não transborda, e a escolha fica guardada (localStorage nuxt-color-mode) depois de recarregar.

26/12: o Fábio achou fraco o azul #3F3FC4 (puxa para o roxo, e os tons saíram arroxeados). Pediu paletas de marcas profissionais que combinem com o logo (Mercado Livre, IKEA, Best Buy, Walmart; valores de sites de cores de marca, aproximados) e escolheu a da Walmart com o topo amarelo como o do Mercado Livre: mg-azul refeita com o 500 = #0053E2 (os outros tons em OKLCH); o topo continua no amarelo do logo (#FFEC00), para o fundo do logotipo não ficar com emenda. Conferido no navegador, /copias e /copias/setor/centro, claro e escuro.

26/12: escuro: o Fábio gostou do escuro do GitHub e escolheu o azul exato da Walmart também no escuro. main.css: no .dark do layer theme, os fundos, textos e bordas do @primer/primitives (fundo #0D1117, card #151B23, borda #3D444D, texto #F0F6FC, apagado #9198A1), no lugar do slate-950 azulado; no layer base (o Nuxt UI injeta o .dark dos tons no theme depois do main.css, e uma regra dentro do theme não chegava ao CSS servido): .dark --ui-primary no 500 (o Nuxt UI usaria o 400) e .dark .bg-primary com --ui-text-inverted branco (o Nuxt UI escurece o texto invertido no escuro). public/mg-papelaria.svg: o Papelaria de #0000FF para #0053E2, e o ® de #3F3FC4 para #0053E2 (pedido depois, no mesmo dia). Conferido no navegador, /copias e /copias/setor/centro, claro e escuro: botão #0053E2 com letra branca nos dois.

26/12: o Fábio pediu o fundo do escuro num preto azulado. Comparados lado a lado o slate de antes (#020618), o GitHub (#0D1117) e três pretos azulados no matiz da paleta (OKLCH 262): escolheu o mais azul, o Forte. main.css, .dark: página #050F26, card #0A1731, elevado #13213C, acentuado #1A2844, borda #303D55 (forte #586478); os textos continuam os do GitHub. O botão sobre o card fica com o mesmo contraste do GitHub (2,8:1). Conferido no navegador, /copias e /copias/setor/centro, claro e escuro.

26/12: reaberta para o topo do escuro (AC 7). O Fábio comparou o topo amarelo, o azul-marinho com o logotipo repintado (Papelaria branco, amarelo, vermelho e azul escuros, tudo no azul do botão) e o amarelo escuro (vira verde-oliva), e escolheu o marinho com o logotipo original no quadro amarelo: um arquivo só de logotipo para os dois temas. layouts/copias.vue: o UHeader com dark:bg-primary-900 e dark:border-primary-900 (#002269, sem a linha de baixo), o logotipo com rounded-md (no claro os cantos somem no amarelo), e o Cópias e a lista do tema só text-toned, que no escuro é o cinza claro #D1D7E0 (saiu o dark:text-inverted). Conferido no navegador, /copias e /copias/setor/centro, claro e escuro.

26/12: reaberta para o ícone da aba (AC 8), que ainda era o verde do Nuxt. public/favicon.ico refeito do logotipo Selo que o Fábio mandou (MG Papelaria Selo.svg): quadrado de fundo amarelo #FFEC00 com o MG #FF0000 e o Papelaria no azul #0053E2, como no logotipo do topo; sem o ®, que nesse tamanho vira um ponto. ICO com 16, 32 e 48 px. Conferido que o servidor de dev entrega o arquivo novo.

26/12: reaberta para instalar na tela inicial (AC 9), decisão do Fábio: só o manifesto, sem service worker (o "sua vez" segue como hoje, só com a página aberta; aviso com a tela apagada, receber arquivo pelo Compartilhar e abrir sem rede ficam para quando pedirem). public/manifest.webmanifest no padrão dos apps Quasar (nome e short_name MG Papelaria, id com.mgpapelaria.loja, standalone, portrait, start_url /, theme_color #FFEC00); ícones do mesmo selo quadrado do favicon: icons/icon-192x192.png e icon-512x512.png, icon-maskable-512x512.png (o desenho a 71,5% no centro, dentro do círculo que o Android recorta) e apple-touch-icon.png 180 px. app.vue: link do manifesto e do apple-touch-icon, apple-mobile-web-app-title MG Papelaria (no iPhone, no lugar do título da página) e theme-color na cor do topo, #FFEC00 no claro e #002269 no escuro (segue a escolha do tema). Conferido no Chrome sem tela, claro e escuro: manifesto sem erros; para instalar, só faltam o https de verdade e a janela normal (no dev o certificado é autoassinado).
<!-- SECTION:NOTES:END -->
