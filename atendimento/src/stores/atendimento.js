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

// O app público de cópias, sem login: a vez da senha (TASK-323) e o pedido pelo celular
// (TASK-324). O celular guarda só os pedidos que fez (o token é o endereço da página do pedido)
// e a prova de presença que o QR do totem deu: com ela o pedido entra na fila ao enviar, com a
// espera contada da leitura. Usada, a prova sai: o próximo pedido lê o QR de novo.
// O pedido em andamento também fica no celular, por setor (rascunhos): as opções, a ordem e a
// montagem aqui; os arquivos no IndexedDB (src/utils/rascunho.js). Vale 24 horas.
export const atendimentoStore = defineStore('atendimento', {
  persist: {
    pick: ['pedidos', 'presencas', 'cliente', 'rascunhos'],
  },

  state: () => ({
    senha: null,
    carregando: false,

    // o passo a passo
    setor: null,
    pedido: null,
    salvando: false,

    // [{ token, codsetor, codatendimentopedido, criacao, situacao }]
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
    // ------------------------------------------------------------------ A senha

    // { senha, fila, descricao, setor, unidade, situacao, frente, emissao, chamada, atendida }
    async carregarSenha(token) {
      this.carregando = true
      try {
        const { data } = await api.get(`v1/atendimento/publico/senha/${token}`)
        this.senha = data.data
        return this.senha
      } finally {
        this.carregando = false
      }
    },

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
    // (dados.senha) fica naquela senha e não gasta a prova.
    async enviarPedido(codsetor, dados) {
      this.salvando = true
      try {
        // a prova do QR só vai com o "Estou na loja": quem vai buscar depois fica fora da fila
        const presenca = dados.senha || !dados.naloja ? null : this.presenca(codsetor)
        const { data } = await api.post(`v1/atendimento/publico/setor/${codsetor}/pedido`, {
          ...dados,
          presenca,
        })
        this.pedido = data.data.pedido
        this.guardarPedido(data.data.token, this.pedido)
        // o preferencial também fica lembrado; o da senha do papel é do papel, não do cliente
        this.cliente = {
          nome: dados.nome,
          celular: dados.celular,
          cnpj: dados.cnpj,
          preferencial: dados.senha ? !!this.cliente?.preferencial : !!dados.preferencial,
        }
        if (presenca && this.pedido.situacao !== 'aberto') {
          delete this.presencas[codsetor]
        }
        return data.data.token
      } finally {
        this.salvando = false
      }
    },

    // ------------------------------------------------------------------ O balcão (TASK-330)
    // O colaborador abre pelo PDV o pedido da senha numa aba nova: a chave (do PDV, vale 4 horas)
    // diz qual senha, o login diz quem

    temLogin() {
      return !!tokenDoLogin()
    },

    // { setor, senha, motivo, versao, arquivos }
    async carregarBalcao(codatendimentosenha, chave) {
      const { data } = await api.get(`v1/atendimento/balcao/${codatendimentosenha}`, {
        headers: cabecalhosBalcao(chave),
      })
      return data.data
    },

    // a conta do passo a passo com os arquivos que já são do pedido da senha
    async orcamentoBalcao(codatendimentosenha, chave, arquivos) {
      const { data } = await api.post(
        `v1/atendimento/balcao/${codatendimentosenha}/orcamento`,
        { arquivos },
        { headers: cabecalhosBalcao(chave) },
      )
      return data.data
    },

    async salvarBalcao(codatendimentosenha, chave, dados) {
      this.salvando = true
      try {
        const { data } = await api.put(`v1/atendimento/balcao/${codatendimentosenha}`, dados, {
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

    guardarPedido(token, pedido) {
      const guardado = {
        token,
        codsetor: pedido.codsetor,
        codatendimentopedido: pedido.codatendimentopedido,
        criacao: pedido.criacao,
        situacao: pedido.situacao,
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

    // o arquivo do pedido, para a prévia na página do cliente (o PDF grande demora a baixar)
    async arquivoDoPedido(token, codatendimentopedidoarquivo) {
      const { data } = await api.get(
        `v1/atendimento/publico/pedido/${token}/arquivo/${codatendimentopedidoarquivo}`,
        { responseType: 'blob', timeout: 120000 },
      )
      return data
    },
    async carregarPedido(token) {
      this.carregando = true
      try {
        const { data } = await api.get(`v1/atendimento/publico/pedido/${token}`)
        this.pedido = data.data
        this.guardarPedido(token, this.pedido)
        return this.pedido
      } finally {
        this.carregando = false
      }
    },

    // Já estou na loja: entra na fila; pronto, ganha a senha de retirada
    async chegar(token) {
      this.salvando = true
      try {
        const { data } = await api.post(`v1/atendimento/publico/pedido/${token}/chegada`)
        this.pedido = data.data
        this.guardarPedido(token, this.pedido)
        return this.pedido
      } finally {
        this.salvando = false
      }
    },

    async cancelarPedido(token) {
      this.salvando = true
      try {
        const { data } = await api.post(`v1/atendimento/publico/pedido/${token}/cancelamento`)
        this.pedido = data.data
        this.guardarPedido(token, this.pedido)
        return this.pedido
      } finally {
        this.salvando = false
      }
    },
  },
})
