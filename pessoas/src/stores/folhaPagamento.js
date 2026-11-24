import { defineStore } from 'pinia'
import { Notify } from 'quasar'
import { api } from 'src/services/api'
import { extrairErro } from 'src/utils/rhFormatters'
import { baixarArquivo } from '@components/baixarArquivo'

// Tipos do lote: os nomes que o escritório usa no holerite (tblfolhapagamento.tipo).
export const TIPOS_FOLHA = [
  { value: 1, label: 'Folha Mensal' },
  { value: 2, label: '13º 1ª parcela' },
  { value: 3, label: '13º 2ª parcela' },
  { value: 4, label: 'Férias' },
  { value: 5, label: 'Rescisão' },
]

const notificaOk = (message) => Notify.create({ type: 'positive', color: 'green-5', message })
const notificaErro = (error, fallback) =>
  Notify.create({ type: 'negative', color: 'red-5', message: extrairErro(error, fallback) })

// Pedido com responseType blob: o erro 422 também chega como Blob, e o
// extrairErro precisa do JSON.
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

// A tela conta com as duas listas sempre presentes.
const normalizarPdfs = (d) => ({
  ativos: Array.isArray(d?.ativos) ? d.ativos : [],
  inativos: Array.isArray(d?.inativos) ? d.inativos : [],
})

