import { defineBoot } from '#q-app/wrappers'
import axios from 'axios'
import { sincronizacaoStore } from 'stores/sincronizacao'
import { api } from 'src/services/api'
import { instalarInterceptors } from '@components/auth/instalarAuth'

// A instância nasce em src/services/api.js; aqui só os interceptors e o $api.
// Ninguém importa este arquivo: quem precisa do axios importa de src/services/api.
export default defineBoot(({ app }) => {
  // token, sessão recusada (a janela de login abre por cima da tela) moram em @components
  // (TASK-383); sem os avisos de erro, que o PDV sem internet dá do jeito dele
  instalarInterceptors(api, { avisos: false })

  // o uuid do dispositivo e' a senha dele (TASK-197): vai no cabecalho, nunca na query
  // string, que fica no log do servidor
  api.interceptors.request.use((config) => {
    const uuid = sincronizacaoStore().pdv.uuid
    if (uuid) {
      config.headers['X-Pdv'] = uuid
    }
    return config
  })

  app.config.globalProperties.$axios = axios
  app.config.globalProperties.$api = api
})
