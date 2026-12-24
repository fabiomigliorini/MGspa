// Os atendimentos que este celular abriu: o token é o endereço da página. Ficam só no navegador,
// os 20 últimos, o mais novo primeiro.
export interface PedidoGuardado {
  token: string
  codsetor: number
  codatendimento: number
  criacao: string
  situacao: string
}

const ABERTOS = ['aberto', 'fila', 'chamado', 'pronto']

export function usePedidos() {
  // o guardado estragado vale como nenhum pedido, em vez de derrubar a página
  const pedidos = useLocalStorage<PedidoGuardado[]>('copias:pedidos', [], {
    serializer: {
      read: (texto) => {
        try {
          const lidos = JSON.parse(texto)
          return Array.isArray(lidos) ? lidos.filter(p => p && typeof p.token === 'string') : []
        } catch {
          return []
        }
      },
      write: valor => JSON.stringify(valor)
    }
  })

  const emAberto = computed(() =>
    pedidos.value.filter(p => ABERTOS.includes(p.situacao))
  )

  function guardarPedido(pedido: PedidoGuardado) {
    pedidos.value = [pedido, ...pedidos.value.filter(p => p.token !== pedido.token)].slice(0, 20)
  }

  // A página do atendimento grava a situação que viu: o que já estava na lista fica no mesmo
  // lugar (abrir de novo não muda a ordem), o que não estava entra no começo. Ela consulta a cada
  // 10 s: sem mudança, não grava.
  function atualizarPedido(pedido: PedidoGuardado) {
    const atual = pedidos.value.find(p => p.token === pedido.token)
    if (!atual) return guardarPedido(pedido)
    if (atual.situacao === pedido.situacao) return
    pedidos.value = pedidos.value.map(p => (p.token === pedido.token ? pedido : p))
  }

  // o atendimento que não existe mais sai da lista
  function esquecerPedido(token: string) {
    if (pedidos.value.some(p => p.token === token)) {
      pedidos.value = pedidos.value.filter(p => p.token !== token)
    }
  }

  return { pedidos, emAberto, guardarPedido, atualizarPedido, esquecerPedido }
}
