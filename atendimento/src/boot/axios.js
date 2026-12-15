import { defineBoot } from '#q-app/wrappers'
import axios from 'axios'
import { api } from 'src/services/api'

// App público do cliente (TASK-323): sem login nem dispositivo, então sem interceptor de token.
// A instância nasce em src/services/api.js; aqui só o $api. Ninguém importa este arquivo.
export default defineBoot(({ app }) => {
  app.config.globalProperties.$axios = axios
  app.config.globalProperties.$api = api
})
