import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

const defaultFilters = () => ({
  codcheque: null,
  codbanco: null,
  agencia: null,
  numero: null,
  codpessoa: null,
  emitente: null,
  valor_de: null,
  valor_ate: null,
  indstatus: null,
  vencimento_de: null,
  vencimento_ate: null,
})

export const useChequeStore = defineStore(
  'cheque',
  () => {
    const filters = ref(defaultFilters())
    const items = ref([])
    const loading = ref(false)
    const page = ref(0)
    const hasMore = ref(false)

    const activeFiltersCount = computed(() => {
      const f = filters.value
      let count = 0
      Object.keys(defaultFilters()).forEach((k) => {
        if (f[k] !== null && f[k] !== '') count++
      })
      return count
    })

    // a busca em andamento: a rolagem espera por ela em vez de pedir junto
    let emVoo = null
    // a última busca pedida: a resposta de um filtro que já mudou é descartada
    let pedido = 0

    function fetchItems(reset = false) {
      if (!reset && (loading.value || !hasMore.value)) return emVoo
      emVoo = buscarPagina(reset ? 1 : page.value + 1)
      return emVoo
    }

    async function buscarPagina(pagina) {
      const id = ++pedido
      loading.value = true
      try {
        const { data } = await api.get('v1/cheque', {
          params: { ...filters.value, page: pagina },
        })
        if (id !== pedido) return
        const rows = data.data || []
        items.value = pagina === 1 ? rows : [...items.value, ...rows]
        page.value = pagina
        hasMore.value = temMais(data)
      } catch (e) {
        if (id !== pedido) return
        // o interceptor do axios já avisou o erro; para de paginar até a próxima busca
        console.error(e)
        hasMore.value = false
      } finally {
        if (id === pedido) loading.value = false
      }
    }

    function clearFilters() {
      filters.value = defaultFilters()
    }

    return {
      filters,
      items,
      loading,
      page,
      hasMore,
      activeFiltersCount,
      fetchItems,
      clearFilters,
    }
  },
  {
    persist: { pick: ['filters'] },
  },
)
