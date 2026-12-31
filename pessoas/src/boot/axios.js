import { defineBoot } from '#q-app/wrappers'
import axios from 'axios'
import { api } from 'src/services/api'
import { instalarInterceptors } from '@components/auth/instalarAuth'

// A instância nasce em src/services/api.js; os interceptors (token, sessão recusada e avisos de
// erro) moram em @components (TASK-383). Aqui só se instalam e se registra o $api.
// Ninguém importa este arquivo: quem precisa do axios importa de src/services/api.
export default defineBoot(({ app }) => {
  instalarInterceptors(api, { carregando: false, avisos: false })

  app.config.globalProperties.$axios = axios
  app.config.globalProperties.$api = api
})
