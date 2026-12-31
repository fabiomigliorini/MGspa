import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'
import { notifySuccess, notifyError } from '@components/notify'

// Livro de ocorrências (TASK-205): o que o caixa cancelou, removeu, diminuiu, descontou ou esqueceu
// aberto, para o gerente conferir. Rotas v1/ocorrencia.

const defaultFilters = () => ({
  codfilial: null,
  codpdv: null,
  tipo: null,
  codusuario: null,
  data_de: null,
  data_ate: null,
  situacao: 'pendente',
  ordem: 'recentes',
})

export const useOcorrenciaStore = defineStore(
  'ocorrencia',
  () => {
    const filters = ref(defaultFilters())
    const items = ref([])
    const ocorrencia = ref(null)
    const loading = ref(false)
    const salvando = ref(false)
    const page = ref(0)
    const hasMore = ref(false)

    const activeFiltersCount = computed(() => {
      const f = filters.value
      const padrao = defaultFilters()
      return Object.keys(padrao).filter((k) => f[k] !== null && f[k] !== '' && f[k] !== padrao[k])
        .length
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
        const { data } = await api.get('v1/ocorrencia', {
          params: { ...filters.value, page: pagina },
        })
        if (id !== pedido) return
        const rows = data.data || []
        items.value = pagina === 1 ? rows : [...items.value, ...rows]
        page.value = pagina
        hasMore.value = temMais(data)
      } catch (e) {
        if (id !== pedido) return
        notifyError(e, 'Erro ao buscar as ocorrências')
        hasMore.value = false
      } finally {
        if (id === pedido) loading.value = false
      }
    }

    // tela da ocorrência: ela com as auditorias amarradas
    async function carregar(codocorrencia) {
      loading.value = true
      try {
        const { data } = await api.get(`v1/ocorrencia/${codocorrencia}`)
        ocorrencia.value = data.data
      } catch (e) {
        notifyError(e, 'Erro ao buscar a ocorrência')
      } finally {
        loading.value = false
      }
    }

    function substituir(linha) {
      const i = items.value.findIndex((o) => o.codocorrencia === linha.codocorrencia)
      if (i > -1) items.value[i] = linha
      if (ocorrencia.value?.codocorrencia === linha.codocorrencia) ocorrencia.value = linha
    }

    async function conferir(codocorrencia, observacao) {
      salvando.value = true
      try {
        const { data } = await api.post(`v1/ocorrencia/${codocorrencia}/conferir`, { observacao })
        substituir(data.data)
        notifySuccess('Conferida')
        return data.data
      } catch (e) {
        notifyError(e)
        return null
      } finally {
        salvando.value = false
      }
    }

    async function reabrir(codocorrencia, justificativa) {
      salvando.value = true
      try {
        const { data } = await api.delete(`v1/ocorrencia/${codocorrencia}/conferir`, {
          data: { justificativa },
        })
        substituir(data.data)
        notifySuccess('Reaberta')
        return data.data
      } catch (e) {
        notifyError(e)
        return null
      } finally {
        salvando.value = false
      }
    }

    function clearFilters() {
      filters.value = defaultFilters()
    }

    return {
      filters,
      items,
      ocorrencia,
      loading,
      salvando,
      page,
      hasMore,
      activeFiltersCount,
      fetchItems,
      carregar,
      conferir,
      reabrir,
      clearFilters,
    }
  },
  {
    persist: { pick: ['filters'] },
  },
)
