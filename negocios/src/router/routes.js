import { defineAsyncComponent } from 'vue'
import { sincronizacaoStore } from 'stores/sincronizacao'
import { requisicaoStore } from 'stores/requisicao'
import { requisicaoGeradorStore } from 'stores/requisicaoGerador'

const drawer = {
  offlineEsquerdo: defineAsyncComponent(() => import('components/drawers/OfflineLeftDrawer.vue')),
  offlineDireito: defineAsyncComponent(() => import('components/drawers/OfflineRightDrawer.vue')),
  dispositivo: defineAsyncComponent(() => import('components/drawers/DispositivoLeftDrawer.vue')),
  listagem: defineAsyncComponent(() => import('components/drawers/ListagemLeftDrawer.vue')),
  valeModelo: defineAsyncComponent(() => import('components/drawers/ValeModeloLeftDrawer.vue')),
  valeEmitidos: defineAsyncComponent(() => import('components/drawers/ValeEmitidosLeftDrawer.vue')),
  confissao: defineAsyncComponent(() => import('components/drawers/ConfissaoLeftDrawer.vue')),
  pagamento: defineAsyncComponent(() => import('components/drawers/PagamentoLeftDrawer.vue')),
  woo: defineAsyncComponent(() => import('components/drawers/WooLeftDrawer.vue')),
  requisicao: defineAsyncComponent(() => import('components/drawers/RequisicaoLeftDrawer.vue')),
  fila: defineAsyncComponent(() => import('components/drawers/FilaLeftDrawer.vue')),
  filaResumo: defineAsyncComponent(() => import('components/drawers/FilaRightDrawer.vue')),
  atendimento: defineAsyncComponent(() => import('components/drawers/AtendimentoLeftDrawer.vue')),
}

// O rascunho do gerador de requisição é de uma loja só: com quantidade nele, outra loja no
// endereço é recusada (com o aviso) e volta para a dele
const geradorLoja = async (to) => {
  const sGerador = requisicaoGeradorStore()
  await sGerador.carregarLojas()
  if (sGerador.usarLoja(Number(to.params.codestoquelocal))) return true
  return `/requisicao/gerador/${sGerador.codestoquelocal}/marcas`
}
const marcasDoGerador = (route) => `/requisicao/gerador/${route.params.codestoquelocal}/marcas`

const pdv = {
  title: 'PDV',
  leftDrawer: drawer.offlineEsquerdo,
  rightDrawer: drawer.offlineDireito,
}

