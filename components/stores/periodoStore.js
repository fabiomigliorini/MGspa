// Período do portador (doc-4, redefinição do dinheiro): o que entrou e saiu de um portador num
// período e quanto sobrou. Domínio da tela /portador/{cod}/{codperiodo} do contas, da tela do caixa
// do PDV (negocios /caixa: o mesmo período, só o aberto da gaveta) e dos dialogs de movimento
// (@components/caixa: Transferir, Ajuste, Item, Maquineta), que servem qualquer portador (o item e
// a maquineta, só em espécie). Ajuste, transferência, item e borderô da maquineta são movimento do
// portador, não pagamento. Toda rota que muda devolve os períodos afetados (R14); o store troca os
// que tem pelo que veio. A lista dos lançamentos vem à parte, de 100 em 100, a mais nova primeiro
// (TASK-390: o banco junta milhares num período): o período traz só o resumo (na espécie, também
// as linhas todas, para o quadro, a contagem e o dividir).
//   contas:   carregar(codportador, codportadorperiodo)
//   negocios: carregar(gaveta do PDV, null, { coddispositivoperfil, impressora }): com o perfil o servidor não
//             valida o papel na gaveta e só deixa o que é do caixa (abrir, contar, sangria/reforço,
//             borderô da maquineta, cancelar o que ainda pode); quem fecha é o gerente, no contas
import { defineStore } from 'pinia'
import { Notify } from 'quasar'
import { api } from 'src/services/api'
import { abrirPdf } from '@components/abrirPdf'
import { formataNumero, formataTimestamp } from '@components/formatters'

const avisar = (ok, message) =>
  Notify.create({
    type: ok ? 'positive' : 'negative',
    message,
    timeout: ok ? 2000 : 5000,
    actions: [{ icon: 'close', color: 'white' }],
  })

const erro = (error) => error?.response?.data?.message ?? error?.message ?? String(error)

// a lista dos lançamentos: 100 por vez; `seq` descarta a resposta de uma busca que ficou velha
// (outro período, outro filtro, a lista recarregada) e `buscando` é a página em andamento
const POR_PAGINA = 100
let seq = 0
let buscando = null

// as linhas de um item do caixa (o item conta como cédula: preço × quantidade)
export const totalLinhas = (linhas) =>
  Math.round(
    (linhas || []).reduce((s, l) => s + (Number(l.quantidade) || 0) * (Number(l.preco) || 0), 0) *
      100,
  ) / 100

// as linhas para editar: as que já passaram pela gaveta (preço fixo), com a quantidade contada
export const linhasDoItem = (item, contadas) =>
  (item?.linhas || []).map((l) => ({
    preco: l.preco,
    descricao: l.descricao,
    quantidade:
      (contadas || []).find(
        (c) =>
          Number(c.preco) === Number(l.preco) && (c.descricao || null) === (l.descricao || null),
      )?.quantidade ?? null,
    nova: false,
  }))

// o que vai para a API: só as linhas com quantidade
export const linhasParaSalvar = (linhas) =>
  (linhas || [])
    .filter((l) => Number(l.quantidade) > 0)
    .map((l) => ({ preco: l.preco, descricao: l.descricao || null, quantidade: l.quantidade }))

// a data dos lançamentos do período da tela vai do início ao fim (aberto, até agora); é também a
// data que os dialogs trazem
export const limitePeriodo = (periodo) => (periodo?.fim ? new Date(periodo.fim) : new Date())

// regra do MgInputData da data: lê o valor do form (ISO), não o texto que o MgInputData passa às
// rules; vazio fica com o !!v
export const dentroDoPeriodo = (periodo, transacao) => {
  if (!periodo || !transacao) return true
  const d = new Date(transacao)
  const ate = limitePeriodo(periodo)
  return (
    (d >= new Date(periodo.inicio) && d <= ate) ||
    `Fora do período (de ${formataTimestamp(periodo.inicio, 0)} a ${formataTimestamp(ate, 0)})`
  )
}

// cédulas e moedas da contagem (as mesmas chaves do servidor, CaixaService::CEDULAS/MOEDAS)
export const CEDULAS = ['200', '100', '50', '20', '10', '5', '2']
export const MOEDAS = ['1', '0.50', '0.25', '0.10', '0.05', '0.01']

export const PAPEIS = [
  { value: 'D', label: 'Depositante', descricao: 'só manda dinheiro para ele' },
  { value: 'O', label: 'Operador', descricao: 'vê e movimenta' },
  { value: 'G', label: 'Gestor', descricao: 'também confirma, reabre e cuida da lista' },
]

