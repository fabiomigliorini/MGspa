import { defineStore } from 'pinia'
import nfseDfeService from '../services/nfseDfeService'
import { temMais } from '@components/utils/paginacao'

// Caixa de DF-e da NFS-e (ADN), no mesmo formato da store do DF-e das NF-e (TASK-279)

// a última busca pedida: a resposta de um filtro que já mudou é descartada
let pedido = 0

export const useNfseDfeStore = defineStore('nfseDfe', {
  persist: {
    pick: ['filters'],
  },
  state: () => ({
    items: [],
    pagination: {
      page: 1,
      perPage: 50,
      hasMore: true,
      loading: false,
    },
    filters: {
      codfilial: null,
      datade: null,
      dataate: null,
      nfsechave: null,
      tipodocumento: null,
      emitida: null,
      nsude: null,
      nsuate: null,
    },
    initialLoadDone: false,
  }),

  getters: {
    hasActiveFilters: (state) => {
      return Object.values(state.filters).some((value) => value !== null && value !== '')
    },

    activeFiltersCount: (state) => {
      return Object.values(state.filters).filter((value) => value !== null && value !== '').length
    },
  },

  actions: {
    async fetchItems(reset = false) {
      if (!reset && (this.pagination.loading || !this.pagination.hasMore)) {
        return
      }

      const id = ++pedido

      if (reset) {
        this.items = []
        this.pagination.page = 1
        this.pagination.hasMore = true
      }

      try {
        this.pagination.loading = true

        const params = {
          ...this.filters,
          page: this.pagination.page,
        }

        const response = await nfseDfeService.list(params)
        if (id !== pedido) return

        const newItems = response.data || []

        if (reset) {
          this.items = newItems
        } else {
          this.items.push(...newItems)
        }

        this.pagination.hasMore = temMais(response)

        if (this.pagination.hasMore) {
          this.pagination.page++
        }

        this.initialLoadDone = true

        return response
      } catch (error) {
        if (id !== pedido) return
        console.error('Erro ao buscar a caixa de DF-e da NFS-e:', error)
        throw error
      } finally {
        if (id === pedido) this.pagination.loading = false
      }
    },

    setFilters(filters) {
      this.filters = { ...this.filters, ...filters }
      this.initialLoadDone = false
    },

    clearFilters() {
      this.filters = {
        codfilial: null,
        datade: null,
        dataate: null,
        nfsechave: null,
        tipodocumento: null,
        emitida: null,
        nsude: null,
        nsuate: null,
      }
      this.initialLoadDone = false
    },
  },
})
