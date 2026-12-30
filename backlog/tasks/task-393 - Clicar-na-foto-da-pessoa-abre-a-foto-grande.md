---
id: TASK-393
title: Clicar na foto da pessoa abre a foto grande
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-29 21:42'
updated_date: '2026-12-30 19:28'
labels:
  - components
dependencies: []
priority: low
type: feature
ordinal: 399000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio em 29/12/2026: ao clicar na foto da pessoa (MgAvatarPessoa), abrir uma janela com o nome da pessoa, a foto e o link para a pessoa.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Clicar na foto da pessoa abre a janela com a foto grande e o nome, e o nome leva para a pessoa, em toda tela (inclusive na linha que leva a outro lugar: a foto abre a janela, o resto da linha segue igual)
- [x] #2 Na barra azul, a foto do usuário continua abrindo o menu do usuário
- [x] #3 Na tela da pessoa e no cabeçalho do usuário a foto também abre a janela nova (saem o atalho da galeria e a janela do usuário pela foto)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Decisões do Fábio em 29/12/2026: o componente se comporta sempre igual (nada de exceção por tela); o parâmetro sem-janela só onde a foto é o próprio botão de outra coisa (o menu do usuário, MgUserMenu); a janela segue a MgDialogUsuario, com o nome como link (sem item embaixo).

Técnico: components/midia/MgAvatarPessoa.vue ganha a prop semJanela e o q-dialog ao lado do avatar (inheritAttrs: false + v-bind=$attrs no MgAvatar, por ter duas raízes); o clique faz preventDefault + stopPropagation para não navegar a q-item com :to/:href. Foto da janela = url.card da avatarPessoaStore (sem chamada nova). Link: router-link /pessoa/{cod} no app Pessoas, href PESSOAS_URL nos outros. Saíram os @click do PessoaView (galeria?.abrirPrincipal) e do CabecalhoUsuario (dialogFoto); o abrirPrincipal exposto pela MgGaleriaPessoa/MgGaleria ficou sem uso.

29/12, depois de ver a primeira versão: a janela passou a ser como o cartão do menu do usuário (MgUserMenu), com a foto (url.card) cobrindo o cartão inteiro e o nome (o link) na faixa cinza embaixo; sem foto, a inicial ao lado do nome, como no menu.

Teste no Chrome sem tela, Pessoas do dev (29/12): cabeçalho da pessoa com e sem foto, nome na janela (fecha na própria pessoa, navega na lista), menu do usuário abre o menu, Alterado por abre a janela e o resto da linha segue abrindo a janela do usuário, lista de pessoas não navega ao clicar na foto, select de pessoa não escolhe ao clicar na foto. Sem aviso no console.

30/12: saiu o abrirPrincipal que ficou sem uso (MgGaleria e MgGaleriaPessoa, com a ref da galeria).
<!-- SECTION:NOTES:END -->
