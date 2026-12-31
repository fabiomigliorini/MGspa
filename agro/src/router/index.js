import { defineRouter } from '#q-app/wrappers'
import {
  createRouter,
  createMemoryHistory,
  createWebHistory,
  createWebHashHistory,
} from 'vue-router'
import routes from './routes'
import { protegerRotas } from '@components/auth/instalarAuth'
import { useAuthStore } from '@components/auth/authStore'
import { useDispositivoStore } from 'src/stores/dispositivo'

// Pátio de cargas sem login (TASK-383): a rota com `meta.dispositivo` abre sem login só num
// aparelho cadastrado, ativo e com a função Pátio do Agro (TASK-400), no mesmo cadastro de
// dispositivo do negocios; sem isso, vai para o Meu Dispositivo. Com login, valem as permissões da
// rota. O aparelho ativo abre o app direto no pátio. Sem internet vale o que está guardado; com
// ela, o servidor confere o aparelho uma vez por abertura do app.
let aparelhoConferido = false
function guardDispositivo(to) {
  const auth = useAuthStore()
  auth.adotarCookie()
  const disp = useDispositivoStore()

  if (to.name === 'home' && !auth.logado && disp.ativo) return { name: 'carga', replace: true }
  if (!to.meta?.dispositivo) return true

  if (auth.logado) {
    const grupos = to.meta.permissions
    if (grupos?.length && auth.usuario && !auth.temAlgumaPermissao(grupos)) {
      return { name: 'sem-permissao' }
    }
    return true
  }

  // a conferência roda por trás; inativado, o MainLayout leva para o Meu Dispositivo
  if (disp.cadastrado && !aparelhoConferido) {
    aparelhoConferido = true
    disp.conferir()
  }
  if (disp.ativo) return true
  return { name: 'dispositivo', query: { volta: to.fullPath }, replace: true }
}

export default defineRouter(function (/* { store, ssrContext } */) {
  const createHistory = process.env.SERVER
    ? createMemoryHistory
    : process.env.VUE_ROUTER_MODE === 'history'
      ? createWebHistory
      : createWebHashHistory

  const Router = createRouter({
    scrollBehavior: () => ({ left: 0, top: 0 }),
    routes,
    history: createHistory(process.env.VUE_ROUTER_BASE),
  })

  // Login (TASK-383): meta.auth e meta.permissions de cada rota; o guard mora em @components.
  // O do aparelho vem antes: o pátio sem login não passa pela tela de login
  Router.beforeEach(guardDispositivo)
  protegerRotas(Router)

  Router.afterEach((to) => {
    const titulo = to.meta?.title
    document.title = titulo ? `Agro — ${titulo}` : 'Agro'
  })

  return Router
})
