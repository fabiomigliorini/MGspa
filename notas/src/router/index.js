import { defineRouter } from '#q-app/wrappers'
import {
  createRouter,
  createMemoryHistory,
  createWebHistory,
  createWebHashHistory,
} from 'vue-router'
import routes from './routes'
import { protegerRotas } from '@components/auth/instalarAuth'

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

  // Login (TASK-383): meta.auth e meta.permissions de cada rota; o guard mora em @components
  protegerRotas(Router)

  // título da aba: 'Nome do app — página' (padrão no doc-18)
  Router.afterEach((to) => {
    const titulo = to.meta?.title
    document.title = titulo ? `Notas — ${titulo}` : 'Notas'
  })

  return Router
})
