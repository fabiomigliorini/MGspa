import { defineStore } from 'pinia'
import { Notify } from 'quasar'
import { api } from 'src/services/api'
import { extrairErro } from 'src/utils/rhFormatters'

// Documentos com assinatura eletrônica (TASK-337, doc-11): os modelos e os documentos.

export const SITUACOES_DOCUMENTO = [
  { value: 'pendente', label: 'Pendente' },
  { value: 'concluido', label: 'Concluído' },
  { value: 'cancelado', label: 'Cancelado' },
]

export const COR_SITUACAO = { pendente: 'orange', concluido: 'green', cancelado: 'grey' }
export const ICONE_SITUACAO = { pendente: 'schedule', concluido: 'task_alt', cancelado: 'block' }
export const ROTULO_SITUACAO = {
  pendente: 'Pendente',
  concluido: 'Concluído',
  cancelado: 'Cancelado',
}

const notificaOk = (message) => Notify.create({ type: 'positive', color: 'green-5', message })
const notificaErro = (error, fallback) =>
  Notify.create({ type: 'negative', color: 'red-5', message: extrairErro(error, fallback) })

// Pedido com responseType blob: o erro também chega como Blob, e o extrairErro precisa do JSON.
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

export const documentoStore = defineStore('documento', {
  state: () => ({
    documentos: [],
    documento: null,
    filtro: {
      situacao: 'pendente',
      codfilial: null,
      coddocumentomodelo: null,
      codpessoa: null,
      de: null,
      ate: null,
    },
    modelos: [],
    modelo: null,
    campos: [],
    carregando: false,
    salvando: false,
  }),

  actions: {
    // --- DOCUMENTOS ---

    async carregarDocumentos() {
      this.carregando = true
      try {
        const ret = await api.get('v1/documento', { params: this.filtro })
        this.documentos = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os documentos')
      } finally {
        this.carregando = false
      }
    },

    async carregarDocumento(coddocumento) {
      try {
        const ret = await api.get('v1/documento/' + coddocumento)
        this.documento = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o documento')
      }
    },

    // O texto preenchido com o cadastro e o que falta, antes de emitir
    async previa(codfilial, coddocumentomodelo, codpessoa) {
      try {
        const ret = await api.get('v1/documento/previa', {
          params: { codfilial, coddocumentomodelo, codpessoa },
        })
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao montar a prévia')
        return null
      }
    },

    async emitir(dados) {
      if (this.salvando) return null
      this.salvando = true
      try {
        const ret = await api.post('v1/documento', dados)
        this.documento = ret.data.data
        notificaOk('Documento emitido')
        return this.documento
      } catch (error) {
        notificaErro(error, 'Erro ao emitir o documento')
        return null
      } finally {
        this.salvando = false
      }
    },

    async cancelar(coddocumento, motivo) {
      if (this.salvando) return false
      this.salvando = true
      try {
        const ret = await api.post('v1/documento/' + coddocumento + '/cancelamento', { motivo })
        this.documento = ret.data.data
        notificaOk('Documento cancelado')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao cancelar o documento')
        return false
      } finally {
        this.salvando = false
      }
    },

    // A filial assina, quando todos já assinaram e a assinatura dela não saiu na hora
    async concluir(coddocumento) {
      if (this.salvando) return
      this.salvando = true
      try {
        const ret = await api.post('v1/documento/' + coddocumento + '/conclusao')
        this.documento = ret.data.data
        notificaOk('Documento concluído')
      } catch (error) {
        notificaErro(error, 'Erro ao concluir o documento')
      } finally {
        this.salvando = false
      }
    },

    async abrirPdf(coddocumento) {
      try {
        const ret = await api.get('v1/documento/' + coddocumento + '/pdf', {
          responseType: 'blob',
          timeout: 60000,
        })
        const url = URL.createObjectURL(new Blob([ret.data], { type: 'application/pdf' }))
        window.open(url)
      } catch (error) {
        notificaErro(await lerErroBlob(error), 'Erro ao abrir o PDF')
      }
    },

    // --- MODELOS ---

    async carregarModelos(inativos = false) {
      try {
        const ret = await api.get('v1/documento-modelo', { params: { inativo: inativos ? 0 : 1 } })
        this.modelos = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os modelos')
      }
    },

    async carregarModelo(coddocumentomodelo) {
      try {
        const ret = await api.get('v1/documento-modelo/' + coddocumentomodelo)
        this.modelo = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o modelo')
      }
    },

    async carregarCampos() {
      if (this.campos.length) return
      try {
        const ret = await api.get('v1/documento/campos')
        this.campos = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os campos')
      }
    },

    async salvarModelo(coddocumentomodelo, dados) {
      if (this.salvando) return null
      this.salvando = true
      try {
        const ret = coddocumentomodelo
          ? await api.put('v1/documento-modelo/' + coddocumentomodelo, dados)
          : await api.post('v1/documento-modelo', dados)
        this.modelo = ret.data.data
        notificaOk('Modelo salvo')
        return this.modelo
      } catch (error) {
        notificaErro(error, 'Erro ao salvar o modelo')
        return null
      } finally {
        this.salvando = false
      }
    },

    async inativarModelo(coddocumentomodelo) {
      try {
        const ret = await api.post('v1/documento-modelo/' + coddocumentomodelo + '/inativo')
        this.modelo = ret.data.data
        notificaOk('Modelo inativado')
      } catch (error) {
        notificaErro(error, 'Erro ao inativar o modelo')
      }
    },

    async ativarModelo(coddocumentomodelo) {
      try {
        const ret = await api.delete('v1/documento-modelo/' + coddocumentomodelo + '/inativo')
        this.modelo = ret.data.data
        notificaOk('Modelo ativado')
      } catch (error) {
        notificaErro(error, 'Erro ao ativar o modelo')
      }
    },
  },
})
