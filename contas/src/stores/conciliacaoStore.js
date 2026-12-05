import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { notifyError, notifySuccess } from 'src/utils/notify'
import { hoje, agora, inicioMes } from '@components/utils/datas'

// Conciliação bancária (TASK-301): o extrato do banco × o razão do portador num período. Cada
// ação devolve a tela inteira do mesmo período, que substitui a anterior.
export const useConciliacaoStore = defineStore('conciliacao', () => {
  const codportador = ref(null)
  const de = ref(inicioMes(hoje()))
  const ate = ref(hoje())
  const tela = ref(null)
  const carregando = ref(false)
  const salvando = ref(false)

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

  const periodo = () => ({ de: de.value, ate: ate.value })

  async function carregar() {
    if (!codportador.value) return
    carregando.value = true
    try {
      const { data } = await api.get(`v1/portador/${codportador.value}/conciliacao`, {
        params: periodo(),
      })
      tela.value = data
      limpar()
    } catch (e) {
      notifyError(e, 'Erro ao carregar a conciliação')
    } finally {
      carregando.value = false
    }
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

  // investimento: o rendimento do mês (a diferença entre o banco e o razão), pelo lançamento
  // avulso do portador
  async function lancarRendimento(dia, valor) {
    salvando.value = true
    try {
      await api.post('v1/portador-periodo/lancamento', {
        codportador: codportador.value,
        motivo: 'R',
        valor,
        // no fim do dia informado; hoje, agora (não aceita data no futuro)
        transacao: dia === hoje() ? agora() : `${dia} 23:59:00`,
        observacoes: 'Rendimento do mês',
      })
      notifySuccess('Rendimento lançado')
    } catch (e) {
      notifyError(e, 'Erro ao lançar o rendimento')
    } finally {
      salvando.value = false
    }
    await carregar()
  }

  return {
    codportador,
    de,
    ate,
    tela,
    carregando,
    salvando,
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
    casar,
    automatico,
    lancarDiferenca,
    desfazer,
    ignorar,
    informarSaldo,
    lancarRendimento,
  }
})
