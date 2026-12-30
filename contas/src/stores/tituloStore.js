import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

const defaultFilters = () => ({
  codtitulo: null,
  numero: null,
  nossonumero: null,
  codfilial: null,
  codpessoa: null,
  codgrupoeconomico: null,
  codtipotitulo: null,
  codcontacontabil: null,
  codportador: null,
  codgrupocliente: null,
  codusuariocriacao: null,
  vencimento_de: null,
  vencimento_ate: null,
  emissao_de: null,
  emissao_ate: null,
  criacao_de: null,
  criacao_ate: null,
  liquidacao_de: null,
  liquidacao_ate: null,
  valor_de: null,
  valor_ate: null,
  saldo_de: null,
  saldo_ate: null,
  status: 'A',
  natureza: null,
  gerencial: null,
  boleto: null,
  pagarreceber: null,
  ordem: 'AV',
})

export const useTituloStore = defineStore(
  'titulo',
  () => {
    const filters = ref(defaultFilters())
    const items = ref([])
    const loading = ref(false)
    const page = ref(0)
    const hasMore = ref(false)

    const activeFiltersCount = computed(() => {
      const f = filters.value
      const def = defaultFilters()
      let count = 0
      Object.keys(def).forEach((k) => {
        const v = f[k]
        if (v === null || v === undefined || v === '') return
        if (Array.isArray(v) && v.length === 0) return
        if (v !== def[k]) count++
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
        const { data } = await api.get('v1/titulo', {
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

    function upsertLocal(item) {
      const idx = items.value.findIndex((i) => i.codtitulo === item.codtitulo)
      if (idx >= 0) items.value.splice(idx, 1, item)
      else items.value.unshift(item)
    }

    function removeLocal(codtitulo) {
      items.value = items.value.filter((i) => i.codtitulo !== codtitulo)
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
