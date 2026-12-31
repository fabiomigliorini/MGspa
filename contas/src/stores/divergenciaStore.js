import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { notifyError } from '@components/notify'
import { hoje, somaDias } from '@components/utils/datas'

// Divergências (TASK-218): vendas que não fecham e pagamentos que não batem com as baixas ou com a
// venda. Cada caso é pedido à parte, todos ao mesmo tempo: no histórico todo, cada um leva segundos.
export const CASOS = [
  { value: 'venda', label: 'Venda que não fecha' },
  { value: 'baixas', label: 'Pagamento que não bate com as baixas' },
  { value: 'sem', label: 'Pagamento sem venda nem título' },
  { value: 'aberta', label: 'Pagamento em venda aberta' },
  { value: 'cancelada', label: 'Pagamento em venda cancelada' },
]

const defaultFilters = () => ({
  caso: null,
  // últimos 30 dias: o histórico todo confere as vendas desde 2011 e leva mais de 15 segundos
  data_de: somaDias(hoje(), -30),
  data_ate: null,
  codfilial: null,
})

export const useDivergenciaStore = defineStore(
  'divergencia',
  () => {
    const filters = ref(defaultFilters())
    const items = ref([])
    const limite = ref(0)
    // a lista chegou no limite: ficaram de fora as mais antigas
    const cortada = ref(false)
    const loading = ref(false)
    // a resposta de um filtro antigo não sobrescreve a do atual
    let consulta = 0

    const activeFiltersCount = computed(() => {
      const padrao = defaultFilters()
      return Object.keys(padrao).filter((k) => (filters.value[k] || null) !== padrao[k]).length
    })

    async function fetchItems() {
      const esta = ++consulta
      loading.value = true
      try {
        const casos = filters.value.caso ? [filters.value.caso] : CASOS.map((c) => c.value)
        const respostas = await Promise.all(
          casos.map((caso) =>
            // sem "Desde", ou com uma data antiga, passa dos 15 segundos do padrão
            api.get('v1/pagamento/divergencia', {
              params: { ...filters.value, caso },
              timeout: 60000,
            }),
          ),
        )
        if (esta !== consulta) return
        const todos = respostas.flatMap((r) => r.data.data)
        todos.sort((a, b) => String(b.data).localeCompare(String(a.data)))
        limite.value = respostas[0]?.data.limite ?? 0
        items.value = todos.slice(0, limite.value)
        cortada.value =
          todos.length > limite.value || respostas.some((r) => r.data.data.length >= limite.value)
      } catch (e) {
        if (esta === consulta) notifyError(e, 'Erro ao carregar as divergências')
      } finally {
        if (esta === consulta) loading.value = false
      }
    }

    function clearFilters() {
      filters.value = defaultFilters()
    }

    return {
      filters,
      items,
      limite,
      cortada,
      loading,
      activeFiltersCount,
      fetchItems,
      clearFilters,
    }
  },
  // as datas não ficam guardadas: a tela abre sempre nos últimos 30 dias
  { persist: { pick: ['filters.caso', 'filters.codfilial'] } },
)
