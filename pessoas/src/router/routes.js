import { hoje } from '@components/utils/datas'

const routes = [
  // ROTAS LIVRES
  {
    path: '/login',
    name: 'login',
    component: () => import('pages/Login.vue'),
  },
  // a selfie pelo QR code, no celular de qualquer um, sem login (TASK-320)
  {
    path: '/rosto/:codigo',
    name: 'rostoDesafio',
    component: () => import('pages/RostoDesafioPage.vue'),
  },

  // ROTAS AUTENTICADAS
  {
    path: '/',
    // component: () => import('layouts/MGLayout.vue'),
    children: [
      {
        path: '',
        name: 'inicio',
        component: () => import('pages/Aniversarios/Index.vue'),
      },
      {
        path: '/pessoa',
        name: 'pessoa',
        component: () => import('pages/pessoa/Index.vue'),
      },
      {
        path: '/pessoa/nova',
        name: 'pessoanova',
        component: () => import('pages/pessoa/NovaPessoa.vue'),
      },
      {
        path: '/pessoa/:id',
        name: 'pessoaView',
        component: () => import('pages/pessoa/PessoaView.vue'),
      },

      {
        path: '/grupoeconomico',
        name: 'grupoeconomicoindex',
        component: () => import('pages/GrupoEconomico/Index.vue'),
      },
      {
        path: '/grupoeconomico/:id',
        name: 'grupoeconomico',
        component: () => import('pages/GrupoEconomico/GrupoEconomicoView.vue'),
      },

      {
        path: '/usuarios',
        name: 'usuarios',
        component: () => import('pages/usuarios/Index.vue'),
      },
      {
        path: '/usuarios/:codusuario',
        name: 'usuariosview',
        component: () => import('pages/usuarios/usuariosview.vue'),
      },
      // editar e novo usuário moram em janela, no detalhe e na lista (TASK-99)
      {
        path: '/usuarios/:codusuario/editar',
        redirect: (to) => '/usuarios/' + to.params.codusuario,
      },
      {
        path: '/perfil',
        name: 'perfil',
        component: () => import('pages/usuarios/perfil.vue'),
      },
      { path: '/usuarios/novo', redirect: '/usuarios' },

      // Lixeira de fotos: as excluídas de todas as pessoas, só o Administrador (TASK-82)
      {
        path: '/midia/lixeira',
        name: 'midiaLixeira',
        component: () => import('pages/midia/MidiaLixeira.vue'),
      },

      {
        path: '/grupo-usuarios',
        name: 'grupousuarios',
        component: () => import('pages/grupo-usuario/Index.vue'),
      },
      {
        path: '/grupo-usuarios/:codgrupousuario',
        name: 'grupousuarioview',
        component: () => import('pages/grupo-usuario/grupoUsuarioView.vue'),
      },

      {
        path: '/ferias/:ano',
        name: 'feriasindex',
        component: () => import('pages/Ferias/Index.vue'),
      },
      {
        path: '/cargo',
        name: 'cargosindex',
        component: () => import('pages/Cargos/Index.vue'),
      },
      {
        path: '/cargo/:id',
        name: 'cargoView',
        component: () => import('pages/Cargos/cargoView.vue'),
      },
      {
        path: '/aniversarios',
        name: 'aniversariosindex',
        component: () => import('pages/Aniversarios/Index.vue'),
      },
      {
        path: '/comissao-caixas',
        name: 'comissaocaixas',
        component: () => import('pages/Cargos/ComissaoCaixas.vue'),
      },
      // Feriado
      {
        path: '/feriado',
        name: 'feriadoIndex',
        component: () => import('pages/feriado/Index.vue'),
      },

      // Unidade de Negócio: mora na árvore da tela Empresas (TASK-298)
      {
        path: '/unidade-negocio',
        redirect: '/empresa',
      },

      // Meta
      {
        path: '/meta',
        name: 'metaIndex',
        component: () => import('pages/meta/Index.vue'),
      },
      {
        path: '/meta/:codmeta/dashboard',
        name: 'metaDashboard',
        component: () => import('pages/meta/MetaDashboard.vue'),
      },
      {
        path: '/meta/:codmeta/dashboard/:codpessoa',
        name: 'metaDashboardColaborador',
        component: () => import('pages/meta/MetaColaboradorDashboard.vue'),
      },
      {
        path: '/meta/:codmeta/unidade/:codunidadenegocio',
        name: 'metaUnidadeDashboard',
        component: () => import('pages/meta/MetaUnidadeDashboard.vue'),
      },
      {
        path: '/etnia',
        name: 'etnia',
        component: () => import('pages/etnia/Index.vue'),
      },
      {
        path: '/grau-instrucao',
        name: 'grauinstrucao',
        component: () => import('pages/grau-instrucao/Index.vue'),
      },
      {
        path: '/estado-civil',
        name: 'estadocivil',
        component: () => import('pages/estado-civil/Index.vue'),
      },
      {
        path: '/grupo-cliente',
        name: 'grupocliente',
        component: () => import('pages/grupo-cliente/Index.vue'),
      },

      // Certidão Emissor
      {
        path: '/certidao-emissor',
        name: 'certidaoemissor',
        component: () => import('pages/certidao-emissor/Index.vue'),
      },

      // RH — Meu Painel (qualquer usuário autenticado)
      {
        path: '/rh/meu-painel',
        name: 'rhMeuPainelIndex',
        component: () => import('pages/rh/MeuPainelIndex.vue'),
        children: [
          {
            path: ':codperiodo',
            name: 'rhMeuPainelDashboard',
            component: () => import('pages/rh/MeuPainelDashboard.vue'),
          },
          {
            path: ':codperiodo/colaborador/:codperiodocolaborador',
            name: 'rhMeuPainelColaborador',
            component: () => import('pages/rh/MeuPainelColaborador.vue'),
          },
          {
            path: ':codperiodo/indicador/:codindicador',
            name: 'rhMeuPainelExtrato',
            component: () => import('pages/rh/IndicadorExtrato.vue'),
          },
        ],
      },

      // Escala e ponto (doc-10, TASK-316): dia → semana → mês, sempre de uma unidade, e a
      // do colaborador. O mês é o período do RH (tblperiodo). /escala sozinho abre no dia de
      // hoje, na última unidade olhada (TASK-362).
      {
        path: '/escala',
        name: 'escala',
        redirect: () => {
          const [ano, mes, dia] = hoje().split('-')
          return { name: 'escalaDia', params: { ano, mes, dia } }
        },
      },
      {
        path: '/escala/:codunidade(\\d+)/:codperiodo(\\d+)?',
        name: 'escalaMes',
        component: () => import('pages/escala/EscalaMes.vue'),
      },
      {
        // A escala e o ponto de um colaborador no período: a mesma tela do RH e do colaborador
        path: '/escala/colaborador/:codcolaborador(\\d+)/:codperiodo(\\d+)?',
        name: 'escalaColaborador',
        component: () => import('pages/escala/EscalaColaborador.vue'),
      },
      {
        path: '/escala/:codunidade(\\d+)/:ano(\\d{4})/:mes(\\d{2})/:dia(\\d{2})/semana',
        name: 'escalaSemana',
        component: () => import('pages/escala/EscalaSemana.vue'),
      },
      {
        // sem a unidade (o /escala sozinho), a tela completa com a última olhada
        path: '/escala/:codunidade(\\d+)?/:ano(\\d{4})/:mes(\\d{2})/:dia(\\d{2})/dia',
        name: 'escalaDia',
        component: () => import('pages/escala/EscalaDia.vue'),
      },
      {
        // O horário padrão de cada colaborador da unidade num dia da semana, 1 (segunda) a 6 (sábado)
        path: '/escala/:codunidade(\\d+)?/horario/:diasemana([1-6])?',
        name: 'escalaHorario',
        component: () => import('pages/escala/EscalaHorario.vue'),
      },
      {
        // O grupo de rodízio: o extrato das semanas, a fila, as trocas e as configurações.
        // Abre pela janela do rodízio; não tem item no menu.
        path: '/escalagrupo/:codescalagrupo(\\d+)',
        name: 'escalaGrupo',
        component: () => import('pages/escala/EscalaGrupo.vue'),
      },
      {
        // A tela do colaborador, para quem está logado
        path: '/minha-escala/:codperiodo(\\d+)?',
        name: 'minhaEscala',
        component: () => import('pages/escala/EscalaColaborador.vue'),
      },

      // Relógios de ponto e batidas importadas (TASK-307)
      {
        path: '/relogio-ponto/:data(\\d{4}-\\d{2}-\\d{2})?',
        name: 'relogioPontoDia',
        component: () => import('pages/relogioponto/RelogioPontoDia.vue'),
      },

      // Ocorrências do ponto: a batida com usuário e senha no aparelho da loja (TASK-313)
      {
        path: '/ocorrencias-ponto',
        name: 'pontoOcorrencias',
        component: () => import('pages/ponto/PontoOcorrencias.vue'),
      },

      // Convenção coletiva com vigência: os percentuais e os prazos do ponto (TASK-316)
      {
        path: '/ponto/convencao',
        name: 'pontoConvencao',
        component: () => import('pages/ponto/PontoConvencao.vue'),
      },

      // RH — Catálogo de Rubricas (admin)
      {
        path: '/rubrica',
        name: 'rhRubricaCatalogo',
        component: () => import('pages/rh/RubricaCatalogo.vue'),
      },

      // RH — Lote da folha de pagamento (TASK-291)
      {
        path: '/folha-pagamento',
        name: 'rhFolhaPagamentoLista',
        component: () => import('pages/rh/FolhaPagamentoLista.vue'),
      },
      {
        path: '/folha-pagamento/novo',
        name: 'rhFolhaPagamentoNovo',
        component: () => import('pages/rh/FolhaPagamentoForm.vue'),
      },
      {
        path: '/folha-pagamento/:codfolhapagamento',
        name: 'rhFolhaPagamento',
        component: () => import('pages/rh/FolhaPagamentoDetalhe.vue'),
      },
      {
        path: '/folha-pagamento/:codfolhapagamento/editar',
        name: 'rhFolhaPagamentoEditar',
        component: () => import('pages/rh/FolhaPagamentoForm.vue'),
      },

      // Documentos com assinatura eletrônica (TASK-337)
      {
        path: '/documento',
        name: 'documentoLista',
        component: () => import('pages/documento/DocumentoLista.vue'),
      },
      {
        path: '/documento/novo',
        name: 'documentoEmitir',
        component: () => import('pages/documento/DocumentoEmitir.vue'),
      },
      {
        path: '/documento/:coddocumento(\\d+)',
        name: 'documento',
        component: () => import('pages/documento/DocumentoDetalhe.vue'),
      },
      {
        path: '/documento-modelo',
        name: 'documentoModeloLista',
        component: () => import('pages/documento/ModeloLista.vue'),
      },
      {
        path: '/documento-modelo/novo',
        name: 'documentoModeloNovo',
        component: () => import('pages/documento/ModeloForm.vue'),
      },
      {
        path: '/documento-modelo/:coddocumentomodelo(\\d+)',
        name: 'documentoModelo',
        component: () => import('pages/documento/ModeloDetalhe.vue'),
      },
      {
        path: '/documento-modelo/:coddocumentomodelo(\\d+)/editar',
        name: 'documentoModeloEditar',
        component: () => import('pages/documento/ModeloForm.vue'),
      },
      {
        path: '/documento-integracao',
        name: 'documentoIntegracoes',
        component: () => import('pages/documento/DocumentoIntegracoes.vue'),
      },
      {
        // Os CLT que batem ponto e a situação do acordo 5x2 de cada um
        path: '/documento/acordo-5x2',
        name: 'documentoAcordo',
        component: () => import('pages/documento/AcordoLista.vue'),
      },
      {
        // Os documentos que a pessoa do usuário logado assina (qualquer usuário autenticado)
        path: '/meus-documentos',
        name: 'meusDocumentos',
        component: () => import('pages/documento/MeusDocumentos.vue'),
      },

      // RH — Metas & Variáveis (admin)
      {
        path: '/rh',
        name: 'rhIndex',
        component: () => import('pages/rh/Index.vue'),
        children: [
          {
            path: ':codperiodo',
            name: 'rhDashboard',
            component: () => import('pages/rh/PeriodoDashboard.vue'),
          },
          {
            path: ':codperiodo/colaborador/:codperiodocolaborador',
            name: 'rhColaboradorDetalhe',
            component: () => import('pages/rh/ColaboradorDetalhe.vue'),
          },
          {
            path: ':codperiodo/indicador/:codindicador',
            name: 'rhIndicadorExtrato',
            component: () => import('pages/rh/IndicadorExtrato.vue'),
          },
          {
            path: ':codperiodo/recarga',
            name: 'rhRecarga',
            component: () => import('pages/rh/RecargaDashboard.vue'),
          },
          // Entrada pelo menu, sem período: o Index.vue redireciona para
          // `rhRecarga` no período aberto (ver carregar()).
          { path: 'recarga', name: 'rhRecargaIndex' },
        ],
      },

      // Empresa
      {
        path: '/empresa',
        name: 'empresa',
        component: () => import('pages/empresa/Index.vue'),
      },
      // Detalhe, editar e nova de empresa e de filial moram na tela Empresas, em janela
      // (TASK-298): os endereços antigos caem nela
      { path: '/empresa/:caminho(.*)', redirect: '/empresa' },
      { path: '/filial/:caminho(.*)', redirect: '/empresa' },
    ],
    meta: {
      auth: true,
    },
  },

  // Always leave this as last one,
  // but you can also remove it
  {
    path: '/:catchAll(.*)*',
    component: () => import('pages/ErrorNotFound.vue'),
  },
]

export default routes
