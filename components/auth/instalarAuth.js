import { LoadingBar, Notify } from 'quasar'
import { useAuthStore } from './authStore'

// O login nos apps (TASK-383): os interceptors do axios de cada app e o guard do router.

// Token que foi no pedido recusado (o 401 só derruba a sessão se ela ainda for a mesma)
function tokenDoPedido(config) {
  const cabecalho = config?.headers?.Authorization || ''
  return cabecalho.startsWith('Bearer ') ? cabecalho.substring(7) : null
}

// carregando: liga a LoadingBar do Quasar em cada pedido (contas, estoque e agro).
// avisos: avisa sem permissão, erro do servidor, tempo esgotado e sem conexão; o negocios desliga,
// porque sem internet ele avisa do jeito dele. `skipNotify` no pedido também cala o aviso.
// A sessão recusada (401) é tratada sempre: a janela de login abre por cima da tela, que fica.
// `skipLogin` no pedido: quem nem estava logado segue sem a janela (o PDV vende sem login).
export function instalarInterceptors(api, { carregando = false, avisos = true } = {}) {
  api.interceptors.request.use(
    (config) => {
      const auth = useAuthStore()
      auth.adotarCookie()
      if (auth.token) config.headers.Authorization = `Bearer ${auth.token}`
      if (carregando && !config.skipLoading) LoadingBar.start()
      return config
    },
    (error) => {
      if (carregando) LoadingBar.stop()
      return Promise.reject(error)
    },
  )

  api.interceptors.response.use(
    (response) => {
      if (carregando && !response.config?.skipLoading) LoadingBar.stop()
      return response
    },
    (error) => {
      if (carregando && !error.config?.skipLoading) LoadingBar.stop()
      const status = error.response?.status
      const avisar = avisos && !error.config?.skipNotify

      if (status === 401) {
        const auth = useAuthStore()
        const enviado = tokenDoPedido(error.config)
        const jaAberta = auth.janelaLogin
        if (enviado || !error.config?.skipLogin) auth.sessaoRecusada(enviado)
        if (enviado && !jaAberta) {
          Notify.create({
            type: 'negative',
            message: 'Sessão expirada. Entre de novo para continuar de onde parou.',
          })
        }
      } else if (!avisar) {
        // quem chamou avisa do seu jeito
      } else if (status === 403) {
        Notify.create({ type: 'negative', message: 'Você não tem permissão para esta ação' })
      } else if (status === 500) {
        Notify.create({
          type: 'negative',
          message: 'Erro no servidor. Tente novamente em instantes.',
        })
      } else if (!error.response && error.code === 'ECONNABORTED') {
        Notify.create({ type: 'negative', message: 'Tempo esgotado. Tente novamente.' })
      } else if (!error.response && error.request) {
        Notify.create({ type: 'negative', message: 'Erro de conexão. Verifique sua internet.' })
      }

      return Promise.reject(error)
    },
  )
}

// A volta de quem passou pela tela de login: só caminho de dentro do app
function destinoDaVolta(volta) {
  return typeof volta === 'string' && volta.startsWith('/') && !volta.startsWith('//') ? volta : '/'
}

function telaDeLogin(to) {
  return { path: '/login', query: { volta: to.fullPath }, replace: true }
}

// Guard do router: `meta.auth` diz que a rota exige login; `meta.permissions`, os grupos. Rota
// sem `meta.auth` abre com ou sem login (PDV, pátio de cargas). Quem entra sem login numa rota
// que exige vai para a tela de login do app, que depois volta para lá.
let conferido = false
async function guardAuth(to, router) {
  const auth = useAuthStore()
  auth.adotarCookie()

  // uma vez por abertura do app, o servidor confere o login guardado (permissões novas,
  // token cancelado); sem internet segue com o guardado
  if (!conferido && auth.token) {
    conferido = true
    auth.validarToken()
  }

  if (to.path === '/login') {
    // já logado (login feito em outro app, no MG LARA ou no MG-SIS): segue para onde ia
    if (auth.logado && (auth.usuario || (await auth.validarToken())) && auth.usuario) {
      return { path: destinoDaVolta(to.query.volta), replace: true }
    }
    return true
  }

  if (!to.meta?.auth) return true

  if (!auth.logado) return telaDeLogin(to)
  if (!auth.usuario && !(await auth.validarToken())) return telaDeLogin(to)

  // sem o usuário guardado e sem resposta do servidor não dá para conferir os grupos: o
  // servidor recusa o que não for permitido
  const grupos = to.meta.permissions
  if (grupos?.length && auth.usuario && !auth.temAlgumaPermissao(grupos)) {
    if (router.hasRoute('sem-permissao')) return { name: 'sem-permissao' }
    return to.path === '/' ? false : { path: '/', replace: true }
  }
  return true
}

export function protegerRotas(router) {
  router.beforeEach((to) => guardAuth(to, router))
}

export { destinoDaVolta }