// Lote da folha de pagamento (TASK-291): lista, lote aberto no detalhe e os
// colaboradores da filial que o formulário usa.
export const folhaPagamentoStore = defineStore('folhaPagamento', {
  state: () => ({
    lotes: [],
    lote: null,
    filtro: {
      codfilial: null,
      tipo: null,
      ano: new Date().getFullYear(),
      inativo: 1,
    },
    colaboradores: [],
    codfilialColaboradores: null,
    salvando: false,
    // Folhas pagas por colaborador (card na tela da pessoa): { [codcolaborador]: [] }
    folhasDoColaborador: {},
    // PDFs guardados no lote aberto no detalhe; inativos = lixeira
    pdfs: { ativos: [], inativos: [] },
    enviandoPdf: false,
  }),

  actions: {
    async carregarLotes() {
      try {
        const ret = await api.get('v1/rh/folha-pagamento', { params: this.filtro })
        this.lotes = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os lotes da folha')
      }
    },

    async carregarLote(codfolhapagamento) {
      try {
        const ret = await api.get('v1/rh/folha-pagamento/' + codfolhapagamento)
        this.lote = ret.data.data
        return this.lote
      } catch (error) {
        this.lote = null
        notificaErro(error, 'Erro ao carregar o lote da folha')
        return null
      }
    },

    async carregarColaboradores(codfilial) {
      if (!codfilial) {
        this.colaboradores = []
        this.codfilialColaboradores = null
        return []
      }
      try {
        const ret = await api.get('v1/rh/folha-pagamento/colaboradores', {
          params: { codfilial },
        })
        this.colaboradores = ret.data.data
        this.codfilialColaboradores = codfilial
        return this.colaboradores
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os colaboradores da filial')
        return []
      }
    },

    // Grava o lote novo e gera o título. Devolve o lote, ou null se recusou.
    async criarLote(payload) {
      this.salvando = true
      try {
        const ret = await api.post('v1/rh/folha-pagamento', payload)
        this.lote = ret.data.data
        notificaOk('Lote gravado e título gerado')
        return this.lote
      } catch (error) {
        notificaErro(error, 'Erro ao gravar o lote')
        return null
      } finally {
        this.salvando = false
      }
    },

    async alterarLote(codfolhapagamento, payload) {
      this.salvando = true
      try {
        const ret = await api.put('v1/rh/folha-pagamento/' + codfolhapagamento, payload)
        this.lote = ret.data.data
        notificaOk('Lote alterado; o título acompanhou')
        return this.lote
      } catch (error) {
        notificaErro(error, 'Erro ao alterar o lote')
        return null
      } finally {
        this.salvando = false
      }
    },

    // Arquivo de importação da folha no BB (CPF;Valor).
    async baixarArquivoBb(codfolhapagamento) {
      try {
        const ret = await api.get('v1/rh/folha-pagamento/' + codfolhapagamento + '/arquivo-bb', {
          responseType: 'blob',
        })
        baixarArquivo(ret.data, 'folha-' + codfolhapagamento + '.csv', 'text/csv;charset=utf-8')
      } catch (error) {
        notificaErro(await lerErroBlob(error), 'Erro ao gerar o arquivo do BB')
      }
    },

    // Lê o PDF do escritório; devolve as linhas para a tela, ou null se recusou.
    async importarPdf(codfilial, arquivo) {
      const dados = new FormData()
      dados.append('codfilial', codfilial)
      dados.append('arquivo', arquivo)
      try {
        // Sem o multipart, o Content-Type json padrão da instância faz o axios
        // converter o FormData em JSON e o arquivo não chega.
        const ret = await api.post('v1/rh/folha-pagamento/importar-pdf', dados, {
          headers: { 'Content-Type': 'multipart/form-data' },
          timeout: 60000,
        })
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao ler o PDF')
        return null
      }
    },

    // Grava o código do escritório no cadastro do colaborador.
    async corrigirCodigo(codcolaborador, numerocontabilidade) {
      try {
        const ret = await api.post(
          'v1/rh/folha-pagamento/colaborador/' + codcolaborador + '/codigo',
          { numerocontabilidade },
        )
        const c = ret.data.data
        const i = this.colaboradores.findIndex((x) => x.codcolaborador === c.codcolaborador)
        if (i >= 0) this.colaboradores[i] = c
        notificaOk('Código gravado no cadastro do colaborador')
        return c
      } catch (error) {
        notificaErro(error, 'Erro ao gravar o código')
        return null
      }
    },

    async carregarDoColaborador(codcolaborador) {
      try {
        const ret = await api.get('v1/rh/folha-pagamento/colaborador/' + codcolaborador)
        this.folhasDoColaborador[codcolaborador] = ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar as folhas do colaborador')
      }
    },

    // --- PDFs guardados no lote ---

    async carregarPdfs(codfolhapagamento) {
      this.pdfs = normalizarPdfs()
      try {
        const ret = await api.get('v1/rh/folha-pagamento/' + codfolhapagamento + '/pdf')
        this.pdfs = normalizarPdfs(ret.data.data)
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os PDFs do lote')
      }
    },

    // Um pedido por PDF: o servidor aceita até 16 MB por arquivo e 20 MB por pedido.
    async adicionarPdfs(codfolhapagamento, arquivos) {
      this.enviandoPdf = true
      let enviados = 0
      try {
        for (const arquivo of arquivos) {
          const dados = new FormData()
          dados.append('arquivo', arquivo)
          try {
            const ret = await api.post(
              'v1/rh/folha-pagamento/' + codfolhapagamento + '/pdf',
              dados,
              {
                headers: { 'Content-Type': 'multipart/form-data' },
                timeout: 60000,
              },
            )
            this.pdfs = normalizarPdfs(ret.data.data)
            enviados++
          } catch (error) {
            notificaErro(error, 'Erro ao guardar ' + arquivo.name)
          }
        }
        if (enviados)
          notificaOk(enviados === 1 ? 'PDF guardado no lote' : enviados + ' PDFs guardados no lote')
      } finally {
        this.enviandoPdf = false
      }
    },

    async abrirPdf(codfolhapagamento, status, nome) {
      try {
        const ret = await api.get(
          'v1/rh/folha-pagamento/' + codfolhapagamento + '/pdf/' + status + '/' + nome,
          { responseType: 'blob', timeout: 60000 },
        )
        const url = URL.createObjectURL(new Blob([ret.data], { type: 'application/pdf' }))
        window.open(url)
      } catch (error) {
        notificaErro(await lerErroBlob(error), 'Erro ao abrir o PDF')
      }
    },

    async inativarPdf(codfolhapagamento, nome) {
      try {
        const ret = await api.post(
          'v1/rh/folha-pagamento/' + codfolhapagamento + '/pdf/' + nome + '/inativo',
        )
        this.pdfs = normalizarPdfs(ret.data.data)
        notificaOk('PDF na lixeira')
      } catch (error) {
        notificaErro(error, 'Erro ao mandar o PDF para a lixeira')
      }
    },

    async restaurarPdf(codfolhapagamento, nome) {
      try {
        const ret = await api.delete(
          'v1/rh/folha-pagamento/' + codfolhapagamento + '/pdf/' + nome + '/inativo',
        )
        this.pdfs = normalizarPdfs(ret.data.data)
        notificaOk('PDF restaurado')
      } catch (error) {
        notificaErro(error, 'Erro ao restaurar o PDF')
      }
    },

    async excluirPdf(codfolhapagamento, nome) {
      try {
        const ret = await api.delete('v1/rh/folha-pagamento/' + codfolhapagamento + '/pdf/' + nome)
        this.pdfs = normalizarPdfs(ret.data.data)
        notificaOk('PDF excluído de vez')
      } catch (error) {
        notificaErro(error, 'Erro ao excluir o PDF')
      }
    },

    async inativarLote(codfolhapagamento) {
      try {
        const ret = await api.post('v1/rh/folha-pagamento/' + codfolhapagamento + '/inativo')
        this.lote = ret.data.data
        notificaOk('Lote inativado e título estornado')
        return this.lote
      } catch (error) {
        notificaErro(error, 'Erro ao inativar o lote')
        return null
      }
    },
  },
})
