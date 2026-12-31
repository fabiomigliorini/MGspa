import { ref } from 'vue'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'
import { notifyError } from '@components/notify'

// Lista que carrega ao rolar, uma página por vez (TASK-398). Cada store de domínio cria a sua e
// expõe com o nome da entidade. Só para lista que a pessoa rola: dado que alimenta mapa, select
// ou conta precisa vir inteiro, e para esse é o `todasPaginas`.
export function useListaRolagem(url, pk) {
  const itens = ref([])
  const temMaisItens = ref(false)
  const carregando = ref(false)
  let filtro = null
  let paginas = 0
  // a última busca pedida: a resposta de uma anterior é descartada
  let pedido = 0

  // Do começo. Com o mesmo filtro (salvou, inativou, voltou do detalhe) traz de novo todas as
  // páginas que já estavam na tela, para a lista não encolher
  async function carregar(params = {}) {
    const chave = JSON.stringify(params)
    if (chave !== filtro) {
      filtro = chave
      paginas = 0
      itens.value = []
    }
    const id = ++pedido
    carregando.value = true
    try {
      const todos = []
      let page = 0
      let mais
      do {
        page++
        const { data } = await api.get(url, { params: { ...params, page } })
        if (id !== pedido) return
        todos.push(...data.data)
        mais = temMais(data)
      } while (mais && page < paginas)
      itens.value = todos
      paginas = page
      temMaisItens.value = mais
    } catch (e) {
      if (id !== pedido) return
      temMaisItens.value = false
      notifyError(e)
    } finally {
      if (id === pedido) carregando.value = false
    }
  }

  async function carregarMais() {
    if (carregando.value || !temMaisItens.value) return
    const id = ++pedido
    carregando.value = true
    try {
      const { data } = await api.get(url, { params: { ...JSON.parse(filtro), page: paginas + 1 } })
      if (id !== pedido) return
      // registro criado enquanto rola empurra os outros uma posição, e um deles vem de novo
      const jaVeio = new Set(itens.value.map((i) => i[pk]))
      itens.value = [...itens.value, ...data.data.filter((i) => !jaVeio.has(i[pk]))]
      paginas++
      temMaisItens.value = temMais(data)
    } catch (e) {
      if (id !== pedido) return
      temMaisItens.value = false
      notifyError(e)
    } finally {
      if (id === pedido) carregando.value = false
    }
  }

  return { itens, temMaisItens, carregando, carregar, carregarMais }
}
