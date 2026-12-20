import { defineStore } from 'pinia'
import { api } from 'src/services/api'

// o login de quem usa o PDV: o cookie do SSO, no domínio de todos os apps (TASK-330)
const tokenDoLogin = () => {
  const cookie = document.cookie
    .split(';')
    .map((c) => c.trim())
    .find((c) => c.startsWith('access_token='))
  return cookie ? cookie.slice('access_token='.length) : null
}
const cabecalhosBalcao = (chave) => ({
  Authorization: `Bearer ${tokenDoLogin()}`,
  'X-Atendimento-Chave': chave,
})

// O app público de cópias, sem login: a página do atendimento, com a vez da senha (TASK-323) e o
// pedido pelo celular (TASK-324), numa só (TASK-343). O celular guarda só os atendimentos que
// abriu (o token é o endereço da página) e a prova de presença que o QR do totem deu: com ela o
// pedido entra na fila ao enviar, com a espera contada da leitura. Usada, a prova sai: o próximo
// pedido lê o QR de novo.
// O pedido em andamento também fica no celular, por setor (rascunhos): as opções, a ordem e a
// montagem aqui; os arquivos no IndexedDB (src/utils/rascunho.js). Vale 24 horas.
export const atendimentoStore = defineStore('atendimento', {
  persist: {
    pick: ['pedidos', 'presencas', 'cliente', 'rascunhos'],
  },

  state: () => ({
    // a página do atendimento
    atendimento: null,
    carregando: false,

    // o passo a passo
    setor: null,
    salvando: false,

    // [{ token, codsetor, codatendimento, criacao, situacao }]; o guardado antes da TASK-343 tem o
    // codatendimentopedido no lugar do codatendimento
    pedidos: [],
    // { codsetor: '1734300000.abc…' } — vale uma hora (o número antes do ponto)
    presencas: {},
    // o nome, o celular e o CPF/CNPJ do último pedido: o próximo já vem preenchido
    cliente: null,
    // { codsetor: { salvo, ... } } — o pedido em andamento; salvo = Date.now() da última mudança
    rascunhos: {},
  }),

  getters: {
    pedidosEmAberto: (state) =>
      state.pedidos.filter((p) => ['aberto', 'fila', 'chamado', 'pronto'].includes(p.situacao)),
  },

  actions: {
    // ------------------------------------------------------------------ O setor

    // os setores com fila, para o cliente escolher na página inicial
    async listarSetores() {
      const { data } = await api.get('v1/atendimento/publico/setor')
      return data.data
    },

    // o código do QR do totem vira a prova de presença (uma hora); leu de novo, vale a primeira
    // leitura: a vaga na fila conta dela
    async carregarSetor(codsetor, codigoPresenca = null) {
      this.carregando = true
      try {
        const { data } = await api.get(`v1/atendimento/publico/setor/${codsetor}`, {
          params: codigoPresenca ? { presenca: codigoPresenca } : {},
        })
        this.setor = data.data
        if (this.setor.presenca && !this.presenca(codsetor)) {
          this.presencas[codsetor] = this.setor.presenca
        }
        return this.setor
      } finally {
        this.carregando = false
      }
    },

    presenca(codsetor) {
      const p = this.presencas[codsetor]
      if (!p) return null
      // vencida: o servidor recusaria
      if (parseInt(p.split('.')[0]) * 1000 < Date.now()) {
        delete this.presencas[codsetor]
        return null
      }
      return p
    },

    // ------------------------------------------------------------------ O pedido

    // { token, nome, tipo, paginas, tamanho }; o envio grande demora: o progresso vai de 0 a 1.
    // Um de cada vez: o dedup do axios junta POSTs de FormData como se fossem iguais
    async subirArquivo(codsetor, arquivo, aoProgredir = null, signal = null) {
      const form = new FormData()
      form.append('arquivo', arquivo)
      const { data } = await api.post(`v1/atendimento/publico/setor/${codsetor}/arquivo`, form, {
        timeout: 300000,
        signal,
        onUploadProgress: (e) => aoProgredir?.(e.total ? e.loaded / e.total : 0),
      })
      return data.data
    },

    // a foto da montagem sobe enquanto o cliente monta, para o balcão reabrir (TASK-330). Uma de
    // cada vez, como os arquivos: { token }
    async subirFoto(codsetor, foto, aoProgredir = null, signal = null) {
      const form = new FormData()
      form.append('foto', foto)
      const { data } = await api.post(`v1/atendimento/publico/setor/${codsetor}/foto`, form, {
        timeout: 300000,
        signal,
        onUploadProgress: (e) => aoProgredir?.(e.total ? e.loaded / e.total : 0),
      })
      return data.data
    },

    // arquivos: [{ token, papel, cor, frenteverso, copias, encadernacao, plastificacao }]
    async orcamento(codsetor, arquivos, preferencial) {
      const { data } = await api.post(`v1/atendimento/publico/setor/${codsetor}/orcamento`, {
        arquivos,
        preferencial,
      })
      return data.data
    },

    // com a prova do QR o pedido já volta na fila, e a prova sai. O pedido da senha do papel
    // (dados.senha, o token do atendimento) fica naquele atendimento e não gasta a prova.
    async enviarPedido(codsetor, dados) {
      this.salvando = true
      try {
        // a prova do QR só vai com o "Estou na loja": quem vai buscar depois fica fora da fila
        const presenca = dados.senha || !dados.naloja ? null : this.presenca(codsetor)
        const { data } = await api.post(`v1/atendimento/publico/setor/${codsetor}/pedido`, {
          ...dados,
          presenca,
        })
        this.atendimento = data.data.atendimento
        this.guardarPedido(data.data.token, this.atendimento)
        // o preferencial também fica lembrado; o da senha do papel é do papel, não do cliente
        this.cliente = {
          nome: dados.nome,
          celular: dados.celular,
          cnpj: dados.cnpj,
          preferencial: dados.senha ? !!this.cliente?.preferencial : !!dados.preferencial,
        }
        if (presenca && this.atendimento.situacao !== 'aberto') {
          delete this.presencas[codsetor]
        }
        return data.data.token
      } finally {
        this.salvando = false
      }
    },

    // ------------------------------------------------------------------ O balcão (TASK-330)
    // O colaborador abre pelo PDV o pedido do atendimento numa aba nova: a chave (do PDV, vale 4
    // horas) diz qual atendimento, o login diz quem

    temLogin() {
      return !!tokenDoLogin()
    },

    // { setor, atendimento, motivo, versao, arquivos }
    async carregarBalcao(codatendimento, chave) {
      const { data } = await api.get(`v1/atendimento/balcao/${codatendimento}`, {
        headers: cabecalhosBalcao(chave),
      })
      return data.data
    },

    // a conta do passo a passo com os arquivos que já são do pedido do atendimento
    async orcamentoBalcao(codatendimento, chave, arquivos) {
      const { data } = await api.post(
        `v1/atendimento/balcao/${codatendimento}/orcamento`,
        { arquivos },
        { headers: cabecalhosBalcao(chave) },
      )
      return data.data
    },

    async salvarBalcao(codatendimento, chave, dados) {
      this.salvando = true
      try {
        const { data } = await api.put(`v1/atendimento/balcao/${codatendimento}`, dados, {
          headers: cabecalhosBalcao(chave),
        })
        return data.data
      } finally {
        this.salvando = false
      }
    },

    // o arquivo e a foto do pedido, pela rota assinada que o balcão recebeu
    async baixar(url) {
      const { data } = await api.get(url, { responseType: 'blob', timeout: 120000 })
      return data
    },

    // ------------------------------------------------------------------ O rascunho

    // mais de 24 horas parado, o rascunho cai: o cliente começa de novo
    rascunho(codsetor) {
      const r = this.rascunhos[codsetor]
      if (!r) return null
      if (Date.now() - r.salvo > 24 * 60 * 60 * 1000) {
        delete this.rascunhos[codsetor]
        return null
      }
      return r
    },

    guardarRascunho(codsetor, rascunho) {
      this.rascunhos[codsetor] = { ...rascunho, salvo: Date.now() }
    },

    apagarRascunho(codsetor) {
      delete this.rascunhos[codsetor]
    },

    guardarPedido(token, atendimento) {
      const guardado = {
        token,
        codsetor: atendimento.codsetor,
        codatendimento: atendimento.codatendimento,
        criacao: atendimento.criacao,
        situacao: atendimento.situacao,
      }
      const i = this.pedidos.findIndex((p) => p.token === token)
      if (i >= 0) {
        this.pedidos[i] = guardado
      } else {
        this.pedidos.unshift(guardado)
      }
      // só os últimos: o celular não precisa do histórico
      this.pedidos = this.pedidos.slice(0, 20)
    },

    // o token que não existe mais (o pedido do papel de antes da TASK-343) sai da lista
    esquecerPedido(token) {
      this.pedidos = this.pedidos.filter((p) => p.token !== token)
    },

    // ------------------------------------------------------------------ O atendimento

    // o arquivo do pedido, para a prévia na página do cliente (o PDF grande demora a baixar)
    async arquivoDoAtendimento(token, codatendimentoarquivo) {
      const { data } = await api.get(
        `v1/atendimento/publico/atendimento/${token}/arquivo/${codatendimentoarquivo}`,
        { responseType: 'blob', timeout: 120000 },
      )
      return data
    },

    // a página do atendimento, sem guardar: o passo a passo lê a senha do papel
    async buscarAtendimento(token) {
      const { data } = await api.get(`v1/atendimento/publico/atendimento/${token}`)
      return data.data
    },

    // { codatendimento, setor, situacao, senha, fila, vez, arquivos, linha, mandararquivos, ... }
    async carregarAtendimento(token) {
      this.carregando = true
      try {
        this.atendimento = await this.buscarAtendimento(token)
        this.guardarPedido(token, this.atendimento)
        return this.atendimento
      } finally {
        this.carregando = false
      }
    },

    // Já estou na loja: entra na fila; pronto, ganha a senha de retirada
    async chegar(token) {
      this.salvando = true
      try {
        const { data } = await api.post(`v1/atendimento/publico/atendimento/${token}/chegada`)
        this.atendimento = data.data
        this.guardarPedido(token, this.atendimento)
        return this.atendimento
      } finally {
        this.salvando = false
      }
    },

    async cancelar(token) {
      this.salvando = true
      try {
        const { data } = await api.post(`v1/atendimento/publico/atendimento/${token}/cancelamento`)
        this.atendimento = data.data
        this.guardarPedido(token, this.atendimento)
        return this.atendimento
      } finally {
        this.salvando = false
      }
    },
  },
})
