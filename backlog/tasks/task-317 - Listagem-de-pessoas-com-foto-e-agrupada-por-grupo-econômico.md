---
id: TASK-317
title: Listagem de pessoas com foto e agrupada por grupo econômico
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-12-12 23:38'
updated_date: '2026-12-13 03:30'
labels:
  - pessoas
dependencies: []
priority: low
type: feature
ordinal: 328000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: pedido do Fábio em 12/12/2026, com o print da listagem de pessoas em cards. A listagem passa para o padrão da TASK-177 (lista em card central, como notas e negócios), com o avatar de cada pessoa e as pessoas do mesmo grupo econômico agrupadas. Depois, o grupo econômico ganha um avatar, que aparece na faixa do grupo na listagem.

Mockup aprovado em 12/12/2026: https://claude.ai/artifact/2TsMWM3UGXrJ5vbWS1M4AH
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Listagem no padrão da TASK-177: card central com largura máxima, linha que só abre a pessoa, filtros no painel lateral e o + azul
- [ ] #2 Linha com avatar, fantasia e razão social, CNPJ/CPF, IE e IM, e o endereço (rua, número, bairro e cidade/UF no fim); inativo com o nome riscado
- [ ] #3 Avatar da pessoa na linha: a foto principal (TASK-82); sem foto, o ícone de empresa ou de pessoa
- [ ] #4 Pessoas agrupadas por grupo econômico: ordem alfabética, o grupo na posição do nome dele, faixa com o nome e a quantidade que abre o grupo, e as pessoas do grupo recuadas embaixo
- [ ] #5 Grupo econômico com avatar: incluir, trocar e tirar na tela do grupo
- [ ] #6 Avatar do grupo na faixa do grupo na listagem
- [ ] #7 Botões do grupo econômico (editar, avatar, excluir, inativar e o + de grupo novo) só aparecem para quem tem a permissão que a API exige (Financeiro)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Decidido em 12/12/2026: o avatar da pessoa na listagem continua com uma chamada por pessoa (MgAvatarPessoa, como decidido na TASK-82); a listagem não carrega foto. O grupo econômico tem uma imagem só (não galeria), e quem inclui, troca ou tira é quem edita o grupo: na API, o Financeiro (a tela mostra os botões a todos, como os de editar).

Técnico:
- Listagem: PessoaService::index ordena por coalesce(grupoeconomico, fantasia), codgrupoeconomico nulls first, fantasia, codpessoa (codpessoa deixa a paginação estável) e devolve quantidadegrupo (count over partition by codgrupoeconomico, conta antes do limit: as pessoas do grupo que passaram no filtro em todas as páginas). A tela (pessoas/src/pages/pessoa/Index.vue) monta a faixa do grupo antes de cada sequência de pessoas do mesmo grupo. O CardPessoas continua no detalhe do grupo e na pessoa nova.
- Scroll infinito: voltando para a listagem com a lista guardada na store, o loading começava true e o scroll ficava travado; agora começa liberado.
- Avatar do grupo: api/database/grupoeconomico_avatar.sql (tblgrupoeconomico.codmidia, FK para tblmidia on delete set null), MidiaTipo::GRUPOECONOMICO (público, teto 1024), GrupoEconomicoAvatarService (incluir, tirar, avatar), rotas GET/POST/DELETE v1/grupoeconomico/{id}/avatar. codmidia fora do fillable, para o PUT do grupo não mexer. Excluir o grupo manda o avatar para a lixeira.
- Lixeira: o avatar trocado ou tirado não guarda de qual grupo era e não se restaura (motivo na tela); filtro de tipo com Avatar de grupo econômico.
- Front: @components/midia/MgAvatarGrupoEconomico + @components/stores/avatarGrupoEconomicoStore, com vida própria como o MgAvatarPessoa; na tela do grupo, avatar no cabeçalho e botões Incluir/Trocar e Tirar avatar com o editor MgUpload.

12/12, a pedido: os botões do cabeçalho do grupo (GrupoEconomicoView) e o + da lista de grupos (GrupoEconomico/Index.vue) passaram de temPermissao('Publico') para temPermissao('Financeiro'), o mesmo grupo do Autorizador do GrupoEconomicoController. O + de pessoa nova continua Publico (PessoaController::create exige Publico).

