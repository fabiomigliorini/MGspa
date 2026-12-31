import NotasFiltrosDrawer from 'src/components/drawers/NotasFiltrosDrawer.vue'
import NotasDetalhesDrawer from 'src/components/drawers/NotasDetalhesDrawer.vue'
import TributacaoFiltrosDrawer from 'src/components/drawers/TributacaoFiltrosDrawer.vue'
import TributacaoSimuladorDrawer from 'src/components/drawers/TributacaoSimuladorDrawer.vue'
import TributacaoCadastroFiltrosDrawer from 'src/components/drawers/TributacaoCadastroFiltrosDrawer.vue'
import CfopFiltrosDrawer from 'src/components/drawers/CfopFiltrosDrawer.vue'
import CidadeFiltrosDrawer from 'src/components/drawers/CidadeFiltrosDrawer.vue'
import NaturezaOperacaoFiltrosDrawer from 'src/components/drawers/NaturezaOperacaoFiltrosDrawer.vue'
import TributacaoNaturezaOperacaoFiltrosDrawer from 'src/components/drawers/TributacaoNaturezaOperacaoFiltrosDrawer.vue'
import DfeDistribuicaoFiltrosDrawer from 'src/components/drawers/DfeDistribuicaoFiltrosDrawer.vue'
import NfseDfeFiltrosDrawer from 'src/components/drawers/NfseDfeFiltrosDrawer.vue'
import NfeTerceiroFiltrosDrawer from 'src/components/drawers/NfeTerceiroFiltrosDrawer.vue'
import InutilizacaoAnosDrawer from 'src/components/drawers/InutilizacaoAnosDrawer.vue'
import NotaFiscalServicoFiltrosDrawer from 'src/components/drawers/NotaFiscalServicoFiltrosDrawer.vue'

