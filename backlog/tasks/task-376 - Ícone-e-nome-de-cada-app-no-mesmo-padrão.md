---
id: TASK-376
title: Ícone e nome de cada app no mesmo padrão
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-26 17:40'
updated_date: '2026-12-26 19:53'
labels:
  - pessoas
  - notas
  - negocios
  - contas
  - estoque
  - agro
  - loja
  - api
dependencies: []
priority: low
type: enhancement
ordinal: 382000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Decisão do Fábio (26/12/2026): cada app tinha o ícone e o nome de um jeito. O estoque e o agro usavam o banco do contas (no agro só a aba tinha a folhinha verde), o favicon.ico do pessoas era o M da API, o ícone do Windows do notas era o logotipo do Quasar, o safari-pinned-tab.svg era um PNG com nome de .svg, contas/estoque/agro não tinham o ícone do iPhone (404 nos links que o Quasar injeta), e o título da aba variava (Pessoas, Notas & Docs Fiscais, Negocios sem acento, MG Contas — página).

Padrão aprovado nos mocks: o desenho D, o quadrado amarelo #FFEC00 com o MG #FF0000 reto (sem a inclinação de 16,6° do logotipo) e o nome do app reto embaixo, no azul do Papelaria (#0053E2); o loja e a barra azul das telas (MgPageTitle) ficam com o MG inclinado do MGPapelariaQuadrado.svg, sem nome. Um SVG-fonte por app e um script geram todos os tamanhos (pasta icones/ na raiz).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Desenho-fonte por app: D com o nome (pessoas, notas, negocios, contas, estoque, agro, API) e o MG inclinado sem nome no loja
- [x] #2 Script gera todos os arquivos de cada app a partir do desenho-fonte
- [x] #3 Aba: favicon.svg, favicon.ico (16/32/48) e icons/favicon-16/32/96/128.png, com os links do index.html iguais nos 6 apps
- [x] #4 App instalado: icons/icon-128 a 512 e a versão com margem para o Android (maskable) no manifest
- [x] #5 iPhone: apple-icon 120/152/167/180 em todos
- [x] #6 Windows e Safari: ms-icon-144x144.png e safari-pinned-tab.svg de verdade, em uma cor só
- [x] #7 Título da aba 'Nome do app — página' nos 6 apps (o pessoas só 'Pessoas' até as páginas terem nome)
- [x] #8 Loja no mesmo padrão: aba, atalho do iPhone e do Android e manifest com o nome MG Papelaria
- [x] #9 API: ícone da aba com o nome API
- [x] #10 Arquivos sem uso apagados: MGPapelariaSelo.svg (5 apps), MGPapelaria.png, fundologin.jpg e profile.svg (pessoas), favicon.ico.old (negocios), favicon.svg do banco e da folhinha
- [x] #11 Padrão escrito num doc do backlog/docs, com um parágrafo no CLAUDE.md apontando para ele
- [x] #12 Splash no azul do login: no Android a cor lisa do sistema; no iPhone e no iPad a imagem com o fundo do login, o Selo e o nome do app embaixo (o loja sem nome)
- [x] #13 Tela com o fundo do login mexendo (uma volta a cada 6 s), o Selo e o nome, só no app instalado, enquanto o app carrega; some sozinha quando o app abre
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
26/12: o loja já instala na tela inicial desde o bfacbfeb5 (TASK-372, outra conversa): public/manifest.webmanifest com o nome MG Papelaria, theme_color amarelo (no escuro o app.vue troca para o azul-marinho #002269), icons/icon-192, 512 e maskable-512 e o apple-touch-icon.png na raiz, todos com o Selo. Nesta task, a estrutura fica e trocam o desenho (MG inclinado) e o background_color (#FFEC00).

26/12: feito. icones/gerar.py (Python 3 + Inkscape + ImageMagick + Roboto Condensed Bold) gera tudo a partir do icones/MGPapelariaQuadrado.svg e do nome: favicon.svg (o desenho-fonte, nome em curva), favicon.ico 16/32/48, icons/favicon-16/32/96/128, icon-128 a 512, icon-maskable-512 (desenho dentro do círculo de 78%), apple-icon-120/152/167/180, ms-icon-144, safari-pinned-tab.svg (preto, sem fundo) e 19 splashes do iPhone e do iPad em pé (lista SPLASHES, repetida nos links). MG reto = rotate(16,6°) do logotipo, achado pela menor altura da caixa. Na API só o favicon.ico, que todas as páginas e relatórios usam sem link.

Apps Quasar: index.html com as tags escritas, iguais nos 6 (theme-color, apple-mobile-web-app-capable/title com o productName, msapplication, ícones e splashes), e injectPwaMetaTags: false no quasar.config.js: o Quasar punha o name longo do manifest no apple-mobile-web-app-title. Manifest: background_color #FFEC00 e o maskable. productName: Notas, Negócios, Contas, Estoque, Agro (o pessoas já era Pessoas). Título da aba: afterEach do router com 'Nome — meta.title' (novo no notas e no negocios; contas, estoque e agro sem o MG); o pessoas não tem meta.title nas rotas e fica 'Pessoas'.

Loja: app.vue com as mesmas tags no useHead (mask-icon no vermelho do MG), manifest.webmanifest com background_color #FFEC00 e os mesmos tamanhos; o apple-touch-icon.png da raiz saiu (vai pelos links de icons/).

Apagados: MGPapelariaSelo.svg (notas, negocios, contas, estoque, agro), MGPapelaria.png, fundologin.jpg, profile.svg e icons/favicon.ico (pessoas), favicon.ico.old (negocios). Padrão escrito no doc-18 e na seção do CLAUDE.md.

Conferido no dev: os 6 apps entregam o título novo, o apple-mobile-web-app-title curto e as 19 splashes; todos os 37 links de ícone e do manifest de cada app respondem 200, e os 38 do loja também (head lido no Chrome headless depois de montar, porque /copias é ssr: false). No dev os apps rodam em SPA, sem manifest: o manifest só entra no build PWA.

26/12: o Fábio quis caprichar na splash. Mocks: fundos com degradê (dourado, azul da barra, raios, marca d'água) e animações; escolheu o azul e pediu igual ao login da API (login.blade.php: linear-gradient(-45deg, #1976d2, #1565c0, #0d47a1, #3490dc), 400%, que anda), com o logotipo MG Papelaria e o nome do app embaixo. Escolhido o mock I: o Selo do login (o Papelaria no azul novo #0053E2) com o nome em branco embaixo e o fundo dando uma volta a cada 6 s (no login são 20 s, que não andam no segundo em que a splash fica na tela). A tela animada aparece só no app instalado (display-mode standalone). O loja igual, sem nome. Saem a splash amarela e o background_color amarelo.

26/12: splash no azul do login feita. O gerador faz icons/splash-selo.svg (o Selo do login com o Papelaria #0053E2), icons/splash-nome.svg (o nome em Roboto Bold branco, em curva; o loja não tem) e as 19 apple-splash do iPhone e do iPad em JPEG qualidade 92: o degradê não comprime em PNG (1,8 MB cada, 35 MB por app; em JPEG 130 KB, 2,2 MB por app, sem diferença que se veja). Manifest: background_color #0F4EA8 (a média do degradê do login), a cor lisa da splash do Android, nos 6 apps e no loja. Tela animada: bloco #mg-splash no fim do body do index.html dos 6 apps (fundo do login a 400% andando, uma volta a cada 6 s, Selo de 190 px e o nome), só em @media (display-mode: standalone); some sem JavaScript quando o Vue põe a primeira tela no #q-app (#q-app:not(:empty) ~ #mg-splash, esmaece em 0,3 s). No loja é o app/spa-loading-template.html (só o Selo), que o Nuxt põe depois do #__nuxt e tira quando a página monta; só existe nas rotas ssr: false (/copias, /documento). As apple-splash ficam fora do precache do service worker (globIgnores no extendGenerateSWOptions). Conferido no Chrome headless com a condição do @media trocada por all no HTML servido (o headless não simula o display-mode): aparece com o Selo e o nome no contas, some ao montar; no loja só o Selo até a página montar; numa aba comum fica display: none. Os 21 links de splash de cada app e o do loja respondem 200. doc-18 e CLAUDE.md atualizados.

26/12: testes. Build PWA de produção dos 6 apps (quasar build -m pwa no container, como o deploy) servido em localhost e aberto no Chrome headless com token falso e a API cortada (o validarToken segue otimista sem rede), para o app montar de verdade: a splash aparece e some em ~1 s com o esmaecimento, título 'Nome — página', manifest sem erro (Page.getAppManifest), instalável (getInstallabilityErrors vazio), service worker ativo sem nenhuma apple-splash no precache e com as duas SVGs da splash. Loja: nuxt build numa cópia em /tmp do container (para não mexer no .nuxt do dev), mesmo teste: splash some ao montar, manifest sem erro, instalável, as tags no head. Arquivos: os 34 PNG/JPG de cada app no tamanho do nome, sem transparência nos que o celular põe em fundo preto, favicon.ico 16/32/48, safari-pinned-tab em uma cor, lista de aparelhos igual no script, nos 6 index.html e no app.vue. Gerador determinístico (rodar de novo dá os mesmos bytes). Corrigido: (1) gerar.py com nome de app errado terminava sem erro e sem gerar nada; agora para e lista os apps. (2) A splash em z-index 9999 escondia os avisos do Quasar (Notify 9500, janelas 6000) que aparecem antes da primeira tela, como o 'Loop infinito detectado no login' do guard (a primeira navegação é cancelada e o #q-app fica vazio): a pessoa via a splash para sempre. Agora 5000, acima da barra e do painel lateral (2000/3000) e abaixo das janelas e avisos. (3) A aba da tela inicial do notas ficava 'Notas — Notas & Documentos Fiscais'; decisão do Fábio: a rota home sem title, a aba fica 'Notas' e a barra azul continua com o nome do layout.

26/12: menu de apps (Ctrl+M) fica com os símbolos do Material, decisão do Fábio. MGPapelaria.jpg (o logotipo comprido em foto, CMYK 1657x313) apagado dos 5 apps: no contas, notas, estoque e agro não tinha uso; no negocios o cabeçalho do orçamento (OrcamentoPage e OrcamentoTermicaPage) passa a usar o negocios/public/mg-papelaria.svg, cópia do logotipo do loja (mesmo desenho, com o azul #0053E2 e o ®), a pedido do Fábio. Conferido na impressão em PDF do cabeçalho com o CSS da página: mesmo lugar e tamanho, mais nítido.
<!-- SECTION:NOTES:END -->
