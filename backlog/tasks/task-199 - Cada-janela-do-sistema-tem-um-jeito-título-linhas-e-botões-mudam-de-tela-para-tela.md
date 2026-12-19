---
id: TASK-199
title: >-
  Cada janela do sistema tem um jeito: título, linhas e botões mudam de tela
  para tela
status: Done
assignee:
  - '@fabio'
created_date: '2026-10-06 19:43'
updated_date: '2026-12-19 21:52'
labels:
  - components
dependencies: []
priority: low
type: chore
ordinal: 212000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Quem usa o sistema abre um diálogo e cada um tem uma cara: título grande ('Editar portador', text-h6), título pequeno espaçado ('EDITAR TÍTULO', text-overline), com ou sem linha separando título e botões, explicação embaixo do título ou dentro do formulário. O padrão é o diálogo de editar título (contas/src/pages/titulo/Detalhe.vue), aplicado nas telas do portador, do período, do caixa e do item do caixa em 06/10/2026 (TASK-39).

Modelo:
- q-card flat, largura 400/600/700px com max-width 90-95vw.
- Título: <q-card-section class="text-grey-9 text-overline">EM MAIÚSCULAS</q-card-section>; com dado no meio (nome do portador, do item) usa text-uppercase em vez de escrever em maiúsculas.
- <q-separator inset /> logo abaixo do título e logo acima do q-card-actions.
- A explicação que ficava sob o título vira o primeiro texto do corpo, depois da linha: <q-card-section class="text-caption text-grey-7 q-pb-none">.
- Botões flat, Cancelar com tabindex=-1, sem persistent (regras que já valem).

Levantamento de 06/10/2026 (arquivos com <q-dialog>, contagem aproximada pelos que já têm text-overline e q-separator inset): pessoas 41 (~35 no padrão), notas 20 (~0), negocios 19 (~1), contas 25 (~21; faltam CorrecaoPagamentoDialog, fechamento/Index, fechamento/Venda, pix/Index), estoque 9 (~9), agro 23 (~0), @components 14 (~3). Conferir arquivo por arquivo: o grep só aproxima.

Dúvida para o Fábio antes de começar: o modelo de títulos usa q-card bordered flat; a memória do projeto diz diálogo sem bordered. Decidir um dos dois e aplicar em todos.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Diálogos do pessoas no modelo (título overline, linha abaixo do título e acima dos botões, explicação no corpo)
- [x] #2 Diálogos do notas no modelo (título overline, linha abaixo do título e acima dos botões, explicação no corpo)
- [x] #3 Diálogos do negocios no modelo (título overline, linha abaixo do título e acima dos botões, explicação no corpo)
- [x] #4 Diálogos do contas no modelo (título overline, linha abaixo do título e acima dos botões, explicação no corpo)
- [x] #5 Diálogos do estoque no modelo (título overline, linha abaixo do título e acima dos botões, explicação no corpo)
- [x] #6 Diálogos do agro no modelo (título overline, linha abaixo do título e acima dos botões, explicação no corpo)
- [x] #7 Diálogos do @components (componentes compartilhados) no modelo (título overline, linha abaixo do título e acima dos botões, explicação no corpo)
- [x] #8 Usuários do caixa (cadeado do portador): lista longa rola só no corpo da janela; título, legenda e botões ficam fixos e os cantos arredondados não se perdem
- [x] #9 Usuários do caixa: usuário inativo aparece com o selo laranja Inativo, não só riscado
- [x] #10 Janela do dia da escala (pessoas): só o meio rola; título e botões ficam fixos e o canto arredondado não se perde
- [x] #11 Regra da rolagem da janela escrita no doc-9 (Padrão visual das telas)
- [x] #12 Demais janelas revisadas: a que passa da altura da tela rola só o meio, no padrão do doc-9
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
Revisão do backlog com o Fábio (10/10/2026, 2ª varredura): contagem nova (arquivos com <q-dialog> no modelo: overline + q-separator inset): estoque 9/9, contas 28/33, pessoas 35/41, @components 10/21, negocios 1/19, notas 0/20, agro 0/23. No estoque a exceção é o detalhe do produto em conferencia/Listagem.vue (text-h6); os do estoque usam bordered flat, o que depende da dúvida aberta (bordered ou não). Em contas faltam os 4 da descrição e ocorrencia/Index.vue.

12/10/2026 — contas/src/components/portador/PortadorUsuariosDialog.vue: rolagem só no corpo com o mesmo padrão do CaixaItemFechamentosDialog (q-card flat class="column no-wrap" max-height 90vh; seções e ações col-auto; q-list col scroll), o que evita a barra de rolagem da janela inteira cortando o arredondado da direita. Usuário inativo com q-badge orange-7 Inativo (padrão das listas do contas) em vez de text-strike. Os dois q-select crus viraram MgSelect (manutenção da tela).

