import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

export const empresaStore = defineStore('empresa', {
  state: () => ({
    item: {},
    empresas: [],
    // Todas as filiais, um card por filial na tela Empresas (TASK-298)
    todasFiliais: [],
  }),

  actions: {
    async buscarEmpresas() {
      const ret = await api.get('v1/empresa')
      this.empresas = ret.data.data
      return ret
    },

    // O v1/filial e' paginado: busca pagina a pagina ate a ultima (TASK-298)
    async buscarTodasFiliais() {
      let lista = []
      let page = 1
      let ret
      do {
        ret = await api.get('v1/filial', { params: { page } })
        lista = [...lista, ...ret.data.data]
        page++
      } while (temMais(ret.data))
      this.todasFiliais = lista
      return lista
    },

    async get(codempresa) {
      const ret = await api.get('v1/empresa/' + codempresa)
      this.item = ret.data.data
      return ret
    },

    async criarEmpresa(model) {
      const ret = await api.post('v1/empresa', model)
      return ret
    },

    async atualizarEmpresa(codempresa, model) {
      const ret = await api.put('v1/empresa/' + codempresa, model)
      this.item = ret.data.data
      return ret
    },

    async criarFilial(model) {
      const ret = await api.post('v1/filial', model)
      return ret
    },

    /**
     * Forca a entrada em contingencia off-line da NFC-e.
     * POST entra / DELETE sai — nunca toggle.
     */
    async entrarContingencia(codempresa, justificativa, data = null) {
      const ret = await api.post(`v1/empresa/${codempresa}/contingencia`, { justificativa, data })
      this.item = ret.data.data
      return this.item
    },

    async sairContingencia(codempresa) {
      const ret = await api.delete(`v1/empresa/${codempresa}/contingencia`)
      this.item = ret.data.data
      return this.item
    },

    async atualizarFilial(codfilial, model) {
      const ret = await api.put('v1/filial/' + codfilial, model)
      return ret
    },

    // Inativar e ativar empresa e filial (TASK-298): troca o registro na lista
    async inativarEmpresa(codempresa) {
      const ret = await api.post('v1/empresa/' + codempresa + '/inativo')
      this.trocaEmpresa(ret.data.data)
      return ret
    },

    async ativarEmpresa(codempresa) {
      const ret = await api.delete('v1/empresa/' + codempresa + '/inativo')
      this.trocaEmpresa(ret.data.data)
      return ret
    },

    async inativarFilial(codfilial) {
      const ret = await api.post('v1/filial/' + codfilial + '/inativo')
      this.trocaFilial(ret.data.data)
      return ret
    },

    async ativarFilial(codfilial) {
      const ret = await api.delete('v1/filial/' + codfilial + '/inativo')
      this.trocaFilial(ret.data.data)
      return ret
    },

    trocaEmpresa(empresa) {
      const i = this.empresas.findIndex((e) => e.codempresa === empresa.codempresa)
      if (i !== -1) this.empresas[i] = empresa
    },

    trocaFilial(filial) {
      const i = this.todasFiliais.findIndex((f) => f.codfilial === filial.codfilial)
      if (i !== -1) this.todasFiliais[i] = filial
    },

    async removerFilial(codfilial) {
      const ret = await api.delete('v1/filial/' + codfilial)
      this.todasFiliais = this.todasFiliais.filter((f) => f.codfilial !== codfilial)
      return ret
    },

    // Percentuais do Simples por mes da filial, para a nota de servico (TASK-280). Sem estado
    // no store: cada card de filial guarda a lista dele (TASK-298).
    async simplesListar(codfilial) {
      const ret = await api.get('v1/filial/' + codfilial + '/simples')
      return ret.data.data
    },

    async simplesCriar(codfilial, model) {
      await api.post('v1/filial/' + codfilial + '/simples', model)
    },

    async simplesAtualizar(codfilial, codfilialsimples, model) {
      await api.put('v1/filial/' + codfilial + '/simples/' + codfilialsimples, model)
    },

    async simplesExcluir(codfilial, codfilialsimples) {
      await api.delete('v1/filial/' + codfilial + '/simples/' + codfilialsimples)
    },

    async removerEmpresa(codempresa) {
      const ret = await api.delete('v1/empresa/' + codempresa)
      this.empresas = this.empresas.filter((e) => e.codempresa !== codempresa)
      return ret
    },
  },
})
