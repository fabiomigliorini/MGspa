import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { hoje } from '@components/utils/datas'
import { temMais } from '@components/utils/paginacao'

const defaultFilters = () => ({
  inativo: 0, // 0 = ativos | 1 = inativos | 9 = todos
  conferidos: false, // false = a conferir | true = já conferidos
  dataCorte: hoje(),
})

export const useConferenciaStore = defineStore('conferencia', () => {
  // Parâmetros da conferência (definidos na tela de setup)
  const setup = ref({
    codestoquelocal: null,
    estoquelocal: null,
    fiscal: false,
    conferenciaperiodica: false,
    codmarca: null,
    marca: null,
    data: null, // datetime ISO em que o ajuste será lançado
  })

  const filters = ref(defaultFilters())
  const produtos = ref([])
  const local = ref(null)
  const marcaInfo = ref(null)
  const loading = ref(false)
  const page = ref(0)
  const hasMore = ref(false)

  const activeFiltersCount = computed(() => {
    const f = filters.value
    let count = 0
    if (f.inativo !== 0) count++
    if (f.dataCorte !== hoje()) count++
    return count
  })

  function aplicarParamsRota(params) {
    setup.value.codestoquelocal = Number(params.codestoquelocal)
    setup.value.codmarca = Number(params.codmarca) || null
    setup.value.fiscal = params.fiscal === '1' || params.fiscal === 1
    setup.value.conferenciaperiodica =
      params.conferenciaperiodica === '1' || params.conferenciaperiodica === 1
    setup.value.data = params.data
  }

  // a busca em andamento: a rolagem espera por ela em vez de pedir junto
  let emVoo = null
  // a última busca pedida: a resposta de um filtro que já mudou é descartada
  let pedido = 0

  function fetchListagem(reset = false) {
    if (!reset && (loading.value || !hasMore.value)) return emVoo
    emVoo = buscarPagina(reset ? 1 : page.value + 1)
    return emVoo
  }

  async function buscarPagina(pagina) {
    const id = ++pedido
    loading.value = true
    try {
      const params = {
        codestoquelocal: setup.value.codestoquelocal,
        // no endereço vai 1 ou 0: o servidor recusa "true" e "false" por extenso
        fiscal: setup.value.fiscal ? 1 : 0,
        conferenciaperiodica: setup.value.conferenciaperiodica ? 1 : 0,
        inativo: filters.value.inativo,
        conferidos: filters.value.conferidos ? 1 : 0,
        dataCorte: filters.value.dataCorte,
        page: pagina,
      }
      if (setup.value.codmarca) params.codmarca = setup.value.codmarca
      const { data } = await api.get('v1/estoque-saldo-conferencia/busca-listagem', { params })
      if (id !== pedido) return
      const rows = data.produtos || []
      if (pagina === 1) {
        local.value = data.local ?? null
        marcaInfo.value = data.marca ?? null
        produtos.value = rows
      } else {
        produtos.value = [...produtos.value, ...rows]
      }
      page.value = pagina
      hasMore.value = temMais({ data: rows, per_page: data.per_page })
    } catch (e) {
      if (id !== pedido) return
      // o interceptor do axios já avisou o erro; para de paginar até a próxima busca
      console.error(e)
      hasMore.value = false
    } finally {
      if (id === pedido) loading.value = false
    }
  }

  function setConferidos(valor) {
    filters.value.conferidos = valor
  }

  function clearFilters() {
    const periodicaAtual = filters.value.conferidos
    filters.value = defaultFilters()
    filters.value.conferidos = periodicaAtual
  }

  return {
    setup,
    filters,
    produtos,
    local,
    marcaInfo,
    loading,
    page,
    hasMore,
    activeFiltersCount,
    aplicarParamsRota,
    fetchListagem,
    setConferidos,
    clearFilters,
  }
})
