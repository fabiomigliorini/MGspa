---
id: TASK-360
title: Mostrar os usuários do grupo por filial
status: Done
assignee:
  - '@fabio'
created_date: '2026-12-22 20:26'
updated_date: '2026-12-22 21:40'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 366000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Pedido do Fábio (22/12/2026): a tela do grupo de usuários (/grupo-usuarios/{id}, pessoas/src/pages/grupo-usuario/grupoUsuarioView.vue) passa para o padrão da tela do usuário (TASK-99): um card por filial com os usuários do grupo em etiquetas, espelho do card por grupo com as filiais em etiquetas no detalhe do usuário. Hoje é uma lista de usuários com as filiais na legenda (TASK-10). Propor com mockup antes de codar.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Mostrar os usuários do grupo em um card por filial, com os cards de resumo no topo
- [x] #2 Pôr usuário no grupo pela tela do grupo (+ no título Usuários por filial): escolhe o usuário e marca as filiais; o que já está no grupo vem com as filiais marcadas, para alterar ou tirar
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
22/12/2026, mockup aprovado pelo Fábio (lista com a foto do tamanho de hoje, cards de filial em col-3) e implementado (na árvore, aguardando validação). API: GrupoUsuarioResource devolve Filiais (uma por filial, com os usuários ativos: codusuario, usuario, codpessoa, pessoa, em ordem pt-BR-x-icu) e resumo (inativos que continuam no grupo, alterado = a última ligação criada ou alterada, ligacoes); Usuarios continua igual, porque a lista de grupos conta os ativos por ele. Tela (grupoUsuarioView.vue): cabeçalho do doc-9 (inicial, selo Ativo/Inativo · observações, ⓘ, editar, inativar/ativar, excluir); o card Detalhes do Grupo saiu, a observação foi para o cabeçalho. Quatro cards de resumo: Usuários ativos, Filiais (a maior), Usuários inativos que continuam no grupo, Alterado (sem data nas ligações antigas: "sem data, de antes do registro"). Um card por filial (col-12 col-sm-6 col-md-3) com a lista dos usuários: foto da pessoa (MgAvatarPessoa) ou a inicial, o usuário e o nome da pessoa; clicar abre o cadastro do usuário. O ⓘ só aparece quando o grupo tem criação ou alteração gravadas (Financeiro e Publico não têm). Testado com prints: Financeiro no PC e no celular, Administrador (16 filiais), Publico (86 usuários), editar, ⓘ, clicar no usuário e a lista de grupos.

22/12/2026, pedido do Fábio ("como adiciono um usuário no grupo através dessa tela?"): + no título Usuários por filial abre DialogGrupoUsuarioUsuario: escolhe o usuário (MgSelectUsuario) e marca as filiais (Todas/Nenhuma), pela mesma rota da janela do grupo no detalhe do usuário (PUT v1/usuario/{id}/grupo/{codgrupousuario}); o store do grupo recarrega o detalhe sem apagar a tela (usuarioFiliais). Usuário que já está no grupo: título Alterar filiais, aviso "Já está no grupo em …", as filiais dele marcadas e o botão Tirar (com confirmação). Usuário novo sem filial marcada é recusado ("Marque ao menos uma filial"). Testado no Financeiro: a emilly entrou no Centro, ganhou o Botanico e foi tirada (o banco ficou como antes); o vinicius abre com as 6 filiais marcadas.

22/12/2026, pedido do Fábio: lápis em cada usuário da lista (q-item-section side) abre a mesma janela já com ele escolhido (select travado), para tirar ou acrescentar filiais; o clique no resto da linha continua abrindo o cadastro do usuário. Testado no Estoque (andreia.imp, rosiene, o + vazio e o clique na linha), no PC e no celular.

Card Usuários inativos trocado por Desligados (22/12, decisão do Fábio): conta os usuários ativos do grupo cuja pessoa saiu, pela mesma regra do aviso laranja do detalhe do usuário (UsuarioService::desligamento: todas as contratações com rescisão até hoje, ou o cadastro da pessoa inativo). Número em laranja quando passa de zero. Conferido nos 7 grupos do dev: o SQL do GrupoUsuarioResource dá o mesmo que a regra do PHP (Estoque 4, Financeiro 3, Publico 23, Caixa 17, RH 1). Teste: /grupo-usuarios/2 e /grupo-usuarios/8, PC e celular, sem erro no console.

Desligados marcados na lista (22/12, decisão do Fábio): ícone laranja de aviso ao lado do usuário, com o motivo no tooltip. O motivo vem do GrupoUsuarioResource por usuário (desligamento, no mesmo formato do UsuarioResource), e o card conta a partir dele. A frase saiu do AvisoDesligamento para pessoas/src/utils/desligamento.js (motivoDesligamento), que os dois usam. Conferido nos 7 grupos: o motivo de cada usuário é igual ao do UsuarioService::desligamento. Fábio testou: resolveu um caso.

22/12/2026, teste com prints a pedido do Fábio, depois do commit 2f0f256d0. Passou: da lista para o detalhe; nos 7 grupos o card Usuários bate com a lista, o Filiais com os cards e o Desligados com os ícones; editar (o cabeçalho troca e os cards ficam), inativar e ativar (o selo troca e os cards ficam); excluir grupo com usuários é recusado com a mensagem e a tela fica; grupo sem usuário ativo mostra o estado vazio e os resumos zerados (resposta trocada no navegador); o aviso laranja na pessoa (bruna) depois da troca para o desligamento.js; quem não é Administrador vê o Não Autorizado; o + e o Tirar no Financeiro (a emilly entrou e saiu, o banco ficou como antes). A lista de grupos (todos) responde em 54 ms. O grupo Gerente foi restaurado como estava. Corrigido: o Inativar e o Ativar do grupo mostravam o erro do axios ("Request failed with status code …") em vez da mensagem do servidor; agora o aviso é red-5 com a mensagem do servidor (na árvore, aguardando validação).
<!-- SECTION:NOTES:END -->
