---
id: TASK-294
title: Padronizar o visual das telas de detalhe
status: In Progress
assignee:
  - '@fabio'
created_date: '2026-11-21 21:44'
updated_date: '2026-11-26 23:29'
labels:
  - components
dependencies: []
priority: low
type: chore
ordinal: 305000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Origem: o Fábio notou (21/11/2026) que as telas de NF-e, NFS-e e MDF-e não seguem o padrão visual. O levantamento das 37 telas de detalhe dos seis apps achou três jeitos: card com faixa azul (todo o notas), card branco com título em text-overline (contas, pessoas, estoque, requisição do negocios) e card com avatar colorido + título (agro e dispositivo do negocios).

O padrão foi decidido em cinco rodadas de prévia na NFS-e e na NF-e (ver notas). Modelo: notas/src/pages/NotaFiscalServicoViewPage.vue e notas/src/pages/NotaFiscalViewPage.vue.

Padrão:
- q-page > div q-pa-md com max-width 1086px e margin auto.
- Seta de voltar na barra azul do layout, à esquerda do logo: a rota leva meta.voltar com o destino fixo da tela; a página não tem seta.
- Cabeçalho fora de card: q-avatar colorido com o ícone da situação + título text-h5 + caption text-grey-7 com o selo da situação e o resumo (pessoa · valor). À direita, as ações do registro inteiro (flat round size="sm" color="grey-7", com tooltip) e o MgInfoCriacao; no celular as ações descem para a linha de baixo.
- Card: q-card flat bordered, dentro de row q-col-gutter-md. Título = <q-item-label header>Nome</q-item-label> (discreto, sem faixa nem separador). Com botões: <q-item-label header class="row items-center no-wrap">Nome <q-space /> botões</q-item-label> (o add em primary e por último, os outros grey-7). Contador de registros em q-badge rounded grey-6 ao lado do nome. Título em letra normal, nunca em maiúsculas.
- Campos: q-list com um q-item por campo (em duas colunas: q-list class="row" e q-item col-12 col-sm-6, quando o card é largo): q-icon grey-6 no avatar, o valor em cima (q-item-label) e o nome do campo embaixo (q-item-label caption). Campo vazio não aparece (v-if); valor zerado não aparece, menos o total.
- Pessoa: um q-item só, com o nome em text-h6 e link para o cadastro no Pessoas, e o resto em caption (razão social, documento · IE, e-mail · telefone, endereço · bairro, cidade · CEP).
- Destaques: no máximo dois por tela, a pessoa principal (text-h6) e o valor final (text-h6 text-primary).
- Registros filhos (pagamentos, duplicatas, referenciadas, cartas): linhas de q-list separator dentro do card, com editar/excluir na ponta, nunca card dentro de card nem q-separator à mão antes de cada linha.
- Links sem sublinhado (style="text-decoration: none"; o Quasar não tem classe).
- Cada campo escrito direto no template, com o v-if dele; v-for só para registros. Nada de lista de campos montada no script.
- Botão redondo de ícone sempre com dense (ação, +, voltar); campo de formulário e item sem dense.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 notas · NFS-e (NotaFiscalServicoViewPage.vue) — modelo
- [x] #2 notas · NF-e e NFC-e (NotaFiscalViewPage.vue)
- [x] #3 notas · MDF-e (MdfeViewPage.vue)
- [x] #4 notas · NF-e de terceiro (NfeTerceiroViewPage.vue)
- [x] #5 notas · Item da NF-e de terceiro (NfeTerceiroItemViewPage.vue)
- [x] #6 notas · Natureza de operação (NaturezaOperacaoViewPage.vue)
- [x] #7 notas · Tributação da natureza de operação (TributacaoNaturezaOperacaoViewPage.vue)
- [x] #8 contas · Título (titulo/Detalhe.vue)
- [x] #9 contas · Agrupamento de títulos (tituloAgrupamento/Detalhe.vue)
- [x] #10 contas · Pagamento (pagamento/Detalhe.vue)
- [x] #11 contas · Cheque (cheque/Detalhe.vue)
- [x] #12 contas · Repasse de cheque (chequeRepasse/Detalhe.vue)
- [x] #13 contas · Portador (portador/Detalhe.vue)
- [x] #14 contas · Item do caixa (caixaItem/Detalhe.vue)
- [x] #15 contas · Maquineta (maquineta/Detalhe.vue)
- [x] #16 contas · Ocorrência (ocorrencia/Detalhe.vue)
- [x] #17 contas · Unidade de referência (unidadeReferencia/Detalhe.vue)
- [x] #18 pessoas · Pessoa (pessoa/PessoaView.vue)
- [x] #19 pessoas · Empresa (empresa/EmpresaView.vue)
- [x] #20 pessoas · Filial (empresa/FilialView.vue)
- [x] #21 pessoas · Grupo econômico (GrupoEconomico/GrupoEconomicoView.vue)
- [x] #22 pessoas · Usuário (usuarios/usuariosview.vue)
- [x] #23 pessoas · Grupo de usuários (grupo-usuario/grupoUsuarioView.vue)
- [x] #24 pessoas · Cargo (Cargos/cargoView.vue)
- [x] #25 pessoas · Colaborador no período do RH (rh/ColaboradorDetalhe.vue)
- [x] #26 estoque · Produto (produto/Detalhe.vue)
- [x] #27 estoque · Marca (marca/Detalhe.vue)
- [x] #28 estoque · Local de estoque (estoque-local/Detalhe.vue)
- [x] #29 negocios · Requisição (RequisicaoDetalhePage.vue)
- [x] #30 negocios · Pagamento (PagamentoDetalhePage.vue)
- [x] #31 negocios · Dispositivo (DispositivoDetalhePage.vue)
- [x] #32 agro · Fazenda (FazendaDetailPage.vue)
- [x] #33 agro · Cultura (CulturaDetailPage.vue)
- [x] #34 agro · Safra (SafraDetailPage.vue)
- [x] #35 agro · Plantio (PlantioDetailPage.vue)
- [x] #36 agro · Contrato (ContratoDetailPage.vue)
- [x] #37 agro · Carga (CargaDetailPage.vue)
- [x] #38 Padrão descrito no CLAUDE.md, para tela nova já nascer nele
- [x] #39 Cards de resumo do topo devolvidos (título, agrupamento, cheque, repasse, marca) e resumo no topo da NF-e e da NFS-e aprovado
- [x] #40 Detalhe da NFS-e volta a abrir o DANFSe sozinho quando o Enviar é autorizado (o compact dos botões tinha desligado)
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
21/11/2026 — Prévia da NFS-e (NotaFiscalServicoViewPage.vue) convertida na árvore, sem commit: cabeçalho fora de card (voltar, título text-h5, MgInfoCriacao + editar + MgNotaFiscalServicoAcoes compact à direita, descendo no celular), cards flat bordered com título overline em maiúsculas, campos em row q-col-gutter-md. Duas versões de rótulo mostradas ao Fábio: A text-overline (como título/filial; no celular o rótulo comprido quebra em duas linhas altas) e B text-caption. Aguardando a escolha; a árvore está na A.

