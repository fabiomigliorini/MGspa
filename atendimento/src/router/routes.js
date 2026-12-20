const routes = [
  {
    path: '/',
    component: () => import('layouts/MainLayout.vue'),
    children: [
      { path: '', component: () => import('pages/IndexPage.vue') },
      // a vez da senha: o QR do papel e da tela do totem (TASK-323)
      {
        path: 'senha/:token',
        component: () => import('pages/SenhaPage.vue'),
        meta: { title: 'Sua senha' },
      },
      // o pedido pelo celular (TASK-324): o link do setor (o QR do totem) e a página do pedido
      {
        path: 'setor/:codsetor(\\d+)',
        component: () => import('pages/SetorPage.vue'),
        meta: { title: 'Imprimir pelo celular' },
      },
      // o pedido da senha no balcão (TASK-330): o mesmo passo a passo, aberto pelo PDV
      {
        path: 'balcao/:codatendimentosenha(\\d+)',
        component: () => import('pages/SetorPage.vue'),
        meta: { title: 'Pedido da senha' },
      },
      {
        path: 'pedido/:token',
        component: () => import('pages/PedidoPage.vue'),
        meta: { title: 'Seu pedido' },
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
    component: () => import('pages/ErrorNotFound.vue'),
  },
]

export default routes
