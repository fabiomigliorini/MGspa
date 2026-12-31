import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

// a última busca pedida: resposta de uma anterior é descartada
let ultimoPedido = 0

export const grupoClienteStore = defineStore('grupoCliente', {
  state: () => ({
    grupos: [],
    pagina: 1,
    // se a rolagem ainda tem o que buscar
    temMaisGrupos: false,
    filtro: {
      grupocliente: null,
      status: 'ativos',
    },
  }),

  actions: {
    // proxima: a página seguinte da rolagem; sem ela, a lista do começo
    async index(proxima = false) {
      const pedido = ++ultimoPedido
      const page = proxima ? this.pagina + 1 : 1
      if (!proxima) this.temMaisGrupos = false
      try {
        const ret = await api.get('v1/grupo-cliente', { params: { ...this.filtro, page } })
        // resposta de um filtro que já mudou não entra na lista
        if (pedido !== ultimoPedido) return
        this.grupos = proxima ? [...this.grupos, ...ret.data.data] : ret.data.data
        this.pagina = page
        this.temMaisGrupos = temMais(ret.data)
      } catch (error) {
        if (pedido === ultimoPedido) this.temMaisGrupos = false
        throw error
      }
    },

    async get(codgrupocliente) {
      const ret = await api.get('v1/grupo-cliente/' + codgrupocliente)
      return ret
    },

    async store(model) {
      const ret = await api.post('v1/grupo-cliente', model)
      this.grupos.push(ret.data.data)
      return ret
    },

    async update(codgrupocliente, model) {
      const ret = await api.put('v1/grupo-cliente/' + codgrupocliente, model)
      const index = this.grupos.findIndex((g) => g.codgrupocliente === codgrupocliente)
      if (index !== -1) {
        this.grupos[index] = ret.data.data
      }
      return ret
    },

    async destroy(codgrupocliente) {
      const ret = await api.delete('v1/grupo-cliente/' + codgrupocliente)
      this.grupos = this.grupos.filter((g) => g.codgrupocliente !== codgrupocliente)
      return ret
    },

    async inativar(codgrupocliente) {
      const ret = await api.post('v1/grupo-cliente/' + codgrupocliente + '/inativo')
      const index = this.grupos.findIndex((g) => g.codgrupocliente === codgrupocliente)
      if (index !== -1) {
        this.grupos[index] = ret.data.data
      }
      return ret
    },

    async ativar(codgrupocliente) {
      const ret = await api.delete('v1/grupo-cliente/' + codgrupocliente + '/inativo')
      const index = this.grupos.findIndex((g) => g.codgrupocliente === codgrupocliente)
      if (index !== -1) {
        this.grupos[index] = ret.data.data
      }
      return ret
    },
  },
})
