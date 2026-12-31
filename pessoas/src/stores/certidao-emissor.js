import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

// a última busca pedida: resposta de uma anterior é descartada
let ultimoPedido = 0

export const certidaoEmissorStore = defineStore('certidaoEmissor', {
  state: () => ({
    certidaoEmissores: [],
    pagina: 1,
    // se a rolagem ainda tem o que buscar
    temMaisEmissores: false,
    filtro: {
      certidaoemissor: null,
      inativo: 1,
    },
  }),

  actions: {
    // proxima: a página seguinte da rolagem; sem ela, a lista do começo
    async index(proxima = false) {
      const pedido = ++ultimoPedido
      const page = proxima ? this.pagina + 1 : 1
      if (!proxima) this.temMaisEmissores = false
      try {
        const ret = await api.get('v1/certidao-emissor', { params: { ...this.filtro, page } })
        // resposta de um filtro que já mudou não entra na lista
        if (pedido !== ultimoPedido) return
        this.certidaoEmissores = proxima
          ? [...this.certidaoEmissores, ...ret.data.data]
          : ret.data.data
        this.pagina = page
        this.temMaisEmissores = temMais(ret.data)
      } catch (error) {
        if (pedido === ultimoPedido) this.temMaisEmissores = false
        throw error
      }
    },

    async get(codcertidaoemissor) {
      const ret = await api.get('v1/certidao-emissor/' + codcertidaoemissor)
      return ret
    },

    async store(model) {
      const ret = await api.post('v1/certidao-emissor', model)
      this.certidaoEmissores.push(ret.data.data)
      return ret
    },

    async update(codcertidaoemissor, model) {
      const ret = await api.put('v1/certidao-emissor/' + codcertidaoemissor, model)
      const index = this.certidaoEmissores.findIndex(
        (e) => e.codcertidaoemissor === codcertidaoemissor,
      )
      if (index !== -1) {
        this.certidaoEmissores[index] = ret.data.data
      }
      return ret
    },

    async destroy(codcertidaoemissor) {
      const ret = await api.delete('v1/certidao-emissor/' + codcertidaoemissor)
      this.certidaoEmissores = this.certidaoEmissores.filter(
        (e) => e.codcertidaoemissor !== codcertidaoemissor,
      )
      return ret
    },

    async inativar(codcertidaoemissor) {
      const ret = await api.post('v1/certidao-emissor/' + codcertidaoemissor + '/inativo')
      const index = this.certidaoEmissores.findIndex(
        (e) => e.codcertidaoemissor === codcertidaoemissor,
      )
      if (index !== -1) {
        this.certidaoEmissores[index] = ret.data.data
      }
      return ret
    },

    async ativar(codcertidaoemissor) {
      const ret = await api.delete('v1/certidao-emissor/' + codcertidaoemissor + '/inativo')
      const index = this.certidaoEmissores.findIndex(
        (e) => e.codcertidaoemissor === codcertidaoemissor,
      )
      if (index !== -1) {
        this.certidaoEmissores[index] = ret.data.data
      }
      return ret
    },
  },
})
