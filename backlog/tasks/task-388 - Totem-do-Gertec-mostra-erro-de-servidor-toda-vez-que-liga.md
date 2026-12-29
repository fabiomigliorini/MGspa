---
id: TASK-388
title: Totem do Gertec mostra erro de servidor toda vez que liga
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 15:57'
updated_date: '2026-12-29 16:02'
labels:
  - negocios
dependencies: []
priority: low
type: bug
ordinal: 394000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 29/12/2026: quando o Gertec TSG810 (app MGpos, /opt/www/MGpos) liga, o app abre antes da rede e mostra "Não consegui falar com o servidor" até a nova tentativa automática (TASK-332, critério #5) conseguir. No lugar disso, uma tela de abertura com o logotipo (o Selo do login, padrão do doc-18) segura o app até entrar uma rede com internet, a que vier primeiro: o Wi-Fi ou o chip. Espera no máximo 10 s; sem rede, segue para a tela de erro, que continua tentando sozinha.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Ao ligar, o Gertec mostra o logotipo em vez da tela de erro enquanto a rede não entra
- [x] #2 Segue assim que entra o Wi-Fi ou o chip, o que vier primeiro
- [x] #3 Sem rede em 10 s, segue para a tela de erro com a nova tentativa automática
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Feito no MGpos (29/12/2026): no onCreate, sem rede ativa (ConnectivityManager.getActiveNetwork() nulo), a TotemActivity mostra a abertura (ImageView em tela cheia, sem a barra de status) e espera o onAvailable da rede padrão, que é o Wi-Fi ou o chip, o que entrar primeiro; com rede já ativa, segue direto. TEMPO_ABERTURA = 10 s; sem rede até lá, iniciar() cai no erro com a nova tentativa automática da TASK-332. Imagem res/drawable-nodpi/abertura.jpg = tela_splash do icones/gerar.py (só o Selo, como o loja), 360x640 pt em 2x; o comando está no README do MGpos e gera a mesma imagem. Testado no Gertec 549: sem Wi-Fi, logotipo e erro aos 10 s; Wi-Fi ligado com o logotipo na tela, filas uns 8 s depois; reiniciando, o app abriu 2,6 s antes do Wi-Fi e foi direto para as filas.
<!-- SECTION:NOTES:END -->
