import { defineStore } from 'pinia'
import { formataTelefone } from '@components/formatters'
import { api } from 'src/services/api'

// Fila de senhas do xerox (TASK-323). O totem (só o dispositivo, o uuid vai no X-Pdv pelo
// interceptor, sem ninguém logado) e a tela da fila do atendente, no PDV do xerox: a fila é a do
// setor do dispositivo. O pedido pelo celular (TASK-324) chega na fila como senha, com o cliente,
// as opções e os arquivos.
// As respostas da fila chegam fora de ordem: a consulta de 5 em 5 s que saiu antes do Entregue
// pode voltar depois dele e redesenhar a senha entregue. Cada consulta leva um número, e só
// vale a resposta de uma consulta mais nova que a última aplicada.
let consultaFila = 0
let filaAplicada = 0

// a listagem de atendimentos: sem filtro padrão, todos, do mais novo para o mais antigo
const POR_PAGINA = 50
let consultaListagem = 0

const filtrosVazios = () => ({
  codsetor: null,
  codatendimentopedido: null,
  senha: null,
  situacao: null,
  fila: null,
  codusuario: null,
  cliente: null,
  de: null,
  ate: null,
})

// um nome por situação, o mesmo na listagem, no detalhe e no filtro
export const SITUACOES = [
  { value: 'fila', label: 'Na fila', cor: 'blue-grey-6', icone: 'hourglass_top' },
  { value: 'chamado', label: 'Em atendimento', cor: 'primary', icone: 'campaign' },
  { value: 'pronto', label: 'Pronto', cor: 'teal', icone: 'inventory_2' },
  { value: 'atendido', label: 'Entregue', cor: 'green-7', icone: 'done_all' },
  { value: 'cancelado', label: 'Cancelado', cor: 'red-5', icone: 'block' },
  { value: 'aberto', label: 'Fora da loja', cor: 'grey-6', icone: 'smartphone' },
]

export const FILAS = [
  { value: 'preferencial', label: 'Preferencial', cor: 'deep-purple', icone: 'accessible' },
  { value: 'rapido', label: 'Rápido', cor: 'teal', icone: 'bolt' },
  { value: 'normal', label: 'Normal', cor: 'primary', icone: 'person' },
  { value: 'retirada', label: 'Retirada', cor: 'orange-8', icone: 'shopping_bag' },
]

export const situacao = (valor) => SITUACOES.find((s) => s.value === valor) || SITUACOES[0]
export const fila = (valor) => FILAS.find((f) => f.value === valor) || FILAS[2]

// a bolinha de cada senha nos painéis: a fila, o WhatsApp ou o celular de quem está fora da loja
export const avatar = (s) => {
  if (s.pedido?.whatsapp) return { cor: 'green-7', icone: 'mdi-whatsapp' }
  if (s.pedido?.foradaloja) return { cor: 'grey-6', icone: 'smartphone' }
  const f = fila(s.fila)
  return { cor: f.cor, icone: f.icone }
}

// o cliente nas linhas da fila (TASK-333): "Maria · (65) 9-9988-7766", só o que tiver
export const cliente = (nome, celular) =>
  [nome, celular ? formataTelefone(celular) : null].filter(Boolean).join(' · ')

// as páginas do pedido nas linhas da fila (TASK-333), página × cópias: "12 P&B · 3 coloridas ·
// 2 em outros papéis" (A3, cartão, fotográfico); só os grupos que têm, vazio sem página
export const paginas = (impressoes) => {
  if (!impressoes) return ''
  const partes = []
  if (impressoes.pb) partes.push(`${impressoes.pb} P&B`)
  if (impressoes.cor) {
    partes.push(impressoes.cor === 1 ? '1 colorida' : `${impressoes.cor} coloridas`)
  }
  if (impressoes.outros) {
    partes.push(
      impressoes.outros === 1 ? '1 em outro papel' : `${impressoes.outros} em outros papéis`,
    )
  }
  return partes.join(' · ')
}

