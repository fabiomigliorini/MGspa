import { defineStore } from 'pinia'
import { Notify } from 'quasar'
import { api } from 'src/services/api'

import { notifyError } from '@components/notify'
import { temMais } from '@components/utils/paginacao'

// a última busca pedida: resposta de uma anterior é descartada
let ultimoPedido = 0

// Ponto pelo aparelho da loja, o REP-P (TASK-313): as ocorrências da batida com senha que o
// RH confere, os comprovantes do próprio colaborador e o AFD. Cada ação devolve o que o
// servidor respondeu, ou null quando ele recusou (a mensagem já foi mostrada).

const notificaOk = (message) => Notify.create({ type: 'positive', color: 'green-5', message })
const notificaErro = (error, fallback) => notifyError(error, fallback)

// Pedido com responseType blob: o erro também chega como Blob, e o extrairErro precisa do JSON
const lerErroBlob = async (error) => {
  const data = error.response?.data
  if (data instanceof Blob) {
    try {
      error.response.data = JSON.parse(await data.text())
    } catch {
      // não era JSON: fica o fallback
    }
  }
  return error
}

export const pontoAparelhoStore = defineStore('pontoAparelho', {
  state: () => ({
    ocorrencias: [],
    // onde a última página parou (o meta.proxima da resposta): a seguinte começa dali, e não de um
    // número de página, que pularia uma ocorrência para cada uma conferida na lista
    proxima: null,
    // se a rolagem ainda tem o que buscar
    temMaisOcorrencias: false,
    filtro: { situacao: 'pendente', codfilial: null },
    carregando: false,
    salvando: false,
    baixando: false,
  }),

  actions: {
    // proxima: a página seguinte da rolagem; sem ela, a lista do começo
    async listarOcorrencias(proxima = false) {
      const pedido = ++ultimoPedido
      const depois = proxima ? this.proxima : null
      if (!proxima) this.temMaisOcorrencias = false
      this.carregando = true
      try {
        const ret = await api.get('v1/ponto/ocorrencia', { params: { ...this.filtro, depois } })
        // resposta de um filtro que já mudou não entra na lista
        if (pedido !== ultimoPedido) return null
        // em "todas", a conferida na tela muda de lugar na ordem e pode vir de novo mais adiante
        const jaVeio = new Set(proxima ? this.ocorrencias.map((o) => o.codocorrencia) : [])
        this.ocorrencias = proxima
          ? [...this.ocorrencias, ...ret.data.data.filter((o) => !jaVeio.has(o.codocorrencia))]
          : ret.data.data
        this.proxima = ret.data.meta.proxima
        this.temMaisOcorrencias = temMais(ret.data)
        return ret.data
      } catch (error) {
        if (pedido !== ultimoPedido) return null
        this.temMaisOcorrencias = false
        notificaErro(error, 'Erro ao carregar as ocorrências do ponto')
        return null
      } finally {
        if (pedido === ultimoPedido) this.carregando = false
      }
    },

    trocar(oc) {
      const i = this.ocorrencias.findIndex((o) => o.codocorrencia === oc.codocorrencia)
      if (i >= 0) this.ocorrencias.splice(i, 1, oc)
    },

    async conferir(codocorrencia, observacao) {
      this.salvando = true
      try {
        const ret = await api.post(`v1/ponto/ocorrencia/${codocorrencia}/conferencia`, {
          observacao,
        })
        this.trocar(ret.data.data)
        notificaOk('Ocorrência conferida')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao conferir a ocorrência')
        return null
      } finally {
        this.salvando = false
      }
    },

    async reabrir(codocorrencia, justificativa) {
      this.salvando = true
      try {
        const ret = await api.delete(`v1/ponto/ocorrencia/${codocorrencia}/conferencia`, {
          data: { justificativa },
        })
        this.trocar(ret.data.data)
        notificaOk('Ocorrência reaberta')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao reabrir a ocorrência')
        return null
      } finally {
        this.salvando = false
      }
    },

    // as batidas do aparelho do próprio colaborador nos últimos dias (Meu Painel)
    async meusComprovantes() {
      try {
        const ret = await api.get('v1/ponto/meu/comprovante')
        return ret.data.data
      } catch {
        return []
      }
    },

    // O AFD do REP-P da filial no período: um zip com o arquivo e a assinatura .p7s
    async baixarAfd(codfilial, inicio, fim) {
      this.baixando = true
      try {
        const ret = await api.get(`v1/ponto/afd/${codfilial}`, {
          params: { inicio, fim },
          responseType: 'blob',
          timeout: 120000,
        })
        const nome =
          /filename="?([^";]+)"?/.exec(ret.headers['content-disposition'] || '')?.[1] ||
          `AFD-${codfilial}.zip`
        const url = URL.createObjectURL(ret.data)
        const a = document.createElement('a')
        a.href = url
        a.download = nome
        a.click()
        URL.revokeObjectURL(url)
        return true
      } catch (error) {
        notificaErro(await lerErroBlob(error), 'Erro ao gerar o AFD')
        return null
      } finally {
        this.baixando = false
      }
    },
  },
})
