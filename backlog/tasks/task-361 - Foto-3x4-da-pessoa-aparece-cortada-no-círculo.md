---
id: TASK-361
title: Foto 3x4 da pessoa aparece cortada no círculo
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-22 21:15'
updated_date: '2026-12-22 21:37'
labels:
  - components
dependencies: []
priority: medium
type: feature
ordinal: 367000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
A foto principal da pessoa física é 3:4, como a 3x4 de documento (PessoaMidiaService::retrato), mas todo avatar mostra a foto num círculo (MgAvatar, q-avatar com q-img ratio 1) e o menu do usuário numa foto quadrada (MgUserMenu, q-img ratio 1): o círculo corta o alto da cabeça e os ombros, e no menu a faixa com o nome cobre a boca. No dev, 36 das 46 fotos principais são 3:4.

Decidido em 22/12/2026, com prévia: quando a foto for 3:4, o avatar vira um retrato 3:4 de cantos arredondados, em todo lugar, inclusive na bolinha de 28 px da barra azul. A pessoa física sem foto também fica 3:4, com a inicial, para alinhar nas listas. Depois dos prints, as 10 pessoas físicas com foto quadrada antiga também ficam no retrato, cortadas nas laterais: pessoa física é sempre retrato, e a jurídica continua no círculo.

Como ficou: o MgAvatar ganhou a prop `retrato` (largura 0.75em do q-avatar, cantos 0.12em, q-img 3:4), e o MgAvatarPessoa liga ela pelo `fisica` que a rota do avatar já devolvia, sem mudança na API. O menu do usuário (MgUserMenu) usa a foto 3:4 quando a pessoa é física. A janela do usuário, os cabeçalhos, as listas, o select e o MgInfoCriacao mudam juntos, porque todos usam o MgAvatarPessoa.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Foto de pessoa física aparece num retrato 3:4 de cantos arredondados em todo avatar da pessoa (listas, select, cabeçalho da pessoa e do usuário, MgInfoCriacao e barra azul); a foto quadrada antiga é cortada nas laterais
- [x] #2 Menu do usuário e janela do usuário mostram a foto 3:4 inteira
- [x] #3 Pessoa física sem foto aparece no retrato 3:4 com a inicial
- [x] #4 Confirmação do ponto por reconhecimento, no negócios, mostra o rosto no retrato 3:4
<!-- AC:END -->