export const atendimentoStore = defineStore('atendimento', {
  state: () => ({
    // o totem
    totem: null,
    emitindo: false,

    // a tela da fila
    fila: null,
    carregando: false,
    salvando: false,

    // a listagem e o detalhe
    filtros: filtrosVazios(),
    atendimentos: [],
    carregandoListagem: false,
    detalhe: null,
    carregandoDetalhe: false,
  }),

  getters: {
    params: (state) =>
      Object.fromEntries(
        Object.entries(state.filtros).filter(([, valor]) => valor !== null && valor !== ''),
      ),
    filtrosAtivos() {
      return Object.keys(this.params).length
    },

    // onde o atendimento está na fila deste PDV: { grupo, item }, com o grupo eu, outros, fila,
    // foradaloja ou prontos; null quando não está (entregue, cancelado, de outro setor). A senha
    // se acha pelo código; o pedido, pelo dele (o adiantado já virou senha em Eu atendo).
    naFila(state) {
      return (codatendimentosenha, codatendimentopedido) => {
        const f = state.fila
        if (!f) return null
        const grupos = { eu: f.eu, outros: f.outros, fila: f.fila, prontos: f.prontos }
        for (const [grupo, lista] of Object.entries(grupos)) {
          const item = lista.find((i) =>
            codatendimentosenha
              ? i.codatendimentosenha === codatendimentosenha
              : i.pedido?.codatendimentopedido === codatendimentopedido,
          )
          if (item) return { grupo: item.tipo === 'pedido' ? 'foradaloja' : grupo, item }
        }
        return null
      }
    },

    // o que a tela da fila abre sem clique: o meu mais antigo e, sem nenhum meu, a próxima
    padrao(state) {
      const f = state.fila
      if (!f) return null
      if (f.eu.length) return f.eu[0].codatendimentosenha
      return f.fila.find((i) => i.tipo === 'senha')?.codatendimentosenha || null
    },
  },

  actions: {
    // ------------------------------------------------------------------ Totem

    async carregarTotem() {
      const { data } = await api.get('v1/atendimento/totem')
      this.totem = data.data
      return this.totem
    },

    // { senha, fila, descricao, emissao, url, impressao, erroimpressao }. A retirada pode sair
    // ligada ao serviço pronto que o cliente achou pelo final do celular (TASK-331)
    async emitir(fila, codatendimentosenhaorigem = null) {
      this.emitindo = true
      try {
        const { data } = await api.post('v1/atendimento/totem/senha', {
          fila,
          codatendimentosenhaorigem,
        })
        return data.data
      } finally {
        this.emitindo = false
      }
    },

    // o "Vim buscar": os serviços prontos pelos 4 últimos números do celular.
    // [{ codatendimentosenha, nome, valor }]
    async prontosPeloCelular(celular) {
      const { data } = await api.get('v1/atendimento/totem/prontos', { params: { celular } })
      return data.data
    },

    // ------------------------------------------------------------------ Fila

    aplicarFila(n, fila) {
      if (n > filaAplicada) {
        filaAplicada = n
        this.fila = fila
      }
    },

    async carregarFila() {
      this.carregando = true
      const n = ++consultaFila
      try {
        const { data } = await api.get('v1/atendimento/fila')
        this.aplicarFila(n, data.data)
        return this.fila
      } finally {
        this.carregando = false
      }
    },

    // um botão do atendente: a resposta é a fila inteira, já com a mudança
    async acao(metodo, url, corpo = undefined) {
      this.salvando = true
      const n = ++consultaFila
      try {
        const { data } = await api[metodo](url, corpo)
        this.aplicarFila(n, data.data)
        return data
      } finally {
        this.salvando = false
      }
    },

    // o Atender da senha da Fila
    chamar(codatendimentosenha) {
      return this.acao('post', `v1/atendimento/senha/${codatendimentosenha}/chamada`)
    },

    // o "Devolver à fila": desfaz a chamada, no mesmo lugar da fila
    desfazerChamada(codatendimentosenha) {
      return this.acao('delete', `v1/atendimento/senha/${codatendimentosenha}/chamada`)
    },

    // o "Não veio": volta para a fila, com a espera contando de agora
    devolver(codatendimentosenha) {
      return this.acao('post', `v1/atendimento/senha/${codatendimentosenha}/retorno`)
    },

    assumir(codatendimentosenha) {
      return this.acao('post', `v1/atendimento/senha/${codatendimentosenha}/assumida`)
    },

    aprontar(codatendimentosenha) {
      return this.acao('post', `v1/atendimento/senha/${codatendimentosenha}/pronta`)
    },

    // o Pronto clicado errado: volta para o Eu atendo de quem desfez
    desfazerPronto(codatendimentosenha) {
      return this.acao('delete', `v1/atendimento/senha/${codatendimentosenha}/pronta`)
    },

    atender(codatendimentosenha) {
      return this.acao('post', `v1/atendimento/senha/${codatendimentosenha}/atendida`)
    },

    cancelarSenha(codatendimentosenha) {
      return this.acao('post', `v1/atendimento/senha/${codatendimentosenha}/cancelada`)
    },

    // devolve o card do negócio: [{ codatendimentosenha, senha, codatendimentopedido, nome, ... }].
    // O codnegocioorigem é o do Duplicar: a cópia de um negócio que já é da senha entra junto
    async ligarNegocio(codatendimentosenha, codnegocio, codnegocioorigem = null) {
      const n = ++consultaFila
      const { data } = await api.put(`v1/atendimento/senha/${codatendimentosenha}/negocio`, {
        codnegocio,
        codnegocioorigem,
      })
      this.aplicarFila(n, data.data)
      return data.negocio
    },

    // o "Veio buscar" da senha de retirada: o serviço pronto que o cliente veio buscar (TASK-331)
    ligarOrigem(codatendimentosenha, codatendimentosenhaorigem) {
      return this.acao('put', `v1/atendimento/senha/${codatendimentosenha}/origem`, {
        codatendimentosenhaorigem,
      })
    },

    // a senha pelo WhatsApp: { senha, nome, celular, url }
    async whatsapp(dados) {
      this.salvando = true
      const n = ++consultaFila
      try {
        const { data } = await api.post('v1/atendimento/whatsapp', dados)
        this.aplicarFila(n, data.fila)
        return data.data
      } finally {
        this.salvando = false
      }
    },

    // ------------------------------------------------------------------ O pedido no balcão (TASK-330)

    // o "Atender sem senha": a senha normal já em atendimento, sem papel; o nome, o celular, o
    // CPF/CNPJ e a observação são opcionais. { codatendimentosenha, senha }
    async atenderSemSenha(dados) {
      this.salvando = true
      const n = ++consultaFila
      try {
        const { data } = await api.post('v1/atendimento/balcao', dados)
        this.aplicarFila(n, data.fila)
        return data.data
      } finally {
        this.salvando = false
      }
    },

    // o card do cliente: o nome, o celular, o CPF/CNPJ e a observação do atendimento. Devolve o
    // detalhe da senha
    async alterarCliente(codatendimentosenha, dados) {
      this.salvando = true
      try {
        const { data } = await api.put(`v1/atendimento/senha/${codatendimentosenha}/cliente`, dados)
        this.detalhe = data.data
        return this.detalhe
      } finally {
        this.salvando = false
      }
    },

    // o endereço da aba nova do Alterar pedido: o app Atendimento, com a chave da senha (4 horas)
    async enderecoDoPedido(codatendimentosenha) {
      const { data } = await api.post(`v1/atendimento/senha/${codatendimentosenha}/balcao`)
      return data.data.url
    },

    // ------------------------------------------------------------------ Pedido pelo celular

    // o QR da tela do totem (TASK-324): o link da loja com o código que troca a cada minuto
    async carregarQrTotem() {
      const { data } = await api.get('v1/atendimento/totem/qr')
      return data.data.url
    },

    cancelarPedido(codatendimentopedido) {
      return this.acao('post', `v1/atendimento/pedido/${codatendimentopedido}/cancelamento`)
    },

    // o atendente pega o pedido de quem ainda não chegou
    adiantar(codatendimentopedido) {
      return this.acao('post', `v1/atendimento/pedido/${codatendimentopedido}/adiantado`)
    },

    // ------------------------------------------------------------------ Listagem e detalhe

    // Devolve se tem mais página. Resposta atrasada de um filtro antigo é descartada.
    async carregarListagem(pagina = 1) {
      const id = ++consultaListagem
      this.carregandoListagem = true
      try {
        const { data } = await api.get('v1/atendimento/listagem', {
          params: { ...this.params, page: pagina },
        })
        if (id !== consultaListagem) return false
        this.atendimentos = pagina === 1 ? data : this.atendimentos.concat(data)
        return data.length === POR_PAGINA
      } finally {
        if (id === consultaListagem) this.carregandoListagem = false
      }
    },

    limparFiltros() {
      this.filtros = filtrosVazios()
    },

    // tipo = 'senha' ou 'pedido' (o pedido que nunca ganhou senha)
    async carregarDetalhe(tipo, codigo) {
      this.carregandoDetalhe = true
      try {
        const { data } = await api.get(`v1/atendimento/${tipo}/${codigo}`)
        this.detalhe = data.data
        return this.detalhe
      } finally {
        this.carregandoDetalhe = false
      }
    },

    async acaoDetalhe(metodo, url) {
      this.salvando = true
      try {
        const { data } = await api[metodo](url)
        this.detalhe = data.data
        return this.detalhe
      } finally {
        this.salvando = false
      }
    },

    // a entregue volta para "Eu atendo" de quem reabriu
    reabrir(codatendimentosenha) {
      return this.acaoDetalhe('delete', `v1/atendimento/senha/${codatendimentosenha}/atendida`)
    },

    descancelarSenha(codatendimentosenha) {
      return this.acaoDetalhe('delete', `v1/atendimento/senha/${codatendimentosenha}/cancelada`)
    },

    descancelarPedido(codatendimentopedido) {
      return this.acaoDetalhe(
        'delete',
        `v1/atendimento/pedido/${codatendimentopedido}/cancelamento`,
      )
    },

    // o que vai no negócio: { itens: [{ barras, quantidade, ... }], codpessoa, cnpj, nome, erro }
    async negocioDoPedido(codatendimentopedido) {
      const { data } = await api.get(`v1/atendimento/pedido/${codatendimentopedido}/negocio`)
      return data.data
    },
  },
})
