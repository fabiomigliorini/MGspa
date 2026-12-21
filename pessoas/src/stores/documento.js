import { defineStore } from 'pinia'
import { copyToClipboard, Notify } from 'quasar'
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

// A mensagem com o link de assinar, para colar no WhatsApp: no detalhe, no card e na lista
export const copiarMensagemAssinatura = (nome, titulo, link) => {
  const texto =
    'Olá, ' +
    nome.split(' ')[0] +
    '! Segue o documento "' +
    titulo +
    '" para você ler e assinar pelo celular:\n' +
    link
  copyToClipboard(texto).then(() => notificaOk('Mensagem copiada. Cole no WhatsApp.'))
}

// À mão, o papel assinado sai como foi anexado (foto ou PDF)
const EXTENSAO = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }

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
    integracoes: [],
    acordos: [],
    filtroAcordo: { situacao: null, codfilial: null },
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

    // O PDF; à mão e concluído, o papel assinado como foi anexado (foto ou PDF)
    async abrirPdf(coddocumento) {
      try {
        const ret = await api.get('v1/documento/' + coddocumento + '/pdf', {
          responseType: 'blob',
          timeout: 60000,
        })
        const tipo = ret.headers['content-type'] || 'application/pdf'
        const url = URL.createObjectURL(new Blob([ret.data], { type: tipo }))
        window.open(url)
      } catch (error) {
        notificaErro(await lerErroBlob(error), 'Erro ao abrir o PDF')
      }
    },

    // À mão: o RH anexa o papel assinado e digitalizado, e o documento conclui
    // no termo de adesão, rosto = { assinatura, modelo } da foto impressa, que vira o rosto
    async anexarPapel(coddocumento, arquivo, rosto = null) {
      if (this.salvando) return false
      this.salvando = true
      try {
        const dados = new FormData()
        dados.append('arquivo', arquivo)
        if (rosto) dados.append('rosto', JSON.stringify(rosto))
        const ret = await api.post('v1/documento/' + coddocumento + '/papel', dados, {
          headers: { 'Content-Type': 'multipart/form-data' },
          timeout: 60000,
        })
        this.documento = ret.data.data
        notificaOk('Papel assinado anexado')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao anexar o papel assinado')
        return false
      } finally {
        this.salvando = false
      }
    },

    // --- NA TELA DA PESSOA ---

    // Os documentos que a pessoa assina, de qualquer situação, e a idade dela (o alerta do menor)
    async documentosDaPessoa(codpessoa) {
      try {
        const ret = await api.get('v1/documento', { params: { codpessoa } })
        return {
          documentos: ret.data.data,
          idade: ret.data.idade ?? null,
          foto: ret.data.foto ?? null,
        }
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os documentos')
        return null
      }
    },

    // O termo de adesão, com o modelo das integrações e a foto principal, que a tela conferiu
    async emitirTermo(codpessoa, codpessoamidia) {
      if (this.salvando) return null
      this.salvando = true
      try {
        const ret = await api.post('v1/documento/termo-adesao', { codpessoa, codpessoamidia })
        this.documento = ret.data.data
        notificaOk('Termo de adesão emitido')
        return this.documento
      } catch (error) {
        notificaErro(error, 'Erro ao emitir o termo de adesão')
        return null
      } finally {
        this.salvando = false
      }
    },

    // A autorização do responsável legal, para a pessoa menor de idade
    async emitirAutorizacao(codpessoa) {
      if (this.salvando) return null
      this.salvando = true
      try {
        const ret = await api.post('v1/documento/autorizacao-responsavel', { codpessoa })
        this.documento = ret.data.data
        notificaOk('Autorização do responsável emitida')
        return this.documento
      } catch (error) {
        notificaErro(error, 'Erro ao emitir a autorização do responsável')
        return null
      } finally {
        this.salvando = false
      }
    },

    // Um documento sem mexer no que a tela de detalhe mostra: o QR code do card e da lista
    async buscarDocumento(coddocumento) {
      try {
        const ret = await api.get('v1/documento/' + coddocumento)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o documento')
        return null
      }
    },

    // --- ACORDO 5X2 ---

    // Os CLT que batem ponto, com a situação do acordo de cada um
    async carregarAcordos() {
      this.carregando = true
      try {
        const ret = await api.get('v1/documento/acordo-5x2', { params: this.filtroAcordo })
        this.acordos = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os acordos')
      } finally {
        this.carregando = false
      }
    },

    // O acordo de um colaborador, para o card dele
    async acordoDoColaborador(codcolaborador) {
      try {
        const ret = await api.get('v1/documento/acordo-5x2/' + codcolaborador)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o acordo 5x2')
        return null
      }
    },

    // Emite para cada um; o que não pode volta com o erro e não segura os outros
    async emitirAcordos(codcolaboradores) {
      if (this.salvando) return null
      this.salvando = true
      try {
        const ret = await api.post(
          'v1/documento/acordo-5x2',
          { codcolaborador: codcolaboradores },
          { timeout: 120000 },
        )
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao emitir o acordo 5x2')
        return null
      } finally {
        this.salvando = false
      }
    },

    // --- MEUS DOCUMENTOS ---

    // Os documentos em que a pessoa do usuário logado assina
    async meusDocumentos() {
      try {
        const ret = await api.get('v1/documento/meus')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os seus documentos')
        return null
      }
    },

    async baixarMeuPdf(documento) {
      try {
        const ret = await api.get('v1/documento/meus/' + documento.coddocumento + '/pdf', {
          responseType: 'blob',
          timeout: 60000,
        })
        const tipo = ret.headers['content-type'] || 'application/pdf'
        const a = document.createElement('a')
        a.href = URL.createObjectURL(new Blob([ret.data], { type: tipo }))
        a.download =
          documento.titulo + ' ' + documento.coddocumento + '.' + (EXTENSAO[tipo] || 'pdf')
        a.click()
        URL.revokeObjectURL(a.href)
      } catch (error) {
        notificaErro(await lerErroBlob(error), 'Erro ao baixar o documento')
      }
    },

    // --- INTEGRAÇÕES ---

    async carregarIntegracoes() {
      try {
        const ret = await api.get('v1/documento-integracao')
        this.integracoes = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar as integrações')
      }
    },

    async salvarIntegracao(integracao, coddocumentomodelo) {
      if (this.salvando) return false
      this.salvando = true
      try {
        const ret = await api.put('v1/documento-integracao/' + integracao, { coddocumentomodelo })
        this.integracoes = ret.data.data
        notificaOk('Integração salva')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao salvar a integração')
        return false
      } finally {
        this.salvando = false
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
