---
id: TASK-382
title: Loja não convida o cliente a instalar o app
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-28 22:12'
updated_date: '2026-12-28 22:34'
labels:
  - loja
dependencies: []
priority: low
type: feature
ordinal: 388000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio (28/12/2026): no Chrome do Android a loja não mostra nada sugerindo instalar o app. O site é instalável (Chrome 158 e Brave 159 sem erro de instalação, beforeinstallprompt dispara mesmo sem service worker), mas o aviso nativo do Chrome no Android é decisão do navegador: aparece pouco e some por meses depois de fechado. Solução decidida com prévia: cartão próprio da loja, flutuando embaixo (forma A).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Cartão embaixo com o ícone, 'Instale o app da MG Papelaria', o texto curto, 'Agora não' e 'Instalar'
- [x] #2 Aparece uns 3 segundos depois de abrir as cópias, já na primeira visita
- [x] #3 'Instalar' abre a janela de instalação do próprio navegador (Chrome no Android e no computador)
- [x] #4 'Agora não' esconde o cartão por 7 dias naquele navegador
- [x] #5 No iPhone o cartão ensina o caminho: Compartilhar e depois Adicionar à Tela de Início, com 'Entendi' (mesmos 7 dias)
- [x] #6 Não aparece para quem já abre pelo app instalado
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Feito em 28/12/2026: plugin app/plugins/instalar.client.ts guarda o beforeinstallprompt (e segura a faixa do Chrome com preventDefault); composable useInstalarApp guarda o aviso; cartão app/components/InstalarApp.vue no layout, só nas páginas com definePageMeta({ instalar: true }): /copias, /copias/setor e /copias/atendimento (o balcão é do PDV e o documento é do colaborador, ficam sem). Cancelar a janela de instalação do navegador conta como Agora não (7 dias, localStorage instalar:adiado). No iPhone (ou iPad, que se diz Mac com tela de toque) o cartão aparece sem o evento, com o caminho do Compartilhar.
Testado no Chrome sem tela (28/12): cartão aparece ~3 s depois de a página montar; Agora não esconde e recarregar não traz de volta; 8 dias depois volta; balcão sem cartão; Instalar some com o cartão; iPhone com Entendi; display-mode standalone sem cartão.
Dev: em loja-dev.mgpapelaria.com.br:8090 o Chrome recusa instalar (certificado do dev, not-from-secure-origin), então lá o cartão do Android não aparece; em https://localhost:8090 aparece. Na produção o certificado é de verdade.

Testes de 28/12 no build de produção (node .output/server, Chrome sem tela, 24 cenários): cartão em ~3,5 s; continua ao ir da entrada ao setor; Agora não some, 6,9 dias não volta, 7 dias volta; Instalar chama a janela do navegador uma vez e o cancelar esconde por 7 dias; appinstalled tira o cartão; balcão e documento sem cartão; iPhone e iPad (Mac com toque) com o caminho e Entendi; Mac sem toque e app instalado sem cartão; claro, escuro e computador conferidos no print.
<!-- SECTION:NOTES:END -->
