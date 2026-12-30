// =====================================================================
// Paginação compartilhada MGspa
// Importar como: import { temMais } from '@components/utils/paginacao'
//
// Lista não mostra nem conta o total de registros (TASK-398). Para saber se tem mais página,
// compara o que veio com o que foi pedido: vieram os 50 pedidos, tem mais; vieram menos, acabou.
// =====================================================================

// corpo = o que a API devolveu: { data: [...], meta: { per_page } } do Resource, ou
// { data: [...], per_page } do paginador direto. O per_page é quanto o servidor buscou
export function temMais(corpo) {
  const pedidos = Number(corpo?.meta?.per_page ?? corpo?.per_page)
  return pedidos > 0 && (corpo.data?.length ?? 0) >= pedidos
}