21/11/2026 (2ª rodada) — O Fábio achou a versão com título overline espaçada, confusa e poluída. Duas propostas novas, as duas com uma folha só (um q-card com seções separadas por q-separator, título text-subtitle1 text-weight-medium, rótulo text-caption text-grey-7, campos montados de listas computed no script): C com cards de resumo no topo (status, emissão, ISS, valor líquido) e D com o resumo na linha do título (status, tomador, valor líquido). A árvore está na D. Ele mostrou também a maquineta (contas) e o dispositivo (negocios) como telas fora do padrão: já estão nos ACs #15 e #31.

21/11/2026 (3ª rodada) — Folha única (C/D) recusada: 'fica muito poluído'. Duas novas com um card por assunto: E (card com título text-subtitle1 text-weight-medium, rótulo text-caption em grade, resumo embaixo do título) e F (estilo do DispositivoDetalhePage/agro: cabeçalho em card com avatar da situação, card com q-item de avatar colorido + título + legenda, q-list com ícone cinza em cada campo). A árvore está na F. Variantes guardadas no scratchpad da sessão.

21/11/2026 (4ª rodada) — O Fábio escolheu a F e pediu dois ajustes: título do card só com o nome (sem avatar e sem legenda, para sobrar espaço para botões à direita) e cabeçalho sem card. Feito na árvore (versão H): cabeçalho em div row (voltar, avatar da situação, título text-h6, badge + resumo em caption, ações à direita); card = q-item com q-item-label text-subtitle1 text-weight-medium + q-separator + q-list com ícone cinza por campo.

21/11/2026 (5ª rodada) — NF-e (NotaFiscalViewPage.vue) convertida na árvore para ver os cards com botões: botões no q-item-section side do título (add primary por último, os outros grey-7, flat round size sm); filhos (pagamentos, duplicatas, referenciadas, cartas) viraram linhas de q-list em vez de cards dentro do card; ações da nota no cabeçalho, ações da SEFAZ (MgNotaFiscalAcoes, sem compact porque compact muda o comportamento: não abre a DANFE e não checa envio em andamento) no título do card NF-e; max-width 1086px. O Fábio perguntou por que o nome do campo fica em cima: trocado nas duas telas para valor em cima e nome embaixo (q-item-label caption depois do valor), como a lista do Quasar. Totais vazios como 0,00; linha de CPF some quando o consumidor não tem.