12/10/2026 (ajuste) — a q-list estava solta direto no q-card, sem o padding lateral do q-card-section (já era assim antes da TASK-199): agora fica dentro de <q-card-section class="col scroll q-pt-none">, e é ele que rola. Linhas da lista alinhadas com os campos de cima.

21/11/2026 — O Fábio mudou o modelo do título das janelas: sai o text-overline em maiúsculas e entra o mesmo título discreto dos cards (TASK-294), <q-item-label header>Novo E-mail</q-item-label>, em letra normal; com botões, class="row items-center no-wrap" + q-space. As linhas q-separator inset abaixo do título e acima dos botões continuam. Aplicado nas 21 janelas dos cards da tela da pessoa (pessoas/src/components/pessoa/Card*.vue).

21/11/2026 — Modelo de janela mudou (doc-9, TASK-294): título <q-item-label header class="text-h6"> em letra normal (sai o text-overline maiúsculo), q-separator inset abaixo do título e acima dos botões, q-card flat, botões flat, Cancelar grey-8 tabindex -1, sem persistent. Aplicado nas janelas de todos os apps e de components/ na varredura da TASK-294. Exceções mantidas: janela de sincronização do PDV continua persistent (fechar no meio aborta a sincronização), pesquisa F1 (MgDialogPesquisaProduto/DialogPesquisaProduto) e assistente de pagamento do PDV sem título, editores do agro em tela cheia sobre o mapa.

19/12/2026 — Janela do dia da escala (pessoas/src/components/escala/DialogDia.vue): quem rolava era o q-card inteiro (o Quasar põe overflow: auto e max-height calc(100vh - 48px) no filho direto do q-dialog), e a barra comia o canto arredondado da direita. Agora o q-card é column no-wrap; no modo ver, régua, contas e lista ficam numa div col scroll; nos formulários (alterar o dia, trocar folga, incluir batida, desconsiderar, atestado) o q-form é col column no-wrap e o q-card-section é col scroll. Título, legenda e botões ficam fixos. Receita medida no Chrome headless com o Quasar 2.19.3 do projeto (viewport 1280x720): card 672/672 sem rolar, corpo rola, botões visíveis; com q-form aninhado também (o .column > .col do Quasar já dá min-height: 0). Regra escrita no doc-9, seção Janela (q-dialog), e o exemplo do doc já vem com column no-wrap / col column no-wrap / col scroll.

19/12/2026 — Revisão das outras 277 janelas (q-dialog) dos seis apps e do components/: 92 que podem passar da altura da tela (lista de registros, formulário de 6+ linhas, foto/QR, ou já rolando o card inteiro) passaram para a receita do doc-9, em 88 arquivos. Pessoas 28 (cards da pessoa, escala, ponto, RH, empresa, feriado, lixeira de mídia); contas 14 e estoque 3; notas 13 e agro 8; negocios 15 e components 11 (MgPagamentoForm vale para Receber/Pagar títulos e o Editar do pagamento do contas). Algumas só passam da tela no celular, quando os campos de duas colunas empilham. Seção com row/q-col-gutter ou q-gutter no próprio elemento: embrulhada numa div col scroll, porque a margem negativa do gutter subiria a área de rolagem por cima do título. Legenda (text-caption) logo abaixo do título ficou fixa, fora da rolagem. LacunasDialog e Consultar PIX do contas tinham flex/max-height à mão no card: passaram para a receita. Ficaram como estavam: as janelas curtas (cerca de 180); tela cheia/maximized, visualizadores de PDF/XML com iframe de 90vh, pesquisa F1, assistente de pagamento, sincronização do PDV, editores do agro; as que já seguiam a receita (algumas ainda com max-height 90vh no card, que não atrapalha: PortadorUsuariosDialog, CaixaItemFechamentosDialog, DialogCiente, MgTermoRosto); as que limitam uma seção com altura fixa e só passam da tela em tela muito baixa (conferência do estoque 65vh, item da nota 55vh com q-scroll-area, Gerar Transferências 50vh, CardDependentes 60vh, DialogCopiarHorario 50vh, DialogRecargaAvulsa 45vh, InputBarras 400px, MgHistorico 60vh, MaquinetaCaixaDialog 400px); e os assistentes com q-stepper (vale novo, WizardPessoa) e o AcertoModal (grade com q-scroll-area fixa). Prettier e eslint limpos nos arquivos mexidos.
<!-- SECTION:NOTES:END -->
