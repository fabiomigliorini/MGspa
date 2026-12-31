import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { notifyError, notifySuccess } from '@components/notify'
import { hoje, inicioMes } from '@components/utils/datas'

// Conciliação bancária (TASK-301): o extrato do banco × o razão do portador num período. Cada
// ação devolve a tela inteira do mesmo período, que substitui a anterior. O portador banco carrega
// de 100 em 100 (TASK-390, `carregar(true)`): a tela traz os dias mais novos até juntar as linhas, e
// rolar pede mais 100 (a tela volta inteira, do dia mais antigo que já está nela até o fim); as
// ações mantêm os dias que estão na tela (`desde`). Sem limite (o investimento), o período todo.
const POR_PAGINA = 100
// `seq` descarta a resposta que ficou velha (outro período); `buscando` é o "carregar mais" em
// andamento
let seq = 0
let buscando = null

export const useConciliacaoStore = defineStore('conciliacao', () => {
  const codportador = ref(null)
  const de = ref(inicioMes(hoje()))
  const ate = ref(hoje())
  const tela = ref(null)
  const carregando = ref(false)
  const salvando = ref(false)
  // de quantas em quantas linhas a tela carrega (null: o período todo)
  const limite = ref(null)
  const temMais = computed(() => !!limite.value && !!tela.value?.temMais)
  // muda a cada tela que recomeça (a rolagem volta a buscar)
  const versao = ref(0)

  // linhas marcadas
  const extratos = ref([])
  const movimentos = ref([])

  const portador = computed(() => tela.value?.portador ?? null)

  const arred = (v) => Math.round(v * 100) / 100
  const soma = (linhas) => arred(linhas.reduce((t, l) => t + Number(l.valor), 0))
  const marcadosExtrato = computed(() =>
    (tela.value?.extratos ?? []).filter((l) => extratos.value.includes(l.codextratobancario)),
  )
  const marcadosRazao = computed(() =>
    (tela.value?.movimentos ?? []).filter((l) => movimentos.value.includes(l.codportadormovimento)),
  )
  const somaExtrato = computed(() => soma(marcadosExtrato.value))
  const somaRazao = computed(() => soma(marcadosRazao.value))
  const diferenca = computed(() => arred(somaExtrato.value - somaRazao.value))
  const temMarcado = computed(() => extratos.value.length > 0 || movimentos.value.length > 0)

  function limpar() {
    extratos.value = []
    movimentos.value = []
  }

  const alternar = (lista, cod) => {
    const i = lista.value.indexOf(cod)
    if (i >= 0) lista.value.splice(i, 1)
    else lista.value.push(cod)
  }
  const alternarExtrato = (cod) => alternar(extratos, cod)
  const alternarMovimento = (cod) => alternar(movimentos, cod)

  // o período e, carregando de 100 em 100, os dias que estão na tela
  const periodo = () => ({
    de: de.value,
    ate: ate.value,
    ...(limite.value && tela.value?.desde ? { desde: tela.value.desde } : {}),
  })

  // `paginar`: de 100 em 100 (o portador banco); sem ele, o período todo
  async function carregar(paginar = false) {
    if (!codportador.value) return
    const s = ++seq
    buscando = null
    limite.value = paginar ? POR_PAGINA : null
    carregando.value = true
    try {
      const { data } = await api.get(`v1/portador/${codportador.value}/conciliacao`, {
        params: { de: de.value, ate: ate.value, ...(paginar ? { limite: POR_PAGINA } : {}) },
      })
      if (s !== seq) return
      tela.value = data
      versao.value++
      limpar()
    } catch (e) {
      if (s === seq) notifyError(e, 'Erro ao carregar a conciliação')
    } finally {
      if (s === seq) carregando.value = false
    }
  }

  // ao rolar: as linhas que já estão na tela e mais 100 (o servidor fecha o dia), com o que já
  // está marcado; devolve false se deu erro (a rolagem para)
  function carregarMais() {
    if (buscando) return buscando
    if (!temMais.value) return Promise.resolve(true)
    const s = seq
    const naTela = [...tela.value.extratos, ...tela.value.movimentos].filter((l) => !l.fora).length
    const proximo = naTela + limite.value
    const p = api
      .get(`v1/portador/${codportador.value}/conciliacao`, {
        params: { de: de.value, ate: ate.value, limite: proximo },
      })
      .then(({ data }) => {
        if (s !== seq) return true
        tela.value = data
        return true
      })
      .catch((e) => {
        if (s !== seq) return true
        notifyError(e, 'Erro ao carregar a conciliação')
        return false
      })
      .finally(() => {
        if (buscando === p) buscando = null
      })
    buscando = p
    return p
  }

  async function executar(fn, ok) {
    salvando.value = true
    try {
      const { data } = await fn()
      tela.value = data
      limpar()
      notifySuccess(typeof ok === 'function' ? ok(data) : ok)
      return true
    } catch (e) {
      notifyError(e, 'Erro na conciliação')
      return false
    } finally {
      salvando.value = false
    }
  }

  const casar = () =>
    executar(
      () =>
        api.post(`v1/portador/${codportador.value}/conciliacao`, {
          ...periodo(),
          extratos: extratos.value,
          movimentos: movimentos.value,
        }),
      'Conciliado',
    )

  const automatico = () =>
    executar(
      () => api.post(`v1/portador/${codportador.value}/conciliacao/automatico`, periodo()),
      (data) =>
        data.conciliados ? `${data.conciliados} conciliado(s)` : 'Nada para conciliar sozinho',
    )

  const lancarDiferenca = (tipo, codportadoroutro, observacoes) =>
    executar(
      () =>
        api.post(`v1/portador/${codportador.value}/conciliacao/diferenca`, {
          ...periodo(),
          extratos: extratos.value,
          movimentos: movimentos.value,
          tipo,
          codportadoroutro,
          observacoes,
        }),
      'Diferença lançada e conciliada',
    )

  const desfazer = (codconciliacao) =>
    executar(
      () => api.delete(`v1/conciliacao/${codconciliacao}`, { params: periodo() }),
      'Conciliação desfeita',
    )

  const ignorar = (cods, valor) =>
    executar(
      () =>
        api.post(`v1/portador/${codportador.value}/conciliacao/ignorar`, {
          ...periodo(),
          extratos: cods,
          ignorar: valor,
        }),
      valor ? 'Ignorada' : 'Voltou para as pendentes',
    )

  // investimento: o saldo que o app do banco mostra no dia (null apaga)
  const informarSaldo = (dia, saldobancario) =>
    executar(
      () =>
        api.put(`v1/portador/${codportador.value}/saldo-bancario`, {
          ...periodo(),
          dia,
          saldobancario,
        }),
      saldobancario === null ? 'Saldo apagado' : 'Saldo informado',
    )

  return {
    codportador,
    de,
    ate,
    tela,
    carregando,
    salvando,
    temMais,
    versao,
    extratos,
    movimentos,
    portador,
    marcadosExtrato,
    marcadosRazao,
    somaExtrato,
    somaRazao,
    diferenca,
    temMarcado,
    limpar,
    alternarExtrato,
    alternarMovimento,
    carregar,
    carregarMais,
    casar,
    automatico,
    lancarDiferenca,
    desfazer,
    ignorar,
    informarSaldo,
  }
})