21/11/2026 — Ajustes do Fábio na NF-e: links sem sublinhado (style text-decoration none, o Quasar não tem classe); itens 4 por linha no computador (NotaFiscalItemCard col-md-3 sem col-lg-2; itensPorPagina 1/3/4); Destinatário/Remetente num item só: nome (link) como linha principal e o resto em caption (razão social, CNPJ · IE, e-mail · telefone, endereço · bairro, cidade · CEP); Totais só com o que tem valor (Produtos e Total sempre).

21/11/2026 — O Fábio recusou os campos montados em computed no script e percorridos com v-for ('código lixo'): NF-e e NFS-e reescritas com cada campo escrito direto no template (q-item por campo, v-if ali mesmo); v-for só para registros (itens, pagamentos, duplicatas, referenciadas, SEFAZ, cartas, negócios, NFe de terceiro). Regra para as outras telas da task. Prévia do fundo cinza no título do card (grey-1/2/3) publicada; aguardando a escolha. A árvore está sem fundo.

21/11/2026 — O Fábio ajustou a NFS-e à mão (título do card com faixa bg-grey-3 text-grey-7, destaques text-h6 text-primary no nome do tomador e no valor líquido, valores zerados escondidos, descrição do serviço primeiro). Por sugestão minha, aprovada: título do card text-subtitle1 text-weight-medium e título da página text-h5. A seta de voltar foi para a barra azul, à esquerda do logo, como no MGLayout do pessoas: MainLayout do notas mostra o botão quando a rota tem meta.voltar (destino fixo da tela); por enquanto só na rota nota-servico-view.

21/11/2026 — Tomador da NFS-e condensado como o Remetente da NF-e (nome text-h6 text-primary e o resto em caption: razão social, CPF/CNPJ · IE, e-mail de NF-e · telefone, endereço · bairro, cidade · CEP). O NotaFiscalServicoResource::formatPessoa passou a devolver ie, endereco, numero, bairro, cep e telefone1.

21/11/2026 — Layout da NFS-e levado para a NF-e: seta de voltar na barra azul (meta.voltar '/nota' na rota nota-fiscal-view), título da página text-h5, faixa text-grey-7 bg-grey-3 nos 12 títulos de card, destaques text-h6 no nome do remetente/destinatário (link) e text-h6 text-primary no total.

