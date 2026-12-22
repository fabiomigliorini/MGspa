---
id: TASK-99
title: Refatorar permissões e excluir campos obsoletos do cadastro de usuário
status: Done
assignee:
  - '@fabio'
created_date: '2026-09-16 12:16'
updated_date: '2026-12-22 20:15'
labels:
  - pessoas
dependencies: []
priority: medium
type: bug
ordinal: 98000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
O cadastro de usuário do pessoas (/usuarios/:codusuario e /usuarios/:codusuario/editar) acumulou campos de permissão de épocas diferentes: uns gravam coisas que o MGspa não lê mais, outros não mostram o que de fato vale. Hoje a autorização vem de dois lugares: grupos por filial (tblgrupousuariousuario, lido pelo Autorizador) e, para o dinheiro, o papel do usuário em cada portador (tblportadorusuario: depositante, operador, gestor). O RBAC Yii legado não conta.

Refatorar a tela: tirar os campos obsoletos, conferir que cada campo que fica grava o que o backend lê (UsuarioController grupos, gruposAdicionarERemover) e mostrar no usuário as permissões que ele tem em outras entidades, começando pelos portadores.

Campo obsoleto já identificado: Portador (tblusuario.codportador, FormUsuario.vue:65 e perfil.vue:138). Nada no MGspa lê; só o MGsis legado (LiquidacaoTituloController, TituloAgrupamentoController, NegocioFormaPagamento). A permissão do dinheiro passou para o papel no portador (commit 44d585388). No dev, 34 de 86 usuários ativos têm o campo preenchido.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Campos obsoletos saem do cadastro de usuário, começando pelo Portador (tblusuario.codportador)
- [x] #2 Cada campo de permissão que fica na tela grava o que o backend lê (grupos por filial em tblgrupousuariousuario)
- [x] #3 A tela do usuário mostra e altera o papel dele em cada portador (depositante, operador, gestor), que continua alterável também no detalhe do portador no Contas
- [x] #4 O RH gera o usuário da pessoa física pela tela da pessoa, no lugar do Usuário, escolhendo uma de três senhas sugeridas
- [x] #5 Só o Administrador e o RH criam usuário e mexem nos grupos dele pela API; qualquer outro login é recusado
- [x] #6 Colaborador desligado ou com cadastro inativo que ainda tem usuário ativo mostra um aviso no detalhe do usuário e no da pessoa
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Decisões de 21/12/2026 (gerar usuário pela tela da pessoa, juntado nesta task a pedido do Fábio):
- Objetivo: o RH cadastra a pessoa e já gera o usuário dela; as permissões que faltarem se ajustam depois, abrindo o usuário pelo link.
- Botão no card Detalhes da Pessoa (pessoas/src/components/pessoa/CardDetalhesPessoa.vue), no lugar do item Usuário; só para pessoa física; aparece para o grupo Recursos Humanos (e o Administrador).
- O usuário nasce sem grupo: Meu Painel, Minha Escala, Meus documentos e os comprovantes do ponto já abrem para qualquer login (rotas meu-painel, documento/meus, ponto/meu). O Publico não serve: libera editar pessoas.
- Senha de 8 caracteres, letras e números sorteados do nome, do nome da mãe, do CPF e do nascimento; a tela sugere três e o RH escolhe uma. Sorteado, não fórmula fixa: CPF, nascimento e filiação aparecem na tela da pessoa para quem tem Publico.
- Refatorar a amarração do usuário aos grupos/filiais e incluir as permissões especiais, como o papel no portador (critérios 2 e 3).

- Achado em 21/12/2026: as rotas de usuário (usuario/criar, apiResource usuario, usuario/{id}/grupos, usuario/{id}/grupos-usuarios) e as de grupo-usuario não têm Autorizador; qualquer login consegue criar usuário e se dar o grupo Administrador pela API. Decisão do Fábio: quem cria é o Administrador e o RH (critério 5).

- 21/12/2026: o RH dá todos os grupos, menos Administrador; só um Administrador faz outro Administrador (critério 5).

- 21/12/2026: o papel no portador se altera nos dois lugares, na tela do usuário e no detalhe do portador no Contas (critério 3). Vale a mesma regra de hoje (PortadorUsuarioController): altera o gestor do portador ou o Administrador.

