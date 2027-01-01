import { hoje, somaDias } from '@components/utils/datas'
import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'
import { Notify } from 'quasar'
import { negocioStore } from './negocio'
import { sincronizacaoStore } from './sincronizacao'

const sNegocio = negocioStore()
const sSinc = sincronizacaoStore()

// a busca em andamento: a rolagem espera por ela em vez de pedir junto
let emVoo = null
// a última busca pedida: a resposta de um filtro que já mudou é descartada
let pedido = 0

export const listagemStore = defineStore('listagem', {
  persist: false,

  state: () => ({
    opcoes: {
      // à vista/à prazo como no MGsis (valoravista/valoraprazo), m<meio> do
      // pagamento, c<condição> da parcela
      forma: [
        { label: 'À Vista', value: 'avista' },
        { label: 'À Prazo', value: 'aprazo' },
        { label: 'Dinheiro', value: 'm1' },
        { label: 'Cartão Crédito', value: 'm3' },
        { label: 'Cartão Débito', value: 'm4' },
        { label: 'PIX QR Code', value: 'm17' },
        { label: 'Cheque', value: 'm2' },
        { label: 'Vale Compras', value: 'm12' },
        { label: 'Outros', value: 'm99' },
        { label: 'PIX Chave', value: 'cX' },
        { label: 'Entrega', value: 'cE' },
        { label: 'Fechamento', value: 'cF' },
        { label: 'Crediário', value: 'cP' },
        { label: 'Boleto', value: 'cB' },
        { label: 'Vale da Devolução', value: 'cV' },
      ],
      integracao: ['Manual', 'Integrado'],
      codnegociostatus: [
        {
          label: 'Aberto',
          value: 1,
        },
        {
          label: 'Fechado',
          value: 2,
        },
        {
          label: 'Cancelado',
          value: 3,
        },
        // venda fechada que o gerente reabriu e ainda não fechou de novo
        {
          label: 'Reaberto',
          value: 'R',
        },
      ],
    },
    filtro: {},
    negocios: [],
    carregando: false,
    orcamentos: [],
    temMais: false,
  }),

  getters: {
    filtrosAtivos: (state) =>
      Object.values(state.filtro).filter((valor) =>
        Array.isArray(valor) ? valor.length > 0 : valor !== null && valor !== '',
      ).length,
  },

  actions: {
    limparFiltros() {
      this.filtro = Object.fromEntries(
        Object.entries(this.filtro).map(([chave, valor]) => [
          chave,
          Array.isArray(valor) ? [] : null,
        ]),
      )
    },

    async inicializaFiltro() {
      if (Object.keys(this.filtro).length > 0) {
        return
      }
      const filtro = {
        codnegocio: null,
        lancamento_de: `${somaDias(hoje(), -7)} 00:00`,
        lancamento_ate: `${hoje()} 23:59:59`,
        codestoquelocal: sNegocio.padrao.codestoquelocal,
        codusuario: null,
        codnegociostatus: null,
        // codnaturezaoperacao: sNegocio.padrao.codnaturezaoperacao,
        codnaturezaoperacao: null,
        codpessoa: null,
        codpessoavendedor: null,
        codpessoatransportador: null,
        coddispositivo: null,
        coddispositivoperfil: null,
        codmaquineta: null,
        integracao: [],
        forma: [],
        valor_de: null,
        valor_ate: null,
      }
      // os negócios deste dispositivo, de todos os perfis dele
      if (sSinc.pdv.coddispositivo) {
        filtro.coddispositivo = sSinc.pdv.coddispositivo
      }
      // a ListagemPage observa o filtro e busca; buscar aqui também pedia 2 vezes
      this.filtro = filtro
    },

    getNegocios() {
      emVoo = this.buscar(true)
      return emVoo
    },

    // chamado pela rolagem; devolve se ainda tem mais depois desta
    async carregarMais() {
      if (emVoo) {
        await emVoo
      }
      if (this.temMais) {
        emVoo = this.buscar(false)
        await emVoo
      }
      return this.temMais
    },

    async buscar(doInicio) {
      const id = ++pedido
      this.carregando = true
      try {
        const params = { ...this.filtro }
        // continua do último negócio mostrado, e não do número da página: venda nova durante a
        // rolagem empurraria a página e repetiria negócio
        const ultimo = doInicio ? null : this.negocios[this.negocios.length - 1]
        if (ultimo) {
          params.apos_lancamento = ultimo.lancamento
          params.apos_codnegocio = ultimo.codnegocio
        }
        const { data } = await api.get('/v1/pdv/negocio', { params })
        if (id !== pedido) {
          return
        }
        this.negocios = doInicio ? data.data : this.negocios.concat(data.data)
        this.temMais = temMais(data)
      } catch (error) {
        if (id !== pedido) {
          return
        }
        var message = error?.response?.data?.message
        if (!message) {
          message = error?.message
        }
        Notify.create({
          type: 'negative',
          message: message,
          timeout: 3000, // 3 segundos
          actions: [{ icon: 'close', color: 'white' }],
        })
        // para de paginar: senão o infinite scroll pede de novo na hora, sem
        // parar. Mudar um filtro chama o getNegocios, que recomeça do início
        this.temMais = false
      } finally {
        if (id === pedido) {
          this.carregando = false
        }
      }
    },

    async getOrcamentos(uuid) {
      try {
        const { data } = await api.get('/v1/pdv/orcamento', {
          params: {
            uuid: uuid,
          },
        })
        this.orcamentos = data.data
      } catch (error) {
        var message = error?.response?.data?.message
        if (!message) {
          message = error?.message
        }
        Notify.create({
          type: 'negative',
          message: message,
          timeout: 3000, // 3 segundos
          actions: [{ icon: 'close', color: 'white' }],
        })
        return false
      }
    },
  },
})
