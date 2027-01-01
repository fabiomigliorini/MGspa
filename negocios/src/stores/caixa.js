// Caixa do PDV: qual é a gaveta deste PDV e se o caixa está aberto (M9 doc-3). A tela do caixa é
// a do período do portador do contas, só com o período aberto (@components/portador).
import { defineStore } from 'pinia'
import { api } from 'src/services/api'

import { notifyError } from '@components/notify'
export const caixaStore = defineStore('caixa', {
  state: () => ({
    gaveta: null,
    carregando: false,
  }),

  actions: {
    async status() {
      this.carregando = true
      try {
        const { data } = await api.get('/v1/pdv/caixa')
        this.gaveta = data.data.gaveta
        return data.data
      } catch (error) {
        notifyError(error, 'Ocorreu um erro', {
          timeout: 5000,
          actions: [{ icon: 'close', color: 'white' }],
        })
        return null
      } finally {
        this.carregando = false
      }
    },

    // motivo de o Dinheiro estar bloqueado no wizard (nulo = liberado). Offline não bloqueia: o
    // servidor recusa no fechar.
    async bloqueioDinheiro() {
      try {
        const { data } = await api.get('/v1/pdv/caixa', {
          timeout: 3000,
          skipLoading: true,
          skipLogin: true,
        })
        if (!data.data.gaveta) {
          return 'Dispositivo não habilitado para receber em dinheiro'
        }
        if (!data.data.sessao) {
          return 'Caixa fechado: abra o caixa (menu Caixa)'
        }
        return null
      } catch {
        return null
      }
    },
  },
})
