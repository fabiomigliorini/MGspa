import { defineRouter } from '#q-app/wrappers'
import {
  createRouter,
  createMemoryHistory,
  createWebHistory,
  createWebHashHistory,
} from 'vue-router'
import routes from './routes'
import { sincronizacaoStore } from 'stores/sincronizacao'
import { rotaPermitida } from 'src/utils/dispositivo'
import { protegerRotas } from '@components/auth/instalarAuth'

/*
 * If not building with SSR mode, you can
 * directly export the Router instantiation;
 *
 * The function below can be async too; either use
 * async/await or return a Promise which resolves
 * with the Router instance.
 */

export default defineRouter(function ({ store }) {
  const createHistory = process.env.SERVER
    ? createMemoryHistory
    : process.env.VUE_ROUTER_MODE === 'history'
      ? createWebHistory
      : createWebHashHistory

  const Router = createRouter({
    scrollBehavior: () => ({ left: 0, top: 0 }),
    routes,

    // Leave this as is and make changes in quasar.conf.js instead!
    // quasar.conf.js -> build -> vueRouterMode
    // quasar.conf.js -> build -> publicPath
    history: createHistory(process.env.VUE_ROUTER_BASE),
  })

  // Login (TASK-383): nenhuma rota do negocios exige login (o PDV vende sem); o guard adota o
  // login feito em outro app e confere o guardado ao abrir
  protegerRotas(Router)

  // Perfil sem cadastro, aguardando a liberacao, inativo ou de dispositivo inativo so' usa a area
  // de dispositivos: o Meu Dispositivo mostra o status, tem o Cadastrar e e' onde o Administrador
  // libera e ativa
  // (TASK-46). A checagem e' local, vale offline; a pagina do proprio dispositivo atualiza.
  // O ativo abre o que as funcoes dele permitem (TASK-400).
  Router.beforeEach((to) => {
    const sSinc = sincronizacaoStore(store)
    if (to.path.startsWith('/dispositivo')) {
      return true
    }
    if (sSinc.pdv.coddispositivoperfil && !sSinc.pdv.inativo && rotaPermitida(to.path, sSinc)) {
      return true
    }
    return '/dispositivo/meu'
  })

  // título da aba: 'Nome do app — página' (padrão no doc-18)
  Router.afterEach((to) => {
    const titulo = to.meta?.title
    document.title = titulo ? `Negócios — ${titulo}` : 'Negócios'
  })

  return Router
})
