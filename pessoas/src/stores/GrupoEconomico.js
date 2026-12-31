import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

// a última busca pedida: resposta de uma anterior é descartada
let ultimoPedido = 0

export const GrupoEconomicoStore = defineStore('grupoeconomico', {
  persist: { pick: ['filtroGrupoPesquisa', 'arrGrupos'] },

  state: () => ({
    filtroGrupoPesquisa: {
      nome: null,
      page: 1,
    },
    arrGrupos: [],
    // se a rolagem ainda tem o que buscar
    temMaisGrupos: true,
  }),

  actions: {
    async selectGrupoEconomico(grupoeconomico) {
      const ret = await api.get('v1/grupoeconomico/select?grupoeconomico=' + grupoeconomico)
      return ret
    },

    async selectGrupoEconomicoPeloCodigo(codgrupoeconomico) {
      const ret = await api.get('v1/grupoeconomico/select?codgrupoeconomico=' + codgrupoeconomico)
      return ret
    },

    async novoGrupoEconomico(grupoeconomico) {
      grupoeconomico = { grupoeconomico: grupoeconomico }
      const ret = await api.post('v1/grupoeconomico', grupoeconomico)
      return ret
    },

    async getGrupoEconomico(codgrupoeconomico) {
      const ret = await api.get('v1/grupoeconomico/' + codgrupoeconomico)
      return ret
    },

    // proxima: a página seguinte da rolagem; sem ela, a lista do começo
    async buscaGrupos(proxima = false) {
      const pedido = ++ultimoPedido
      const page = proxima ? this.filtroGrupoPesquisa.page + 1 : 1
      if (!proxima) this.temMaisGrupos = false
      try {
        const ret = await api.get('v1/grupoeconomico/', {
          params: { ...this.filtroGrupoPesquisa, page },
        })
        // resposta de um filtro que já mudou não entra na lista
        if (pedido !== ultimoPedido) return
        this.arrGrupos = proxima ? [...this.arrGrupos, ...ret.data.data] : ret.data.data
        this.filtroGrupoPesquisa.page = page
        this.temMaisGrupos = temMais(ret.data)
      } catch (error) {
        if (pedido === ultimoPedido) this.temMaisGrupos = false
        throw error
      }
    },

    async removerdoGrupo(codpessoa, codgrupoeconomico) {
      const ret = await api.delete(
        'v1/pessoa/' + codpessoa + '/grupoeconomico/' + codgrupoeconomico + '/removerdogrupo',
      )
      return ret
    },

    async salvarGrupoEconomico(codgrupoeconomico, modelGrupoEconomico) {
      const ret = await api.put('v1/grupoeconomico/' + codgrupoeconomico, modelGrupoEconomico)
      return ret
    },

    async excluirGrupoEconomico(codgrupoeconomico) {
      const ret = await api.delete('v1/grupoeconomico/' + codgrupoeconomico)
      return ret
    },

    // Avatar do grupo (TASK-317). A foto vai em multipart (sem ele, o Content-Type json padrão da
    // instância converte o FormData em JSON e a foto não chega), com mais prazo que os 15 s do
    // padrão, como no upload da galeria da pessoa. As duas devolvem o avatar novo.
    async incluirAvatar(codgrupoeconomico, blob) {
      const extensao = { 'image/png': 'png', 'image/webp': 'webp' }[blob.type] || 'jpg'
      const fd = new FormData()
      fd.append('imagem', blob, 'avatar.' + extensao)
      const ret = await api.post('v1/grupoeconomico/' + codgrupoeconomico + '/avatar', fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
        timeout: 120000,
      })
      return ret
    },

    async tirarAvatar(codgrupoeconomico) {
      const ret = await api.delete('v1/grupoeconomico/' + codgrupoeconomico + '/avatar')
      return ret
    },

    async inativarGrupo(codgrupoeconomico) {
      const ret = await api.post('v1/grupoeconomico/' + codgrupoeconomico + '/inativo')
      return ret
    },

    async ativarGrupo(codgrupoeconomico) {
      const ret = await api.delete('v1/grupoeconomico/' + codgrupoeconomico + '/inativo')
      return ret
    },

    async getNegocios(codgrupoeconomico, codpessoa) {
      const ret = await api.get('v1/grupo-economico/' + codgrupoeconomico + '/negocios', {
        params: codpessoa,
      })
      return ret
    },

    async getTopProdutos(codgrupoeconomico, codpessoa) {
      const ret = await api.get('v1/grupo-economico/' + codgrupoeconomico + '/top-produtos', {
        params: codpessoa,
      })
      return ret
    },
  },
})
