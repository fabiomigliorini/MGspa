import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

const defaultFilters = () => ({
  codproduto: null,
  barras: null,
  produto: null,
  referencia: null,
  preco_de: null,
  preco_ate: null,
  codsecaoproduto: null,
  codfamiliaproduto: null,
  codgrupoproduto: null,
  codsubgrupoproduto: null,
  codmarca: null,
  codncm: null,
  site: null,
  inativo: 1, // 1 = ativos, 2 = inativos, null = todos
})

export const useProdutoStore = defineStore(
  'produto',
  () => {
    const filters = ref(defaultFilters())
    const items = ref([])
    const loading = ref(false)
    const page = ref(0)
    const hasMore = ref(false)

    const activeFiltersCount = computed(() => {
      const f = filters.value
      let count = 0
      for (const [k, v] of Object.entries(f)) {
        if (k === 'inativo') {
          if (v !== 1) count++
        } else if (v !== null && v !== '') {
          count++
        }
      }
      return count
    })

    function montarParams() {
      const params = {}
      for (const [k, v] of Object.entries(filters.value)) {
        if (v !== null && v !== '') params[k] = v
      }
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
        const { data } = await api.get('v1/produto', {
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

    // limpar e aplicar trocam os filtros sem trocar o objeto: o painel lateral guarda a
    // referência dele, e com objeto novo o painel ficava mostrando e mexendo no antigo
    function clearFilters() {
      Object.assign(filters.value, defaultFilters())
    }

    function aplicarFiltros(novos) {
      Object.assign(filters.value, defaultFilters(), novos)
    }

    // a marca escolhida, para o painel mostrar o nome e não o código (o select só conhece as
    // opções que buscou)
    const marcaOpcao = ref(null)

    async function carregarMarcaOpcao(codmarca) {
      try {
        const { data } = await api.get('v1/marca/autocompletar', { params: { codmarca } })
        marcaOpcao.value = data[0] || null
      } catch {
        marcaOpcao.value = null
      }
    }

    function removeLocal(codproduto) {
      items.value = items.value.filter((i) => i.codproduto !== codproduto)
    }

    function upsertLocal(item) {
      const idx = items.value.findIndex((i) => i.codproduto === item.codproduto)
      if (idx >= 0) items.value.splice(idx, 1, item)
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
      aplicarFiltros,
      marcaOpcao,
      carregarMarcaOpcao,
      removeLocal,
      upsertLocal,
    }
  },
  {
    persist: { pick: ['filters', 'marcaOpcao'] },
  },
)
