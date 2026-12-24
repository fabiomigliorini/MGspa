// Os dados do último pedido deste celular: o próximo já vem preenchido.
export interface Cliente {
  nome: string
  celular: string
  cnpj: string
  preferencial: boolean | null
}

export function useCliente() {
  return useLocalStorage<Cliente | null>('copias:cliente', null, {
    serializer: {
      read: (texto) => {
        try {
          const lido = JSON.parse(texto)
          return lido && typeof lido === 'object' ? lido : null
        } catch {
          return null
        }
      },
      write: valor => JSON.stringify(valor)
    }
  })
}