- 21/12/2026, desenho aprovado: as permissões saem do formulário de editar (as 126 caixinhas, grupo × filial) e vão para o detalhe do usuário em dois cards. Grupos: uma linha por grupo com as filiais embaixo, o lápis abre a janela do grupo (select do grupo + checkbox das filiais, Todas/Nenhuma), o + acrescenta; o Administrador aparece desabilitado para o RH, com o motivo. Portadores: uma linha por portador com o papel, o lápis abre a janela (select do portador + rádio Depositante/Operador/Gestor, Tirar/Cancelar/Salvar), o + acrescenta; portador em que quem está logado não é gestor aparece sem lápis. O formulário de editar fica só com os dados do usuário.

- 21/12/2026: o RH altera e inativa qualquer usuário, inclusive Administrador, e mexe nos outros grupos dele; só não dá nem tira o grupo Administrador (critério 5).
- Critério 1, levantamento: só o Portador sai da tela (FormUsuario e perfil). A Filial do usuário (tblusuario.codfilial) fica: o Contas usa como filial padrão (pagamento, pix, cobrança, portadorStore) e o Lio também. codecf e codoperacao nem aparecem na tela.

- 21/12/2026: o RH troca a senha de qualquer usuário, menos a de um Administrador (critério 5).

- 21/12/2026: o menu Usuários (a lista) aparece para o RH; o cadastro dos grupos (Grupo Usuários) continua só do Administrador.

- Implementado em 21/12/2026 (na árvore, aguardando validação): API — PessoaUsuarioController (GET pessoa/{id}/usuario/sugestao, POST pessoa/{id}/usuario), UsuarioController::grupoFiliais (PUT usuario/{id}/grupo/{codgrupousuario}), UsuarioPortadorController (GET/PUT/DELETE usuario/{id}/portador[/{codportador}]); Autorizador do RH em todas as rotas de usuário, só a lista do grupo-usuario aberta ao RH, o resto do grupo-usuario e o excluir usuário só do Administrador; UsuarioService::confereGrupoAdministrador e confereTrocaDeSenha. Pessoas — DialogGerarUsuario, CardGruposUsuario + DialogUsuarioGrupo, CardPortadoresUsuario + DialogUsuarioPortador; FormUsuario sem Portador e sem a matriz de permissões (criar vai para o detalhe do usuário); Portador saiu do detalhe e do perfil; menu e páginas de usuário abertas ao RH; Meu perfil continua lendo o próprio usuário.

- 21/12/2026: o RH inativa; excluir usuário é só do Administrador (tela e API).

- 21/12/2026, pedido do Fábio: aviso (faixa laranja) no detalhe do usuário e no da pessoa quando o colaborador foi desligado (todas as rescisões até hoje) ou o cadastro da pessoa está inativo e o usuário continua ativo. Só avisa; quem inativa é o botão Inativar do usuário. Na produção em 21/12: 7 usuários ativos com a pessoa inativa e 6 de colaborador desligado.

- Critério 6 implementado: UsuarioService::desligamento (regra única), devolvido em UsuarioResource e PessoaResource (UsuarioS agora traz o inativo); componente AvisoDesligamento no detalhe do usuário (usuário ativo) e no da pessoa (só para o RH, com o link dos usuários ativos).

- 21/12/2026, pedidos do Fábio depois do commit 4c36af43b (na árvore, aguardando validação): o formulário de criar/editar usuário virou janela (DialogUsuario): o lápis do card Detalhes edita e o + da lista cria. As páginas /usuarios/novo e /usuarios/{id}/editar saíram e redirecionam. Os cards Grupos e Portadores ganharam espaço entre eles.
- 21/12/2026: botão Copiar no card Grupos (DialogCopiarPermissoes, POST usuario/{id}/permissoes/copia). Decisão do Fábio: copia grupos com as filiais e portadores com o papel de outro usuário, substituindo os que o usuário tem. O grupo Administrador e os portadores em que quem copia não é gestor ficam como estão, com aviso.

