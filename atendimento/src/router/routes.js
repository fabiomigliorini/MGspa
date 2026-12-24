const routes = [
  {
    path: '/',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      { path: '', component: () => import('pages/IndexPage.vue') },
      // a página do atendimento (TASK-343): a vez da senha, o pedido e a linha do tempo. O QR
      // do papel do totem, o link do pedido pelo celular e o do WhatsApp abrem a mesma
      {
        path: 'atendimento/:token',
        component: () => import('pages/AtendimentoPage.vue'),
        meta: { title: 'Seu atendimento' },
      },
      // os endereços de antes: o papel do totem (/senha) e o pedido (/pedido)
      { path: 'senha/:token', redirect: (to) => `/atendimento/${to.params.token}` },
      { path: 'pedido/:token', redirect: (to) => `/atendimento/${to.params.token}` },
      // o pedido pelo celular (TASK-324): o link do setor (o QR do totem)
      {
        path: 'setor/:codsetor(\\d+)',
        component: () => import('pages/SetorPage.vue'),
        meta: { title: 'Imprimir pelo celular' },
      },
      // o pedido do atendimento no balcão (TASK-330): o mesmo passo a passo, aberto pelo PDV
      {
        path: 'balcao/:codatendimento(\\d+)',
        component: () => import('pages/SetorPage.vue'),
        meta: { title: 'Pedido do atendimento' },
      },
      // assinar documento pelo celular (TASK-337): o link e o QR code que a empresa manda
      {
        path: 'documento/:token',
        component: () => import('pages/DocumentoPage.vue'),
        meta: { title: 'Assinar documento', app: 'Documentos' },
      },
    ],
  },

  // Always leave this as last one,
  // but you can also remove it
  {
    path: '/:catchAll(.*)*',
    component: () => import('@components/MgErrorNotFound.vue'),
  },
]

export default routes