const routes = [
  {
    path: '/',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      // OFFLINE
      { path: '', component: () => import('pages/IndexPage.vue'), meta: pdv },
      {
        path: '/offline/:uuid',
        name: 'offline',
        component: () => import('pages/IndexPage.vue'),
        meta: pdv,
      },
      {
        path: '/negocio/:codnegocio',
        name: 'negocio',
        component: () => import('pages/IndexPage.vue'),
        meta: pdv,
      },

      // FILA DE CÓPIAS, a do setor do PDV (TASK-323): a fila e o detalhe são a mesma tela, com os
      // grupos à esquerda e os números à direita. A /fila abre o meu mais antigo ou a próxima.
      {
        path: '/fila',
        component: () => import('pages/AtendimentoPage.vue'),
        meta: {
          title: 'Fila de Senhas',
          voltar: '/',
          leftDrawer: drawer.fila,
          rightDrawer: drawer.filaResumo,
        },
      },
      {
        path: '/atendimento/:codigo(\\d+)',
        component: () => import('pages/AtendimentoPage.vue'),
        meta: {
          title: 'Atendimento',
          voltar: '/atendimento',
          leftDrawer: drawer.fila,
          rightDrawer: drawer.filaResumo,
        },
      },
      // o endereço de antes da TASK-343: o código da senha é o do atendimento
      {
        path: '/atendimento/senha/:codigo(\\d+)',
        redirect: (to) => `/atendimento/${to.params.codigo}`,
      },
      // a listagem de atendimentos: cada linha abre a tela do atendimento
      {
        path: '/atendimento',
        component: () => import('pages/AtendimentoListagemPage.vue'),
        meta: { title: 'Atendimentos', voltar: '/fila', leftDrawer: drawer.atendimento },
      },

      // DEVOLUCAO
      {
        path: '/offline/:uuid/devolucao',
        component: () => import('pages/DevolucaoPage.vue'),
        meta: { title: 'Devolução', voltar: (route) => '/offline/' + route.params.uuid },
      },

      // COMANDAS VENDEDOR
      {
        path: '/comanda-vendedor',
        component: () => import('pages/ComandaPage.vue'),
        meta: { title: 'Comanda de Vendedor', voltar: '/' },
      },

      // PAGARME
      {
        path: '/pagar-me',
        component: () => import('pages/PagarMePage.vue'),
        meta: { title: 'PagarMe', voltar: '/' },
      },

      // PRANCHETA
      {
        path: '/prancheta',
        component: () => import('pages/PranchetaPage.vue'),
        meta: { title: 'Prancheta', voltar: '/' },
      },

      // DISPOSITIVOS E PERFIS DO CHROME (TASK-401)
      {
        path: '/dispositivo',
        component: () => import('pages/DispositivoPage.vue'),
        meta: { title: 'Dispositivos', leftDrawer: drawer.dispositivo },
      },
      // Meu Dispositivo: atalho para a pagina do dispositivo deste perfil (ou o Cadastrar)
      {
        path: '/dispositivo/meu',
        component: () => import('pages/DispositivoDetalhePage.vue'),
        meta: { title: 'Dispositivo', voltar: '/' },
      },
      {
        path: '/dispositivo/:coddispositivo(\\d+)',
        component: () => import('pages/DispositivoDetalhePage.vue'),
        meta: {
          title: 'Dispositivo',
          // o proprio dispositivo (Meu Dispositivo) volta para o PDV; os outros, para a lista
          voltar: (route) =>
            Number(route.params.coddispositivo) === sincronizacaoStore().pdv.coddispositivo
              ? '/'
              : '/dispositivo',
        },
      },

      // REQUISICOES ENTRE LOJAS (TASK-55)
      {
        path: '/requisicao',
        component: () => import('pages/RequisicaoListagemPage.vue'),
        meta: {
          title: 'Listagem de Requisições',
          leftDrawer: drawer.requisicao,
          voltar: () => requisicaoStore().enderecoPainel,
        },
      },
      {
        path: '/requisicao/painel/:codestoquelocal(\\d+)?',
        component: () => import('pages/RequisicaoPainelPage.vue'),
        meta: { title: 'Requisições', voltar: '/' },
      },
      {
        path: '/requisicao/nova',
        component: () => import('pages/RequisicaoFormPage.vue'),
        meta: { title: 'Nova Requisição', voltar: () => requisicaoStore().enderecoPainel },
      },
      {
        path: '/requisicao/:codrequisicao(\\d+)',
        component: () => import('pages/RequisicaoDetalhePage.vue'),
        meta: { title: 'Requisição', voltar: () => requisicaoStore().enderecoPainel },
      },
      {
        path: '/requisicao/:codrequisicao(\\d+)/editar',
        component: () => import('pages/RequisicaoFormPage.vue'),
        meta: {
          title: 'Editar Requisição',
          voltar: (route) => '/requisicao/' + route.params.codrequisicao,
        },
      },

      // GERADOR DE REQUISICAO (TASK-258)
      {
        path: '/requisicao/gerador',
        component: () => import('pages/RequisicaoGeradorPage.vue'),
        meta: { title: 'Gerador de Requisição', voltar: () => requisicaoStore().enderecoPainel },
      },
      {
        path: '/requisicao/gerador/:codestoquelocal(\\d+)/marcas',
        component: () => import('pages/RequisicaoGeradorMarcasPage.vue'),
        beforeEnter: geradorLoja,
        meta: { title: 'Gerador de Requisição', voltar: '/requisicao/gerador' },
      },
      {
        path: '/requisicao/gerador/:codestoquelocal(\\d+)/marca/:codmarca(\\d+)?',
        component: () => import('pages/RequisicaoGeradorProdutosPage.vue'),
        beforeEnter: geradorLoja,
        meta: { title: 'Gerador de Requisição', voltar: marcasDoGerador },
      },
      {
        path: '/requisicao/gerador/:codestoquelocal(\\d+)/produto/:codproduto(\\d+)',
        component: () => import('pages/RequisicaoGeradorProdutoPage.vue'),
        beforeEnter: geradorLoja,
        meta: {
          title: 'Gerador de Requisição',
          voltar: (route) => requisicaoGeradorStore().enderecoLista || marcasDoGerador(route),
        },
      },
      {
        path: '/requisicao/gerador/:codestoquelocal(\\d+)/revisao',
        component: () => import('pages/RequisicaoGeradorRevisaoPage.vue'),
        beforeEnter: geradorLoja,
        meta: {
          title: 'Gerador de Requisição',
          voltar: (route) => requisicaoGeradorStore().enderecoLista || marcasDoGerador(route),
        },
      },

      // ENTREGAS DO NEGOCIO (TASK-55)
      {
        path: '/entrega',
        component: () => import('pages/EntregaPage.vue'),
        meta: { title: 'Entregas', voltar: '/' },
      },

      // IMPRESSORAS (TASK-255)
      {
        path: '/impressora',
        component: () => import('pages/ImpressoraPage.vue'),
        meta: { title: 'Impressoras', voltar: '/' },
      },

      // LISTAGEM NEGOCIOS
      {
        path: '/listagem',
        component: () => import('pages/ListagemPage.vue'),
        meta: { title: 'Listagem de Negócios', leftDrawer: drawer.listagem },
      },

      // MODELOS DE VALE COMPRAS
      {
        path: '/vale-modelo',
        component: () => import('pages/ValeModeloPage.vue'),
        meta: { title: 'Modelos de Vale', voltar: '/', leftDrawer: drawer.valeModelo },
      },
      {
        path: '/vale-modelo/emitidos',
        component: () => import('pages/ValeEmitidosPage.vue'),
        meta: { title: 'Vales Emitidos', voltar: '/vale-modelo', leftDrawer: drawer.valeEmitidos },
      },
      {
        path: '/vale-modelo/novo',
        name: 'valeModeloNovo',
        component: () => import('pages/ValeModeloFormPage.vue'),
        meta: { title: 'Modelo de Vale', voltar: '/vale-modelo' },
      },
      {
        path: '/vale-modelo/:codvalemodelo',
        name: 'valeModeloEditar',
        component: () => import('pages/ValeModeloFormPage.vue'),
        meta: { title: 'Modelo de Vale', voltar: '/vale-modelo' },
      },

      // CONFISSOES
      {
        path: '/confissao',
        component: () => import('pages/ConfissaoPage.vue'),
        meta: { title: 'Conferência das Confissões de Dívida', leftDrawer: drawer.confissao },
      },
      {
        path: '/confissao/faltando',
        component: () => import('pages/ConfissaoFaltandoPage.vue'),
        meta: { title: 'Conferência das Confissões de Dívida', leftDrawer: drawer.confissao },
      },

      // PAGAMENTOS
      {
        path: '/pagamento',
        component: () => import('pages/PagamentoPage.vue'),
        meta: { title: 'Pagamentos', voltar: '/', leftDrawer: drawer.pagamento },
      },
      {
        path: '/pagamento/receber',
        component: () => import('pages/PagamentoReceberPage.vue'),
        meta: { title: 'Receber Título / Pagar Vale', voltar: '/pagamento' },
      },
      {
        path: '/pagamento/:id(\\d+)',
        name: 'pagamento-detalhe',
        component: () => import('pages/PagamentoDetalhePage.vue'),
        meta: { title: 'Pagamento', voltar: '/pagamento' },
      },

      // CAIXA
      {
        path: '/caixa',
        component: () => import('pages/CaixaPage.vue'),
        meta: { title: 'Caixa', voltar: '/' },
      },

      // WOOCOMMERCE
      {
        path: '/woo',
        component: () => import('pages/WooPage.vue'),
        meta: { title: 'Woo', voltar: '/woo/painel', leftDrawer: drawer.woo },
      },
      {
        path: '/woo/painel',
        component: () => import('pages/WooPainelPage.vue'),
        meta: { title: 'Woo' },
      },
    ],
  },

  // QUIOSQUE CONSULTA DE PRECOS: tela cheia, sem cabecalho
  {
    path: '/quiosque',
    component: () => import('layouts/QuiosqueLayout.vue'),
    children: [{ path: '', name: 'quiosque', component: () => import('pages/QuiosquePage.vue') }],
  },

  // PONTO: o aparelho da loja em modo quiosque, sem ninguém logado (TASK-313)
  {
    path: '/ponto',
    component: () => import('layouts/QuiosqueLayout.vue'),
    children: [{ path: '', name: 'ponto', component: () => import('pages/PontoPage.vue') }],
  },

  // TOTEM: as senhas do xerox, em modo quiosque, sem ninguém logado (TASK-323)
  {
    path: '/totem',
    component: () => import('layouts/QuiosqueLayout.vue'),
    children: [{ path: '', name: 'totem', component: () => import('pages/TotemPage.vue') }],
  },

  // ORCAMENTOS: impressao, sem layout
  {
    path: '/offline/:uuid/orcamento',
    children: [{ path: '', component: () => import('pages/OrcamentoPage.vue') }],
  },
  {
    path: '/offline/:uuid/orcamento-termica',
    children: [{ path: '', component: () => import('pages/OrcamentoTermicaPage.vue') }],
  },

  // a tela de login dos apps (TASK-383); no negocios nenhuma rota exige login, e a janela do
  // menu é o caminho de sempre
  {
    path: '/login',
    component: () => import('@components/auth/MgLoginPage.vue'),
    meta: { title: 'Entrar' },
  },

  // Always leave this as last one,
  // but you can also remove it
  {
    path: '/:catchAll(.*)*',
    name: 'ErrorNotFound',
    component: () => import('@components/MgErrorNotFound.vue'),
  },
]

export default routes
