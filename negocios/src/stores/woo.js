import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { Notify } from 'quasar'
import { formataData } from '@components/formatters'
import { hoje, somaDias } from '@components/utils/datas'
import { temMais } from '@components/utils/paginacao'
import { unionBy, orderBy } from 'lodash'
import { negocioStore } from './negocio'
import { sincronizacaoStore } from './sincronizacao'
const sNegocio = negocioStore()
const sSinc = sincronizacaoStore()

// a busca em andamento: a rolagem espera por ela em vez de pedir junto
let emVoo = null
// a última busca pedida: a resposta de um filtro que já mudou é descartada
let pedidoBusca = 0

export const wooStore = defineStore('woo', {
  persist: false,

  state: () => ({
    opcoes: {
      status: [
        // {
        //   ordem: 1,
        //   label: "Cliente Ainda Comprando",
        //   value: "checkout-draft",
        //   cor: "bg-grey",
        // },
        {
          ordem: 2,
          label: 'Aguardando Cliente Pagar',
          value: 'pending',
          cor: 'bg-purple',
        },
        {
          ordem: 3,
          label: 'Aguardando Confirmação Pagamento',
          value: 'on-hold',
          cor: 'bg-orange',
        },
        {
          ordem: 4,
          label: 'Em Separação',
          value: 'processing',
          cor: 'bg-orange',
        },
        {
          ordem: 5,
          label: 'Concluído',
          value: 'completed',
          cor: 'bg-secondary',
        },
        {
          ordem: 6,
          label: 'Cancelado',
          value: 'cancelled',
          cor: 'bg-negative',
        },
        {
          ordem: 7,
          label: 'Reembolsado',
          value: 'refunded',
          cor: 'bg-negative',
        },
        { ordem: 8, label: 'Falha', value: 'failed', cor: 'bg-negative' },
      ],
    },
    filtro: {},
    pedidos: [],
    pedido: {},
    orcamentos: [],
    pagina: 0,
    temMais: false,
  }),

  getters: {},

  actions: {
    pedidosPorIdDesc() {
      return orderBy(this.pedidos, ['id'], ['desc'])
    },

    colunasKanban() {
      const ret = this.opcoes.status
      return orderBy(ret, ['ordem'], ['asc'])
    },

    async refreshPedido() {
      // atualiza pedido aberto no modal; fora da lista (mudou o filtro), fica como estava
      const atual = this.pedidos.find((p) => p.codwoopedido == this.pedido?.codwoopedido)
      if (!atual) {
        return true
      }
      this.pedido = atual

      // atualiza dados do pedido se estiver
      // vinculado com o negocio aberto
      if (sNegocio.negocio) {
        if (sNegocio.negocio.WooPedidoS) {
          const i = sNegocio.negocio.WooPedidoS.findIndex(
            (p) => p.codwoopedido == this.pedido.codwoopedido,
          )
          if (i > -1) {
            await sNegocio.recarregarDaApi(sNegocio.negocio.codnegocio)
          }
        }
      }
    },

    statusLabel(value) {
      const item = this.opcoes.status.find((i) => i.value == value)
      return item.label
    },

    statusColor(value) {
      const item = this.opcoes.status.find((i) => i.value == value)
      return item.cor
    },

    async inicializaFiltro() {
      if (Object.keys(this.filtro).length > 0) {
        return
      }
      const filtro = {
        id: null,
        nome: null,
        status: [],
        criacaowoo_de: formataData(somaDias(hoje(), -7)),
        criacaowoo_ate: formataData(hoje()),
        valortotal_de: null,
        valortotal_ate: null,
      }
      if (sSinc.pdv.codpdv) {
        filtro.codpdv = sSinc.pdv.codpdv
      }
      this.filtro = filtro
      await this.getPedidos()
    },

    getPedidos() {
      emVoo = this.buscarPedidos(1)
      return emVoo
    },

    // chamado pela rolagem; devolve se ainda tem mais depois desta
    async carregarMais() {
      if (emVoo) {
        await emVoo
      }
      if (this.temMais) {
        emVoo = this.buscarPedidos(this.pagina + 1)
        await emVoo
      }
      return this.temMais
    },

    async buscarPedidos(pagina) {
      const id = ++pedidoBusca
      try {
        const { data } = await api.get('/v1/woo/pedido', {
          params: { ...this.filtro, page: pagina },
        })
        if (id !== pedidoBusca) {
          return false
        }
        this.pedidos = pagina == 1 ? data.data : unionBy(data.data, this.pedidos, 'codwoopedido')
        this.pagina = pagina
        this.temMais = temMais(data)
        this.refreshPedido()
        return true
      } catch (error) {
        if (id !== pedidoBusca) {
          return false
        }
        console.log(error)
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
        // para de paginar: senão o infinite scroll pede de novo na hora, sem parar
        this.temMais = false
        return false
      }
    },

    async getPedidosPainel() {
      try {
        const { data } = await api.get('/v1/woo/pedido/painel')
        this.pedidos = unionBy(data.data, this.pedidos, 'codwoopedido')
        this.refreshPedido()
        return data.data.length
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

    async reprocessarPedido(id) {
      try {
        const { data } = await api.post('/v1/woo/pedido/' + id + '/reprocessar')
        this.pedidos = unionBy([data.data], this.pedidos, 'codwoopedido')
        this.refreshPedido()
        return true
      } catch (error) {
        console.log(error)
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

    async buscarNovos() {
      try {
        const { data } = await api.post('/v1/woo/pedido/buscar-novos')
        this.pedidos = unionBy(data.data, this.pedidos, 'codwoopedido')
        this.refreshPedido()
        return data.data.length
      } catch (error) {
        console.log(error)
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

    async buscarPorAlteracao() {
      try {
        const { data } = await api.post('/v1/woo/pedido/buscar-por-alteracao')
        this.pedidos = unionBy(data.data, this.pedidos, 'codwoopedido')
        this.refreshPedido()
        return data.data.length
      } catch (error) {
        console.log(error)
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

    async alterarStatus(id, status) {
      try {
        const { data } = await api.put('/v1/woo/pedido/' + id + '/status', {
          status,
        })
        this.pedidos = unionBy([data.data], this.pedidos, 'codwoopedido')
        this.refreshPedido()
        return true
      } catch (error) {
        console.log(error)
        var message = error?.response?.data?.message
        if (!message) {
          message = error?.message
        }
        Notify.create({
          type: 'negative',
          message: message,
          timeout: 3000,
          actions: [{ icon: 'close', color: 'white' }],
        })
        return false
      }
    },
  },
})