export const periodoStore = defineStore('periodo', {
  state: () => ({
    // { codportador, portador, codfilial, tipo, ehCaixa (espécie), ehGaveta (com PDV), saldo, ... }
    portador: null,
    // o papel do usuário no portador (D, O, G) e o que ele pode
    papel: null,
    pode: {},
    // todos os períodos do portador, sem lançamentos (as abas)
    periodos: [],
    // o período da tela, com o resumo e (espécie) as linhas todas e as contagens; a lista dos
    // lançamentos é a `lancamentos`, de 100 em 100
    periodo: null,
    // origem escolhida no resumo (V, T, I, M, X, J, A): filtra a lista de lançamentos
    filtroOrigem: null,
    // a lista dos lançamentos do período da tela, a mais nova primeiro (TASK-390): o que já veio,
    // se tem mais e os cancelados no meio; `chaveLancamentos` muda quando a lista recomeça
    lancamentos: [],
    temMaisLancamentos: true,
    mostrarCancelados: false,
    chaveLancamentos: 0,
    carregando: false,
    salvando: false,
    // no caixa do PDV: o PDV (a gaveta dele) e a impressora térmica do borderô
    contexto: { coddispositivoperfil: null, impressora: null },
    dialogLancar: false,
    dialogTransferir: false,
    dialogAvulso: false,
    dialogItem: false,
    dialogMaquineta: false,
    dialogUsuarios: false,
    dialogDestinos: false,
    // o sentido escolhido no Lançar ao abrir o dialog do item: 1 (entrada) ou -1 (saída)
    sentido: null,
    // a lista de usuários do portador (cadeado)
    usuarios: [],
    // os destinos do dinheiro do portador em espécie (TASK-276, Financeiro)
    destinos: [],
  }),

  getters: {
    gestor: (state) => state.papel === 'G' && !state.contexto.coddispositivoperfil,
    // a tela do caixa do PDV (negocios)
    pdv: (state) => !!state.contexto.coddispositivoperfil,
  },

  actions: {
    async carregar(codportador, codportadorperiodo = null, contexto = null) {
      this.carregando = true
      this.contexto = { coddispositivoperfil: null, impressora: null, ...contexto }
      try {
        const { data } = await api.get(
          `v1/portador/${codportador}/periodo` +
            (codportadorperiodo ? `/${codportadorperiodo}` : ''),
          { params: this.params() },
        )
        this.portador = {
          ...data.data.portador,
          ehGaveta: data.data.portador.gaveta,
          ehCaixa: data.data.portador.caixa,
        }
        this.papel = data.data.papel
        this.pode = data.data.pode
        this.periodos = data.data.periodos
        this.periodo = data.data.periodo
        this.filtroOrigem = null
        this.mostrarCancelados = false
        this.recomecarLancamentos()
      } catch (error) {
        this.portador = null
        avisar(false, erro(error))
      } finally {
        this.carregando = false
      }
    },

    // o coddispositivoperfil nas rotas que o caixa do PDV usa (sem ele, nada)
    params() {
      return this.contexto.coddispositivoperfil
        ? { coddispositivoperfil: this.contexto.coddispositivoperfil }
        : {}
    },

    // troca os períodos que vieram da rota (R14); o da tela também. `removido`: o período que
    // sumiu (unificado)
    aplicar(periodos, removido = null) {
      if (removido) {
        this.periodos = this.periodos.filter((p) => p.codportadorperiodo !== removido)
      }
      let mudou = false
      ;(periodos || []).forEach((p) => {
        if (p.codportador !== this.portador?.codportador) return
        const i = this.periodos.findIndex((x) => x.codportadorperiodo === p.codportadorperiodo)
        if (i >= 0) this.periodos.splice(i, 1, p)
        else this.periodos.push(p)
        if (p.codportadorperiodo === this.periodo?.codportadorperiodo) {
          this.periodo = p
          mudou = true
        }
      })
      this.periodos.sort((a, b) =>
        a.inicio < b.inicio
          ? -1
          : a.inicio > b.inicio
            ? 1
            : a.codportadorperiodo - b.codportadorperiodo,
      )
      const ultimo = this.periodos[this.periodos.length - 1]
      // portador sem período: o primeiro movimento cria um, e a tela passa a mostrá-lo
      if (!this.periodo && ultimo?.resumo) {
        this.periodo = ultimo
        this.recomecarLancamentos()
      } else if (mudou) {
        this.atualizarLancamentos()
      }
      if (this.portador && ultimo) this.portador.saldo = ultimo.saldofinal
    },

    // ==== a lista dos lançamentos (TASK-390) ====

    paramsLancamentos() {
      return {
        ...this.params(),
        origem: this.filtroOrigem || undefined,
        cancelados: this.mostrarCancelados ? 1 : 0,
      }
    },

    // do começo: outro período, outro filtro (a rolagem da tela busca a primeira página)
    recomecarLancamentos() {
      seq++
      buscando = null
      this.lancamentos = []
      this.temMaisLancamentos = !!this.periodo
      this.chaveLancamentos++
    },

    // a página seguinte, ao rolar; devolve false se deu erro (a rolagem para)
    maisLancamentos() {
      if (buscando) return buscando
      const cod = this.periodo?.codportadorperiodo
      if (!cod || !this.temMaisLancamentos) return Promise.resolve(true)
      const s = seq
      const p = api
        .get(`v1/portador-periodo/${cod}/lancamento`, {
          params: {
            ...this.paramsLancamentos(),
            deslocamento: this.lancamentos.length,
            limite: POR_PAGINA,
          },
        })
        .then(({ data }) => {
          if (s !== seq) return true
          // a linha que entrou no topo desde a página anterior empurra uma para esta: não repete
          const tem = new Set(this.lancamentos.map((l) => l.codportadormovimento))
          this.lancamentos.push(...data.data.filter((l) => !tem.has(l.codportadormovimento)))
          this.temMaisLancamentos = data.temMais
          return true
        })
        .catch((error) => {
          if (s !== seq) return true
          this.temMaisLancamentos = false
          avisar(false, erro(error))
          return false
        })
        .finally(() => {
          if (buscando === p) buscando = null
        })
      buscando = p
      return p
    },

    // depois de mudar o período (R14): as mesmas linhas que já estão na tela, de novo (o saldo
    // de cada uma muda, a linha pode ter saído)
    async atualizarLancamentos() {
      const cod = this.periodo?.codportadorperiodo
      if (!cod) return
      const s = ++seq
      buscando = null
      try {
        const { data } = await api.get(`v1/portador-periodo/${cod}/lancamento`, {
          params: {
            ...this.paramsLancamentos(),
            deslocamento: 0,
            limite: Math.max(POR_PAGINA, this.lancamentos.length),
          },
        })
        if (s !== seq) return
        // a rolagem já tinha parado (tudo carregado) e entrou linha nova: ela volta a buscar
        if (!this.temMaisLancamentos && data.temMais) this.chaveLancamentos++
        this.lancamentos = data.data
        this.temMaisLancamentos = data.temMais
      } catch (error) {
        if (s === seq) avisar(false, erro(error))
      }
    },

    async executar(fn, ok) {
      this.salvando = true
      try {
        const { data } = await fn()
        this.aplicar(data.periodos, data.removido)
        if (ok) avisar(true, typeof ok === 'function' ? ok(data.data) : ok)
        return data
      } catch (error) {
        avisar(false, erro(error))
        return null
      } finally {
        this.salvando = false
      }
    },

    // ==== transferência: origem e destino vêm do dialog (um deles é este portador) ====

    transferir({ codportadororigem, codportadordestino, valor, observacoes, transacao }) {
      return this.executar(
        () =>
          api.post('v1/portador-movimento/transferencia', {
            codportadororigem,
            codportadordestino,
            valor,
            observacoes,
            transacao: transacao || null,
            codportadorperiodo: this.periodo?.codportadorperiodo ?? null,
            coddispositivoperfil: this.contexto.coddispositivoperfil,
          }),
        (mov) =>
          mov.estado === 'E'
            ? 'Transferência registrada'
            : 'Transferência registrada: a confirmar pelo gestor do destino',
      )
    },

    confirmarTransferencia(codportadormovimento) {
      return this.executar(
        () => api.post(`v1/portador-movimento/${codportadormovimento}/confirmar`),
        'Transferência confirmada',
      )
    },

    // editar a linha: o comentário (TASK-248) e a data (TASK-204), só o que mudou vem em `dados`.
    // A data leva a linha para o período dela (o pagamento inteiro, a transferência nas duas
    // pontas), e ela some da tela se saiu do período; o comentário, a transferência nas duas pontas
    editar(codportadormovimento, dados) {
      return this.executar(
        () =>
          api.put(`v1/portador-movimento/${codportadormovimento}`, {
            ...dados,
            coddispositivoperfil: this.contexto.coddispositivoperfil,
          }),
        'Lançamento alterado',
      )
    },

    // ajuste ou transferência: só se cancela, com justificativa
    cancelarMovimento(codportadormovimento, justificativa) {
      return this.executar(
        () =>
          api.post(`v1/portador-movimento/${codportadormovimento}/cancelar`, {
            justificativa,
            coddispositivoperfil: this.contexto.coddispositivoperfil,
          }),
        'Lançamento cancelado',
      )
    },

    // ==== ajuste (qualquer portador): movimento do portador ====

    // valor com sinal: positivo entrou; no período da tela
    ajustar({ valor, observacoes, transacao }) {
      return this.executar(
        () =>
          api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/ajuste`, {
            valor,
            observacoes,
            transacao: transacao || null,
          }),
        'Ajuste lançado',
      )
    },

    // ==== item do caixa (em espécie): entrada (+) ou saída (−); vender não lança ====

    abrirItem(sinal) {
      this.sentido = sinal
      this.dialogItem = true
    },

    lancarItem({ codcaixaitem, sinal, linhas, observacoes, transacao }) {
      return this.executar(
        () =>
          api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/item`, {
            codcaixaitem,
            sinal,
            linhas,
            observacoes: observacoes || null,
            transacao: transacao || null,
          }),
        sinal > 0 ? 'Entrada lançada' : 'Saída lançada',
      )
    },

    // ==== borderô da maquineta de parceiro (em espécie): o total em dinheiro do dia ====

    // valor com sinal: negativo devolveu dinheiro; a foto (base64) é opcional
    lancarMaquineta({ codcaixaitem, valor, observacoes, transacao, anexoBase64 }) {
      return this.executar(
        () =>
          api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/maquineta`, {
            codcaixaitem,
            valor,
            observacoes: observacoes || null,
            transacao: transacao || null,
            anexoBase64: anexoBase64 || null,
            coddispositivoperfil: this.contexto.coddispositivoperfil,
          }),
        anexoBase64 ? 'Borderô lançado' : 'Borderô lançado sem a foto: anexe depois',
      )
    },

    anexarFotoBordero(codportadormovimento, anexoBase64) {
      return this.executar(
        () =>
          api.post(`v1/portador-movimento/${codportadormovimento}/foto`, {
            anexoBase64,
            ...this.params(),
          }),
        'Foto do borderô anexada',
      )
    },

    excluirFotoBordero(codportadormovimento, arquivo) {
      return this.executar(
        () =>
          api.delete(`v1/portador-movimento/${codportadormovimento}/foto/${arquivo}`, {
            params: this.params(),
          }),
        'Foto do borderô excluída',
      )
    },

    // ==== período em espécie: abrir, contar, fechar, reabrir, datas, dividir, unificar ====

    // só abre; a contagem inicial é outro botão. Devolve o período novo (a tela vai para ele)
    // o início o servidor decide (o segundo seguinte ao fim do anterior; sem período, hoje 00:00)
    async abrir() {
      const data = await this.executar(
        () => api.post(`v1/portador/${this.portador.codportador}/periodo/abrir`, this.params()),
        'Período aberto',
      )
      return data?.data?.codportadorperiodo ?? null
    },

    // cédulas e moedas e os itens { codcaixaitem: [{ preco, descricao, quantidade }] }
    contar(momento, contagem, itens = null) {
      return this.executar(
        () =>
          api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/contagem`, {
            momento,
            contagem,
            ...(itens ? { itens } : {}),
            ...this.params(),
          }),
        'Contagem salva',
      )
    },

    // espécie: com a contagem final; dentro da tolerância fecha, acima fica pendente
    // só fecha, com a contagem final já informada. Acima da tolerância, ou com período anterior
    // por fechar, o servidor deixa pendente:
    // é erro para quem fechou. Com dinheiro na contagem, o servidor já abre o seguinte (TASK-212):
    // vem nos períodos, vira aba nova e a tela continua no fechado
    async fechar() {
      const antes = new Set(this.periodos.map((p) => p.codportadorperiodo))
      const data = await this.executar(() =>
        api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/fechar`),
      )
      if (!data) return null
      const p = data.data
      const novo = (data.periodos || []).find((x) => !antes.has(x.codportadorperiodo))
      const seguinte = novo
        ? `; o seguinte já está aberto com R$ ${formataNumero(novo.saldoinicial)}`
        : ''
      if (p.situacao === 'fechado') {
        avisar(true, `Período fechado${seguinte}`)
      } else if (Math.abs(p.diferenca) <= p.tolerancia) {
        // dentro da tolerância e pendente: há período anterior por fechar
        avisar(
          false,
          `Há período anterior pendente: este ficou pendente e fecha depois dele${seguinte}`,
        )
      } else {
        avisar(
          false,
          `Diferença de R$ ${formataNumero(p.diferenca)} acima da tolerância (R$ ${formataNumero(p.tolerancia)}): o período ficou pendente até a correção${seguinte}`,
        )
      }
      return data
    },

    // banco: fechar com corte
    fecharCorte(corte) {
      return this.executar(
        () =>
          api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/fechar`, {
            corte: corte || null,
          }),
        'Período fechado',
      )
    },

    reabrir() {
      return this.executar(
        () => api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/reabrir`),
        'Período reaberto',
      )
    },

    editarDatas({ inicio, fim, observacoes }) {
      return this.executar(
        () =>
          api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/datas`, {
            inicio,
            fim,
            observacoes,
          }),
        'Salvo',
      )
    },

    // devolve a segunda parte
    async dividir(corte) {
      const data = await this.executar(
        () => api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/dividir`, { corte }),
        'Período dividido',
      )
      return data?.data?.codportadorperiodo ?? null
    },

    // devolve o anterior, que ficou com tudo
    async unificar() {
      const data = await this.executar(
        () => api.post(`v1/portador-periodo/${this.periodo.codportadorperiodo}/unificar`),
        'Períodos unificados',
      )
      return data?.data?.codportadorperiodo ?? null
    },

    abrirBordero() {
      return abrirPdf(
        api,
        `v1/portador-periodo/${this.periodo.codportadorperiodo}/bordero`,
        this.params(),
        { title: 'Borderô', size: 'cupom' },
      )
    },

    // no PDV: na impressora térmica dele; sem impressora, o PDF
    async imprimirBordero() {
      if (!this.contexto.impressora) return this.abrirBordero()
      try {
        await api.post(
          `v1/portador-periodo/${this.periodo.codportadorperiodo}/bordero/${this.contexto.impressora}`,
          this.params(),
        )
        avisar(true, 'Borderô enviado para a impressora')
      } catch (error) {
        avisar(false, erro(error))
      }
    },

    // ==== usuários do portador e o papel de cada um (gestor) ====

    async buscarUsuarios() {
      try {
        const { data } = await api.get(`v1/portador/${this.portador.codportador}/usuario`)
        this.usuarios = data.data
      } catch (error) {
        this.usuarios = []
        avisar(false, erro(error))
      }
    },

    // a lista inteira de uma vez: o servidor inclui, troca o papel e exclui o que mudou
    async salvarUsuarios(usuarios) {
      this.salvando = true
      try {
        const { data } = await api.put(`v1/portador/${this.portador.codportador}/usuario`, {
          usuarios: usuarios.map((u) => ({ codusuario: u.codusuario, papel: u.papel })),
        })
        this.usuarios = data.data
        avisar(true, 'Usuários salvos')
        return true
      } catch (error) {
        avisar(false, erro(error))
        return false
      } finally {
        this.salvando = false
      }
    },

    // ==== o fluxo do dinheiro (TASK-276) ====

    // a janela Transferir: de onde pode vir e para onde pode ir o dinheiro deste portador, para
    // quem está lançando ({ podeSair, origens, destinos }); no PDV, a gaveta não pede papel
    async buscarTransferencia() {
      try {
        const { data } = await api.get(`v1/portador/${this.portador.codportador}/transferencia`)
        return data.data
      } catch (error) {
        avisar(false, erro(error))
        return { podeSair: false, origens: [], destinos: [] }
      }
    },

    // a lista dos destinos do portador em espécie (o Financeiro mantém)
    async buscarDestinos() {
      try {
        const { data } = await api.get(`v1/portador/${this.portador.codportador}/destino`)
        this.destinos = data.data
      } catch (error) {
        this.destinos = []
        avisar(false, erro(error))
      }
    },

    // a lista inteira de uma vez: o servidor tira quem saiu e inclui quem entrou
    async salvarDestinos(destinos) {
      this.salvando = true
      try {
        const { data } = await api.put(`v1/portador/${this.portador.codportador}/destino`, {
          destinos: destinos.map((d) => d.codportador),
        })
        this.destinos = data.data
        avisar(true, 'Destinos salvos')
        return true
      } catch (error) {
        avisar(false, erro(error))
        return false
      } finally {
        this.salvando = false
      }
    },
  },
})