- 21/12/2026, teste com prints a pedido do Fábio (na árvore, aguardando validação). Passou: copiar como Administrador (a edjane ficou igual ao gustavo; o banco foi restaurado depois), copiar como RH (o grupo Administrador e os portadores sem gestor ficaram de fora, com aviso), copiar do próprio usuário é recusado, as faixas de desligado nas duas telas, os redirecionamentos de /usuarios/novo e /editar, e a API com rollback (gerar, criar, editar, copiar, grupo Administrador, senha de Administrador, excluir, portador sem gestor, lista sem RH). Corrigido: (1) gerar usuário para pessoa com o cadastro inativo criava na hora o caso do aviso: a API recusa e o + fica desabilitado com o motivo. Colaborador desligado com o cadastro ativo gera, decisão do Fábio: pode voltar como diarista ou acessar como cliente; (2) a sugestão de usuário pulava para o Junior (joao.junior): Junior, Filho, Neto e Sobrinho não contam como sobrenome; (3) criar pela lista aceitava usuário de 2 letras e com maiúscula, e na edição um nome repetido dava erro 500: UsuarioRequest com as regras da tela; (4) a regra do nome (4 a 20, minúsculas) vale só quando o nome muda, porque edi e eva existem com 3 letras; (5) a janela de usuário tinha os campos colados (Filial no Senha): grade row q-col-gutter-md e hide-bottom-space.
- 22/12/2026, pedido do Fábio ("esses cards não encaixam"): o detalhe do usuário foi redesenhado pelo mockup aprovado. Cabeçalho do doc-9 (CabecalhoUsuario, que era o CardDetalhesUsuario): a foto da pessoa do tamanho da tela da pessoa (MgAvatarPessoa, 96px; 72px no celular), usuário, selo Ativo/Inativo · pessoa (link) · filial e as ações à direita. Quatro cards de resumo (ResumoUsuario, GET usuario/{id}/resumo, UsuarioService::resumo): Cargo (cargo atual da contratação mais recente · filial · desde a contratação), Último acesso (oauth_access_tokens, porque o tblusuario.ultimoacesso parou de ser gravado; e em quantos dos últimos 30 dias acessou), Usuário desde (criado por) e Permissões alteradas (a última linha criada ou alterada em tblgrupousuariousuario e tblportadorusuario; grupo ou portador tirado não deixa data). Embaixo, um card por grupo com as filiais em etiquetas e um card por papel de portador (Gestor, Operador, Depositante), clicar na etiqueta abre a janela onde quem está logado pode alterar; todos col-12 col-md-6 col-lg-4. Formatador novo formataDataRecente no @components/formatters ("hoje 14:35", "ontem 14:35", antes disso a data).
- 22/12/2026, pedidos do Fábio no mesmo redesenho: (1) clicar na foto abre a janela do usuário (componente compartilhado @components/MgDialogUsuario: a foto grande, usuário, link da pessoa, usuário desde e os grupos; o link do cadastro do usuário só para o RH e o Administrador). A mesma janela abre no Criado por e no Alterado por do MgInfoCriacao, em todos os apps; a rota usuario/{id}/autor passou a trazer criacao, inativo, grupos e podeabrir. (2) O /perfil virou o mesmo detalhe do usuário (DetalheUsuario) para o usuário logado. Ali a chave abre Alterar minha senha (DialogMinhaSenha), que pede a senha antiga. O resumo e a lista de portadores ficaram abertos ao próprio usuário. (3) No + dos Portadores, escolher um portador que o usuário já tem mostra o papel de hoje: o título vira Alterar papel, o select avisa "Hoje é … neste portador" e o Tirar aparece. A janela não abre mais com o aviso vermelho. (4) O select de portador e a lista de portadores do usuário vêm em ordem alfabética (collate pt-BR-x-icu: o banco é en_US e punha BB PCA antes de Barter).
- 22/12/2026, teste com prints a pedido do Fábio (na árvore, aguardando validação). Passou: o detalhe e o Meu perfil no PC e no celular; quem não é do RH (a tela sem os grupos Administrador e RH) vê só o ⓘ e a chave, sem lápis, +, copiar nem etiqueta clicável, e o /usuarios/{id} dá Não Autorizado; a senha antiga errada é recusada ("Senha antiga não confere"); o ⓘ no celular abre a janela do usuário e o link dela troca o detalhe inteiro; a janela no Contas (detalhe do portador) leva ao Pessoas pelo PESSOAS_URL; no + dos Portadores, o Bb Centro da emilly foi de Depositante a Operador e voltou pela etiqueta (a linha voltou com as datas de antes). Corrigido: 721 das 875 ligações de usuário com grupo são antigas, sem data; para quem só tem essas e nenhum portador, o card Permissões alteradas dizia "sem grupo nem portador". Agora diz "sem data, de antes do registro" (UsuarioService::resumo devolve tempermissao).
<!-- SECTION:NOTES:END -->