21/11/2026 — Título do card trocado para <q-item-label header> (discreto, o Fábio preferiu à faixa cinza); com botões: header class="row items-center no-wrap" + q-space. Aplicado na NF-e e na NFS-e (árvore) e nas telas ligadas: formulário da NF-e, formulário da NFS-e (MgNotaFiscalServicoForm), item da NF-e, devolução (título dentro da coluna), botões do NotaFiscalItemCard sem dense e cinza; seta de voltar na barra para criar/editar/item/devolução (meta.voltar aceita função da rota). Pessoa (AC #18) começada: cabeçalho no padrão (inicial, text-h5, razão social em caption, largura 1086), títulos dos 13 cards em header, títulos em maiúsculas viraram nome normal, q-btn sem dense. Falta decidir os campos (rótulo overline em grade) dos cards Detalhes, Cliente e Colaborador.

21/11/2026 — Pessoa: campos de Detalhes, Cliente e Colaborador em q-list class=row com ícone (valor em cima, nome em caption); q-separator inset antes de cada linha trocado por q-list separator nos cards de lista; todo q-btn round com dense (regra nova do Fábio); Telefones com o filtro Ativos/Todos virando botão de ícone (visibility_off cinza / visibility azul) para teste; títulos das janelas em header (anotado na TASK-199). Pendente: Histórico de Cobrança (linha no topo), subtítulos CARGOS/FÉRIAS/FOLHAS PAGAS.

21/11/2026 — Varredura no sistema inteiro (um agente por app + um em components/), pelo doc-9: as 35 telas de detalhe que faltavam convertidas (cabeçalho fora de card, header discreto nos cards, valor em cima e nome embaixo, registros filhos em q-list separator, seta na barra com meta.voltar no MainLayout de agro/contas/estoque/negocios — o negocios já tinha o mecanismo como meta.backTo, renomeado), janelas de todos os apps e de components/ no título text-h6 discreto com separadores, q-btn round sempre dense, filtro Ativos/Todos de dois estados trocado pelo botão de olho. Revisão: nenhuma lista de campos criada no script (as que existem são antigas: linhasCusto do item da NF-e de terceiro, campos do PagamentoDialog do PDV, CaixaItemFechamentosDialog); faixa azul que sobrou nas 3 janelas da NF-e corrigida; janelas com min-width de 700/800px passaram a max-width 95vw. API: NaturezaOperacaoDetailResource e TributacaoNaturezaOperacaoDetailResource passaram a mandar codusuariocriacao/codusuarioalteracao (o MgInfoCriacao recebe o registro como veio). Testes: eslint e prettier nos 280 arquivos; build pwa dos 6 apps numa worktree (todos passaram); 35 telas abertas logado nos 4 apps com dev no ar sem erro de JS nem aviso do Vue; chamadas reais da API em transação desfeita (e-mail inválido recusado no POST e no PUT, tomador da NFS-e com endereço/telefone, natureza com codusuarioalteracao). Ficaram de fora de propósito: barra de pesquisa F1 e assistente de pagamento do PDV, editores em tela cheia sobre o mapa no agro, persistent da janela de sincronização do PDV, seta dentro da página no detalhe do colaborador do RH (o MGLayout fica no rh/Index), CardFolhaPagamento (trabalho de outra sessão).

22/11/2026 — O Fábio reclamou que a varredura fundiu os cards de resumo do topo (título, agrupamento, cheque) num card de campos e virou os painéis de números da marca em lista: ele quer mais destaque desse tipo, não menos. Devolvidos do jeito do HEAD (título, agrupamento, cheque, marca) e o repasse ganhou a linha Portador/Data/Situação/Total em cards; o que está no resumo saiu dos cards de baixo. Prévia do resumo no topo da NFS-e (situação, emissão/competência, ISS, valor líquido) e da NF-e (situação, emissão/saída, itens/natureza, total). Prévia de todas as telas em https://claude.ai/artifact/349UsxG9gZYfEvUeyMFcR6. Regra nova do Fábio: uma tela por vez, com prévia, sem seguir sozinho. Pendente: doc-9/CLAUDE.md com a seção Resumo (depois da aprovação).

22/11/2026 — Resumo aprovado ('pode continuar'): doc-9 ganhou a seção Resumo (e Destaques revisado), CLAUDE.md com a linha do resumo. Resumo novo, uma tela por vez com prévia em https://claude.ai/artifact/PhiEXR1NS7gVejBt9EhReZ: MDF-e (situação, emissão, notas/peso, valor da carga — soma das notas em computed), NF-e de terceiro (situação + manifestação, emissão, itens/conferidos, valor total), Pessoa (em aberto, vencimento, limite de crédito, desconto — só com permissão do financeiro; saíram do CardCliente). Bug meu corrigido no caminho: a remoção por regex <q-item\b casava com <q-item-label header e apagou o título e os botões do card Dados do Cliente e Crédito; reconstruído da cópia anterior; os outros cards em que usei a remoção foram conferidos e estão inteiros. Também faltava importar formataData na MDF-e (o lint não pega no template).

22/11/2026 — Resumo também no item da NF-e de terceiro (conferência, quantidade, preço, total — saíram do card Dados da Nota), cargo (situação, salário/adicional, colaboradores atuais e anteriores), item do caixa (situação, quantidade, total, caixas com saldo; na maquineta de parceiro: situação e saldo a pagar, que saiu do cabeçalho) e unidade de referência (situação, valor atual, competência, competências cadastradas — no lugar do card Valor atual). Grupo econômico ficou de fora: os números vêm de cada tabela, com filtro próprio de pessoa e período; resumo no topo pediria outra consulta. Requisição e produto sem prévia possível (PDV não cadastrado no navegador de teste; estoque sem servidor de dev).

22/11/2026 — Rodada de testes: (1) análise estática de 274 templates (vue/compiler-sfc: identificador usado no template que não existe no script setup) — só achou o salvar(index) do ListagemProdutos do PDV, que já existia e foi corrigido (@submit="salvar"); (2) build pwa dos 6 apps numa worktree: todos passam; (3) 57 telas (detalhes e listagens) abertas logado em notas/contas/pessoas/negocios sem erro de JS nem aviso do Vue; (4) 15 janelas de novo/editar abertas e fechadas sem salvar, todas com o título no padrão e sem erro; (5) seta de voltar da barra clicada em 15 telas, todas caem no destino certo; (6) API em transação desfeita: e-mail inválido recusado no POST e no PUT com mensagem em português, tomador da NFS-e completo, natureza com codusuarioalteracao; (7) eslint + prettier em todos os arquivos alterados e php -l nos 3 PHP. Sem teste possível de tela: agro e estoque (sem servidor de dev) e requisição (precisa de PDV cadastrado) — cobertos só por análise estática e build.
<!-- SECTION:NOTES:END -->