const routes = [
  {
    path: '/',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'home',
        component: () => import('pages/IndexPage.vue'),
        // sem título: a aba fica só 'Notas' e a barra azul mostra o nome do app do layout
        meta: {
          auth: true,
        },
      },
      {
        path: 'nota',
        name: 'notas',
        component: () => import('pages/NotasPage.vue'),
        meta: {
          auth: true,
          title: 'Notas Fiscais',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
          leftDrawer: NotasFiltrosDrawer,
          rightDrawer: NotasDetalhesDrawer,
        },
      },
      {
        path: 'nota/criar',
        name: 'nota-fiscal-create',
        component: () => import('pages/NotaFiscalFormPage.vue'),
        meta: {
          voltar: '/nota',
          auth: true,
          title: 'Notas Fiscais',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: 'nota/:codnotafiscal',
        name: 'nota-fiscal-view',
        component: () => import('pages/NotaFiscalViewPage.vue'),
        meta: {
          auth: true,
          title: 'Notas Fiscais',
          voltar: '/nota',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: 'nota/:codnotafiscal/editar',
        name: 'nota-fiscal-edit',
        component: () => import('pages/NotaFiscalFormPage.vue'),
        meta: {
          voltar: (r) => `/nota/${r.params.codnotafiscal}`,
          auth: true,
          title: 'Notas Fiscais',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },

      {
        path: 'nota/:codnotafiscal/item/:codnotafiscalitem/edit',
        name: 'nota-fiscal-item-edit',
        component: () => import('src/pages/items/NotaFiscalItemEditPage.vue'),
        meta: {
          voltar: (r) => `/nota/${r.params.codnotafiscal}`,
          auth: true,
          title: 'Notas Fiscais',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: 'nota-servico',
        name: 'notas-servico',
        component: () => import('pages/NotaFiscalServicoListPage.vue'),
        meta: {
          auth: true,
          title: 'Notas de Serviço',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
          leftDrawer: NotaFiscalServicoFiltrosDrawer,
        },
      },
      {
        // Nota de Serviços do Período: notas consolidadas dos negocios de servico (TASK-292)
        path: 'nota-servico/consolidado',
        name: 'nota-servico-consolidado',
        component: () => import('pages/NotaFiscalServicoConsolidadoPage.vue'),
        meta: {
          auth: true,
          title: 'Nota de Serviços do Período',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: 'nota-servico/criar',
        name: 'nota-servico-create',
        component: () => import('pages/NotaFiscalServicoFormPage.vue'),
        meta: {
          voltar: '/nota-servico',
          auth: true,
          title: 'Notas de Serviço',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: 'nota-servico/:codnotafiscalservico',
        name: 'nota-servico-view',
        component: () => import('pages/NotaFiscalServicoViewPage.vue'),
        meta: {
          auth: true,
          title: 'Notas de Serviço',
          voltar: '/nota-servico',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: 'nota-servico/:codnotafiscalservico/editar',
        name: 'nota-servico-edit',
        component: () => import('pages/NotaFiscalServicoFormPage.vue'),
        meta: {
          voltar: (r) => `/nota-servico/${r.params.codnotafiscalservico}`,
          auth: true,
          title: 'Notas de Serviço',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: 'nota/:codnotafiscal/devolucao',
        name: 'nota-fiscal-devolucao',
        component: () => import('pages/NotaFiscalDevolucaoPage.vue'),
        meta: {
          voltar: (r) => `/nota/${r.params.codnotafiscal}`,
          auth: true,
          title: 'Notas Fiscais',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
    ],
  },

  {
    path: '/inutilizacao',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'inutilizacao',
        component: () => import('pages/InutilizacaoPage.vue'),
        meta: {
          auth: true,
          title: 'Inutilizações',
          leftDrawer: InutilizacaoAnosDrawer,
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
    ],
  },

  {
    path: '/dfe',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'dfe-distribuicao',
        component: () => import('pages/DfeDistribuicaoPage.vue'),
        meta: {
          auth: true,
          title: "Distribuição de DFe's",
          leftDrawer: DfeDistribuicaoFiltrosDrawer,
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
    ],
  },

  {
    path: '/nfse-dfe',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'nfse-dfe-distribuicao',
        component: () => import('pages/NfseDfeDistribuicaoPage.vue'),
        meta: {
          auth: true,
          title: 'DFe de NFS-e',
          leftDrawer: NfseDfeFiltrosDrawer,
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
    ],
  },

  {
    path: '/nfe-terceiro',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'nfe-terceiro',
        component: () => import('pages/NfeTerceiroListPage.vue'),
        meta: {
          auth: true,
          title: 'NFe de Terceiros',
          leftDrawer: NfeTerceiroFiltrosDrawer,
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: ':codnfeterceiro',
        name: 'nfe-terceiro-view',
        component: () => import('pages/NfeTerceiroViewPage.vue'),
        meta: {
          voltar: '/nfe-terceiro',
          auth: true,
          title: 'NFe de Terceiros',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: ':codnfeterceiro/item/:codnfeterceiroitem',
        name: 'nfe-terceiro-item-view',
        component: () => import('pages/NfeTerceiroItemViewPage.vue'),
        meta: {
          voltar: (r) => `/nfe-terceiro/${r.params.codnfeterceiro}`,
          auth: true,
          title: 'Item NFe de Terceiros',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
    ],
  },

  {
    path: '/tributacao',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'tributacao',
        component: () => import('pages/TributacaoPage.vue'),
        meta: {
          auth: true,
          title: 'Tributações Fiscais',
          leftDrawer: TributacaoFiltrosDrawer,
          rightDrawer: TributacaoSimuladorDrawer,
          permissions: ['Administrador', 'Contador'],
        },
      },
    ],
  },

  {
    path: '/cfop',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'cfop',
        component: () => import('pages/CfopListPage.vue'),
        meta: {
          auth: true,
          title: 'Listagem de CFOPs',
          leftDrawer: CfopFiltrosDrawer,
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: 'criar',
        name: 'cfop-create',
        component: () => import('pages/CfopFormPage.vue'),
        meta: {
          auth: true,
          title: 'Novo CFOP',
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: ':codcfop/editar',
        name: 'cfop-edit',
        component: () => import('pages/CfopFormPage.vue'),
        meta: {
          auth: true,
          title: 'Editar CFOP',
          permissions: ['Administrador', 'Contador'],
        },
      },
    ],
  },

  {
    path: '/cidade',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'cidade',
        component: () => import('pages/CidadeListPage.vue'),
        meta: {
          auth: true,
          title: 'Países, Estados e Cidades',
          leftDrawer: CidadeFiltrosDrawer,
          permissions: ['Administrador', 'Contador'],
        },
      },
    ],
  },

  {
    path: '/tributacao-cadastro',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'tributacao-cadastro',
        component: () => import('pages/TributacaoCadastroListPage.vue'),
        meta: {
          auth: true,
          title: 'Listagem de Tributações',
          leftDrawer: TributacaoCadastroFiltrosDrawer,
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: 'criar',
        name: 'tributacao-cadastro-create',
        component: () => import('pages/TributacaoCadastroFormPage.vue'),
        meta: {
          auth: true,
          title: 'Listagem de Tributações',
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: ':codtributacao/editar',
        name: 'tributacao-cadastro-edit',
        component: () => import('pages/TributacaoCadastroFormPage.vue'),
        meta: {
          auth: true,
          title: 'Listagem de Tributações',
          permissions: ['Administrador', 'Contador'],
        },
      },
    ],
  },

  {
    path: '/natureza-operacao',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'natureza-operacao',
        component: () => import('pages/NaturezaOperacaoListPage.vue'),
        meta: {
          auth: true,
          title: 'Naturezas de Operação',
          leftDrawer: NaturezaOperacaoFiltrosDrawer,
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: 'criar',
        name: 'natureza-operacao-create',
        component: () => import('pages/NaturezaOperacaoFormPage.vue'),
        meta: {
          auth: true,
          title: 'Nova Natureza de Operação',
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: ':codnaturezaoperacao',
        name: 'natureza-operacao-view',
        component: () => import('pages/NaturezaOperacaoViewPage.vue'),
        meta: {
          voltar: '/natureza-operacao',
          auth: true,
          title: 'Detalhes Natureza de Operação',
          leftDrawer: TributacaoNaturezaOperacaoFiltrosDrawer,
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: ':codnaturezaoperacao/editar',
        name: 'natureza-operacao-edit',
        component: () => import('pages/NaturezaOperacaoFormPage.vue'),
        meta: {
          auth: true,
          title: 'Editar Natureza de Operação',
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: ':codnaturezaoperacao/tributacao/criar',
        name: 'tributacao-natureza-operacao-create',
        component: () => import('pages/TributacaoNaturezaOperacaoFormPage.vue'),
        meta: {
          auth: true,
          title: 'Nova Tributação',
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: ':codnaturezaoperacao/tributacao/:codtributacaonaturezaoperacao',
        name: 'tributacao-natureza-operacao-view',
        component: () => import('pages/TributacaoNaturezaOperacaoViewPage.vue'),
        meta: {
          voltar: (r) => `/natureza-operacao/${r.params.codnaturezaoperacao}`,
          auth: true,
          title: 'Detalhes Tributação',
          permissions: ['Administrador', 'Contador'],
        },
      },
      {
        path: ':codnaturezaoperacao/tributacao/:codtributacaonaturezaoperacao/editar',
        name: 'tributacao-natureza-operacao-edit',
        component: () => import('pages/TributacaoNaturezaOperacaoFormPage.vue'),
        meta: {
          auth: true,
          title: 'Editar Tributação',
          permissions: ['Administrador', 'Contador'],
        },
      },
    ],
  },

  {
    path: '/veiculo',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'veiculo',
        component: () => import('pages/VeiculoPage.vue'),
        meta: {
          auth: true,
          title: 'Veículos',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
    ],
  },

  {
    path: '/mdfe',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'mdfe',
        component: () => import('pages/MdfeListPage.vue'),
        meta: {
          auth: true,
          title: "MDFe's",
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: ':codmdfe',
        name: 'mdfe-view',
        component: () => import('pages/MdfeViewPage.vue'),
        meta: {
          voltar: '/mdfe',
          auth: true,
          title: 'MDFe',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
      {
        path: ':codmdfe/editar',
        name: 'mdfe-edit',
        component: () => import('pages/MdfeFormPage.vue'),
        meta: {
          auth: true,
          title: 'Editar MDFe',
          permissions: ['Administrador', 'Financeiro', 'Publico'],
        },
      },
    ],
  },

  {
    path: '/dominio',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'dominio',
        component: () => import('pages/DominioPage.vue'),
        meta: {
          auth: true,
          title: 'Exportação Domínio',
          permissions: ['Administrador', 'Contador'],
        },
      },
    ],
  },

  {
    path: '/ibpt',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      {
        path: '',
        name: 'ibpt',
        component: () => import('pages/IbptPage.vue'),
        meta: {
          auth: true,
          title: 'Tabela IBPT',
          permissions: ['Administrador', 'Contador'],
        },
      },
    ],
  },

  {
    path: '/login',
    name: 'login',
    // a tela de login dos apps (TASK-383): entrou, volta para a rota do ?volta=
    component: () => import('@components/auth/MgLoginPage.vue'),
    props: { app: 'Notas' },
    meta: { auth: false, title: 'Entrar' },
  },

  {
    path: '/:catchAll(.*)*',
    name: 'error404',
    component: () => import('@components/MgErrorNotFound.vue'),
  },
]

export default routes
