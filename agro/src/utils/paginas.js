import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

// Varre todas as páginas de um endpoint paginado: MgModel::$perPage = 50, e o
// 51º registro sumiria da lista sem nenhum aviso. `opcoes` vai pro axios
// (ex.: { skipLoading: true }).
export async function todasPaginas(url, params = {}, opcoes = {}) {
  const todos = []
  let page = 1
  let data
  do {
    ;({ data } = await api.get(url, { ...opcoes, params: { ...params, page } }))
    todos.push(...(Array.isArray(data) ? data : (data.data ?? [])))
    page++
  } while (temMais(data))
  return todos
}
