// A prova de que o cliente leu o QR do totem ("{expira}.{assinatura}", vale 1 hora), guardada
// por setor: quem leu o QR há meia hora e abre pelo link continua na loja.
export interface Presenca {
  prova: string
  // segundos; a leitura foi uma hora antes
  expira: number
}

export function usePresencas() {
  const presencas = useLocalStorage<Record<string, string>>('copias:presencas', {}, {
    serializer: {
      read: (texto) => {
        try {
          const lido = JSON.parse(texto)
          return lido && typeof lido === 'object' && !Array.isArray(lido) ? lido : {}
        } catch {
          return {}
        }
      },
      write: valor => JSON.stringify(valor)
    }
  })

  function apagar(codsetor: number) {
    const { [codsetor]: _, ...resto } = presencas.value
    presencas.value = resto
  }

  // a vencida sai ao ser lida
  function valida(codsetor: number): Presenca | null {
    const prova = presencas.value[codsetor]
    if (typeof prova !== 'string') return null
    const expira = Number(prova.split('.')[0])
    if (!(expira * 1000 > Date.now())) {
      apagar(codsetor)
      return null
    }
    return { prova, expira }
  }

  // leu de novo, vale a primeira leitura
  function guardar(codsetor: number, prova: string) {
    if (valida(codsetor)) return
    presencas.value = { ...presencas.value, [codsetor]: prova }
  }

  return { valida, guardar, apagar }
}
