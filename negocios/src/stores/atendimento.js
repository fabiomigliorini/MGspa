import { defineStore } from 'pinia'
import { formataTelefone } from '@components/formatters'
import { api } from 'src/services/api'

// Fila de senhas do xerox (TASK-323). O totem (só o dispositivo, o uuid vai no X-Pdv pelo
// interceptor, sem ninguém logado) e a tela da fila do atendente, no PDV do xerox: a fila é a do
// setor do dispositivo. O pedido pelo celular (TASK-324) chega na fila com o cliente, as opções e
// os arquivos. A senha e o pedido são o mesmo atendimento (TASK-343): o de quem ainda está fora
// da loja não tem senha.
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
  codatendimento: null,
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
    // foradaloja ou prontos; null quando não está (entregue, cancelado, de outro setor). O de
    // quem está fora da loja não tem senha (o adiantado já tem, em Eu atendo).
    naFila(state) {
      return (codatendimento) => {
        const f = state.fila
        if (!f) return null
        const grupos = { eu: f.eu, outros: f.outros, fila: f.fila, prontos: f.prontos }
        for (const [grupo, lista] of Object.entries(grupos)) {
          const item = lista.find((i) => i.codatendimento === codatendimento)
          if (item) return { grupo: item.senha ? grupo : 'foradaloja', item }
        }
        return null
      }
    },

    // o que a tela da fila abre sem clique: o meu mais antigo e, sem nenhum meu, a próxima
    padrao(state) {
      const f = state.fila
      if (!f) return null
      if (f.eu.length) return f.eu[0].codatendimento
      return f.fila.find((i) => i.senha)?.codatendimento || null
    },
  },

  actions: {
    // ------------------------------------------------------------------ Totem

    async carregarTotem() {
      const { data } = await api.get('v1/atendimento/totem')
      this.totem = data.data
      return this.totem
    },

    // { codatendimento, senha, fila, descricao, emissao, url, impressao, erroimpressao }. A
    // retirada pode sair ligada ao serviço pronto que o cliente achou pelo final do celular
    // (TASK-331)
    async emitir(fila, codatendimentoorigem = null) {
      this.emitindo = true
      try {
        const { data } = await api.post('v1/atendimento/totem/senha', {
          fila,
          codatendimentoorigem,
        })
        return data.data
      } finally {
        this.emitindo = false
      }
    },

    // o "Vim buscar": os serviços prontos pelos 4 últimos números do celular.
    // [{ codatendimento, nome, valor }]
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
    chamar(codatendimento) {
      return this.acao('post', `v1/atendimento/${codatendimento}/chamada`)
    },

    // o "Devolver à fila": desfaz a chamada, no mesmo lugar da fila
    desfazerChamada(codatendimento) {
      return this.acao('delete', `v1/atendimento/${codatendimento}/chamada`)
    },

    // o "Não veio": volta para a fila, com a espera contando de agora
    devolver(codatendimento) {
      return this.acao('post', `v1/atendimento/${codatendimento}/retorno`)
    },

    assumir(codatendimento) {
      return this.acao('post', `v1/atendimento/${codatendimento}/assumida`)
    },

    aprontar(codatendimento) {
      return this.acao('post', `v1/atendimento/${codatendimento}/pronta`)
    },

    // o Pronto clicado errado: volta para o Eu atendo de quem desfez
    desfazerPronto(codatendimento) {
      return this.acao('delete', `v1/atendimento/${codatendimento}/pronta`)
    },

    atender(codatendimento) {
      return this.acao('post', `v1/atendimento/${codatendimento}/atendida`)
    },

    // a senha da fila, o atendido e o pedido de quem ainda está fora da loja
    cancelar(codatendimento) {
      return this.acao('post', `v1/atendimento/${codatendimento}/cancelada`)
    },

    // devolve o card do negócio: [{ codatendimento, senha, fila, nome, ... }]. O
    // codnegocioorigem é o do Duplicar: a cópia de um negócio que já é do atendimento entra junto
    async ligarNegocio(codatendimento, codnegocio, codnegocioorigem = null) {
      const n = ++consultaFila
      const { data } = await api.put(`v1/atendimento/${codatendimento}/negocio`, {
        codnegocio,
        codnegocioorigem,
      })
      this.aplicarFila(n, data.data)
      return data.negocio
    },

    // o "Veio buscar" da senha de retirada: o serviço pronto que o cliente veio buscar (TASK-331)
    ligarOrigem(codatendimento, codatendimentoorigem) {
      return this.acao('put', `v1/atendimento/${codatendimento}/origem`, {
        codatendimentoorigem,
      })
    },

    // o contador de cada fila do setor (TASK-343): [{ fila, descricao, ultima, primeira }]
    async carregarContadores() {
      const { data } = await api.get('v1/atendimento/contador')
      return data.data
    },

    // o "Zerar contador": a próxima senha da fila volta para 001. Devolve os contadores
    async zerarContador(fila) {
      this.salvando = true
      try {
        const { data } = await api.delete(`v1/atendimento/contador/${fila}`)
        return data.data
      } finally {
        this.salvando = false
      }
    },

    // a senha pelo WhatsApp: { codatendimento, senha, nome, celular, url }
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
    // CPF/CNPJ e a observação são opcionais. { codatendimento, senha }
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
    // detalhe do atendimento
    async alterarCliente(codatendimento, dados) {
      this.salvando = true
      try {
        const { data } = await api.put(`v1/atendimento/${codatendimento}/cliente`, dados)
        this.detalhe = data.data
        return this.detalhe
      } finally {
        this.salvando = false
      }
    },

    // o endereço da aba nova do Alterar pedido: o app Atendimento, com a chave do atendimento
    // (4 horas)
    async enderecoDoPedido(codatendimento) {
      const { data } = await api.post(`v1/atendimento/${codatendimento}/balcao`)
      return data.data.url
    },

    // ------------------------------------------------------------------ Pedido pelo celular

    // o QR da tela do totem (TASK-324): o link da loja com o código que troca a cada minuto
    async carregarQrTotem() {
      const { data } = await api.get('v1/atendimento/totem/qr')
      return data.data.url
    },

    // o atendente pega o pedido de quem ainda não chegou
    adiantar(codatendimento) {
      return this.acao('post', `v1/atendimento/${codatendimento}/adiantado`)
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

    async carregarDetalhe(codatendimento) {
      this.carregandoDetalhe = true
      try {
        const { data } = await api.get(`v1/atendimento/${codatendimento}`)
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
    reabrir(codatendimento) {
      return this.acaoDetalhe('delete', `v1/atendimento/${codatendimento}/atendida`)
    },

    descancelar(codatendimento) {
      return this.acaoDetalhe('delete', `v1/atendimento/${codatendimento}/cancelada`)
    },

    // o que vai no negócio: { itens: [{ barras, quantidade, ... }], codpessoa, cnpj, nome, erro }
    async negocioDoAtendimento(codatendimento) {
      const { data } = await api.get(`v1/atendimento/${codatendimento}/negocio`)
      return data.data
    },
  },
})
