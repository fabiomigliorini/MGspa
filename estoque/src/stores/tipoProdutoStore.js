import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

const defaultFilters = () => ({
  codtipoproduto: null,
  tipoproduto: null,
})

export const useTipoProdutoStore = defineStore(
  'tipoProduto',
  () => {
    const filters = ref(defaultFilters())
    const items = ref([])
    const loading = ref(false)
    const page = ref(0)
    const hasMore = ref(false)

    const activeFiltersCount = computed(() => {
      const f = filters.value
      let count = 0
      if (f.codtipoproduto) count++
      if (f.tipoproduto) count++
      return count
    })

    function montarParams() {
      const f = filters.value
      const params = {}
      if (f.codtipoproduto) params.codtipoproduto = f.codtipoproduto
      if (f.tipoproduto) params.tipoproduto = f.tipoproduto
      return params
    }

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
        const { data } = await api.get('v1/tipo-produto', {
          params: { ...montarParams(), page: pagina },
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

    function upsertLocal(item) {
      const idx = items.value.findIndex((i) => i.codtipoproduto === item.codtipoproduto)
      if (idx >= 0) items.value.splice(idx, 1, item)
      else items.value.unshift(item)
    }

    function removeLocal(codtipoproduto) {
      items.value = items.value.filter((i) => i.codtipoproduto !== codtipoproduto)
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
      upsertLocal,
      removeLocal,
    }
  },
  {
    persist: { pick: ['filters'] },
  },
)
