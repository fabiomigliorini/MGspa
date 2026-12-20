import { defineStore } from 'pinia'
import { api } from 'src/services/api'

// A página de assinar documento (TASK-337): pelo token do link, sem login.
export const documentoStore = defineStore('documento', {
  state: () => ({
    documento: null,
  }),

  actions: {
    async carregar(token) {
      const ret = await api.get('v1/documento/publico/' + token)
      this.documento = ret.data.data
    },

    // o desafio da selfie de quem vai assinar
    async pedirSelfie(token) {
      const ret = await api.post('v1/documento/publico/' + token + '/selfie')
      return ret.data.data
    },

    async assinar(token, assinatura, codigo) {
      const ret = await api.post('v1/documento/publico/' + token + '/assinatura', {
        assinatura,
        codigo,
      })
      this.documento = ret.data.data
    },
  },
})

// o PDF final abre direto pelo endereço: o token do link é a senha
export const urlPdf = (token) => process.env.API_URL + 'v1/documento/publico/' + token + '/pdf'
