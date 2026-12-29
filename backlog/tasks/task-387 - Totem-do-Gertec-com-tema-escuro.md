---
id: TASK-387
title: Totem do Gertec com tema escuro
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 15:47'
updated_date: '2026-12-29 16:02'
labels:
  - negocios
dependencies: []
priority: low
type: feature
ordinal: 393000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 29/12/2026: o totem de senhas do Gertec TSG810 (app MGpos, /opt/www/MGpos) ganha tema escuro. Fica escuro quando o tema escuro do Android estiver ligado (Configurações → Tela → Tema escuro, ou pelo cabo com adb shell cmd uimode night yes). O tablet (/totem do Negócios) continua claro. O totem nasceu na TASK-332.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 O totem do Gertec fica escuro quando o tema escuro do Android está ligado, e claro quando está desligado
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Feito no MGpos (29/12/2026): values-night com as cores do escuro do app loja (fundo #0A1731, cards #13213C, borda #303D55, textos do escuro do GitHub #F0F6FC/#D1D7E0/#9198A1), Tema com pai Theme.Material.NoActionBar no escuro. As cores das filas ficam as do claro, menos o roxo do Preferencial, que sobe para o deep-purple-3 (#9575CD) porque no marinho não se lia. Cor nova superficie (fundo de card e tecla) e barra (barra de status). O claro ficou igual. README: passo 5 ganhou adb shell cmd uimode night yes; o tema escuro continua depois de religar (conferido no Gertec 549).
<!-- SECTION:NOTES:END -->
