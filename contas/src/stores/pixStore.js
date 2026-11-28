import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'

const defaultFilters = () => ({
  nome: null,
  cpf: null,
  sort: 'horario',
  negocio: 'todos',
  codportador: null,
  horarioinicial: null,
  horariofinal: null,
  valorinicial: null,
  valorfinal: null,
})

// Três listas, cada uma com a sua paginação: cobranças ainda não pagas, PIX novos (o "sem
// uso" da TASK-219: ninguém usou num pagamento nem marcou) e PIX utilizados. As chaves internas
// (semUso, usados) e o parâmetro uso do servidor seguem o nome antigo
const ROTAS = {
  pendentes: { url: 'v1/pix/pendentes', params: {} },
  semUso: { url: 'v1/pix', params: { uso: 'sem' } },
  usados: { url: 'v1/pix', params: { uso: 'usado' } },
}

// geracao: a recarga vale mesmo com uma busca em andamento, cuja resposta é descartada
const novaLista = () => ({
  items: [],
  page: 1,
  hasMore: true,
  loading: false,
  velha: false,
  geracao: 0,
})

export const usePixStore = defineStore(
  'pix',
  () => {
    const filters = ref(defaultFilters())
    const listas = ref({ pendentes: novaLista(), semUso: novaLista(), usados: novaLista() })
    // card recolhido: só o título, sem carregar mais (lembrado no navegador)
    const recolhidos = ref({ pendentes: false, semUso: false, usados: false })

    const activeFiltersCount = computed(() => {
      const f = filters.value
      let count = 0
      if (f.nome) count++
      if (f.cpf) count++
      if (f.sort !== 'horario') count++
      if (f.negocio !== 'todos') count++
      if (f.codportador) count++
      if (f.horarioinicial) count++
      if (f.horariofinal) count++
      if (f.valorinicial) count++
      if (f.valorfinal) count++
      return count
    })

    async function fetchLista(chave, reset = false) {
      const lista = listas.value[chave]
      if (reset) {
        lista.geracao++
        lista.page = 1
        lista.hasMore = true
        lista.velha = false
      } else if (!lista.hasMore || lista.loading) {
        return
      }
      const geracao = lista.geracao

      lista.loading = true
      try {
        const rota = ROTAS[chave]
        const params = { ...filters.value, ...rota.params, page: lista.page, per_page: 50 }
        const { data } = await api.get(rota.url, { params })
        if (geracao != lista.geracao) {
          return
        }
        const rows = data.data || []
        lista.items = reset ? rows : [...lista.items, ...rows]
        lista.hasMore = rows.length >= 50
        lista.page++
      } finally {
        if (geracao == lista.geracao) {
          lista.loading = false
        }
      }
    }

    // as três listas; a recolhida não busca nada e recarrega quando expandir
    async function fetchItems(reset = false) {
      await Promise.all(
        Object.keys(listas.value).map((chave) => {
          if (recolhidos.value[chave]) {
            listas.value[chave].velha = listas.value[chave].velha || reset
            return null
          }
          return fetchLista(chave, reset)
        }),
      )
    }

    function alternar(chave) {
      recolhidos.value[chave] = !recolhidos.value[chave]
      const lista = listas.value[chave]
      if (!recolhidos.value[chave] && (lista.velha || lista.items.length == 0)) {
        fetchLista(chave, true)
      }
    }

    function clearFilters() {
      filters.value = defaultFilters()
    }

    // o uso do PIX relido do servidor: usado vai para a lista dos usados, desmarcado volta para a
    // dos sem uso
    function aplicarUso(uso) {
      const origem = ['semUso', 'usados'].find((chave) =>
        listas.value[chave].items.some((i) => i.codpix == uso.codpix),
      )
      if (!origem) {
        return
      }
      const lista = listas.value[origem]
      const item = lista.items.find((i) => i.codpix == uso.codpix)
      item.utilizacao = uso.utilizacao
      item.usuarioutilizacao = uso.usuarioutilizacao
      item.codpagamento = uso.codpagamento
      const destino = item.utilizacao ? 'usados' : 'semUso'
      if (destino != origem) {
        lista.items = lista.items.filter((i) => i.codpix != uso.codpix)
        listas.value[destino].items.unshift(item)
      }
    }

    // o PIX para usar: valor, data, conta, a pessoa do pagador e se já foi usado
    async function carregarUso(codpix) {
      const { data } = await api.get(`v1/pix/${codpix}`)
      aplicarUso(data.data)
      return data.data
    }

    // à mão, no PIX sem pagamento ligado
    async function marcar(codpix) {
      const { data } = await api.post(`v1/pix/${codpix}/utilizacao`)
      aplicarUso(data.data)
    }

    async function desmarcar(codpix) {
      const { data } = await api.delete(`v1/pix/${codpix}/utilizacao`)
      aplicarUso(data.data)
    }

    return {
      filters,
      listas,
      recolhidos,
      activeFiltersCount,
      fetchLista,
      fetchItems,
      alternar,
      clearFilters,
      carregarUso,
      marcar,
      desmarcar,
    }
  },
  {
    persist: { pick: ['filters', 'recolhidos'] },
  },
)