Teste rodada 2 (12/12): usuário sem Financeiro (gustavo) não vê botão nenhum no grupo nem o + de grupo novo, e o DELETE do avatar volta 403; com o fabio aparecem todos. Rolagem infinita 108 -> 432 sem faixa de grupo repetida; abrir pessoa e voltar mantém a lista e a rolagem segue; filtro vazio mostra o MgEmptyState; foto da pessoa 224 aparece na linha. Prints: https://claude.ai/artifact/73YckBhpad5p7R5YUdDjgy

12/12, depois do deploy: no celular não dava para ver onde o grupo começa e termina. Ele recusou o card por grupo (as pessoas sem grupo pareciam um grupo) e o card por pessoa; escolheu o conceito A, Árvore (mockup https://claude.ai/artifact/2TsMWM3UGXrJ5vbWS1M4AH): faixa do grupo em bg-blue-1 com avatar quadrado (rounded), fio azul (bg-blue-4, 2px, absolute no q-item) que desce do avatar do grupo e liga cada pessoa recuada (q-pl-xl em todo tamanho) com um traço, terminando no meio da última. Separador feito à mão, recuado entre as pessoas do grupo para não cortar o fio.

12/12, a linha da pessoa repensada (as colunas desalinhadas e a IE encavalada ficavam feias; mesmo mockup): sem colunas. À esquerda, a fantasia, a razão social só quando não repete a fantasia, e uma linha de ícones com cidade/endereço, telefone e e-mail (só o que tiver). No computador e no tablet os documentos vão num q-item-section side, no meio da linha como o avatar e a seta (a pedido; antes estava no topo): CNPJ/CPF em cima, IE e IM embaixo, só os que tiver. No celular, a pedido, cada documento e cada item de contato numa linha própria embaixo do nome. A IM é a tblpessoa.inscricaomunicipal, que a API já devolvia. Saiu o cálculo de largura das colunas do recuo do grupo (largura/RECUO).
- Bug achado no teste: no celular, e-mail comprido (sem espaço) alargava a linha para fora do card e deixava um vão em branco embaixo dos documentos. Corrigido com full-width na linha de contato (como na TASK-177), col-12 col-sm-auto nos itens e um <wbr> antes do @, para o e-mail quebrar ali em vez de sair cortado.

Teste rodada 3 (12/12): 1366 (lista inicial, filtros fdf, unimed, migliorini), 800, 390 e 360: nada vaza da linha nem da página, o traço do fio continua no meio do avatar, sem erro no console; a FDF Servicos mostra o IM 14644 sem IE.

12/12, a pedido (vendo os prints https://claude.ai/artifact/4pKcEGfj9wyr49j9SZyBB7): os documentos ficam no meio da linha, não no topo; telefone e e-mail saíram da listagem (com eles, o <wbr> do e-mail); a cidade/UF foi para o fim do endereço: rua, número, complemento · bairro · cidade / UF. Depois, também a pedido: o endereço ficou sem o ícone, e a IE passou pelo formataIe de @components/formatters com a UF do endereço da nota, como o CardDetalhesPessoa já fazia (o que o formatador não reconhece sai como está gravado). A IE ficou sem o prefixo "IE", a pedido; a IM continua com o "IM". Cores, a pedido (eram quatro cinzas: grey-10, grey-8, o caption e o grey-5): a linha ficou com o azul da fantasia, o preto do CNPJ/CPF (como o nome do grupo) e um cinza só, o do caption (grey-7), para razão, IE, IM, endereço e a legenda do grupo. Letra, a pedido ("parece letra diferente"): a razão era q-item-label caption (line-height 1.2em do Quasar) e CNPJ, IE e endereço eram div com text-caption (line-height 20px), e o nome tinha text-body2; agora tudo é q-item-label, o nome sem classe de tamanho e o resto caption, na faixa do grupo também. No celular o CNPJ/CPF é caption como as outras linhas embaixo do nome; no computador ele abre a coluna da direita como label, em preto.
<!-- SECTION:NOTES:END -->
