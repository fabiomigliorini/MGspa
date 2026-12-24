// As prévias dos arquivos do atendimento, baixadas do servidor uma vez só enquanto a página está
// aberta (ela se atualiza sozinha e o PDF grande demora) e uma de cada vez, na ordem dos arquivos.
// O arquivo que o balcão incluiu depois baixa na consulta seguinte. Ficam só na memória.
const TEMPO_DOWNLOAD = 120000

export function usePreviasAtendimento(token: string) {
  const { $api } = useNuxtApp()

  // sem entrada: ainda não baixou; null: sem prévia (apagado do disco ou o download falhou)
  const previas = shallowReactive(new Map<number, File | null>())

  let fila = Promise.resolve()
  let ativo = true
  const saida = new AbortController()

  function baixar(arquivos: ArquivoAtendimento[]) {
    fila = fila.then(async () => {
      for (const a of arquivos) {
        if (!ativo) return
        if (previas.has(a.codatendimentoarquivo)) continue
        if (a.apagado) {
          previas.set(a.codatendimentoarquivo, null)
          continue
        }
        try {
          const blob = await $api<Blob>(
            `v1/atendimento/publico/atendimento/${token}/arquivo/${a.codatendimentoarquivo}`,
            { responseType: 'blob', timeout: TEMPO_DOWNLOAD, signal: saida.signal }
          )
          // o tipo é o Content-Type da resposta: a prévia mostra imagem como imagem e o resto como PDF
          previas.set(a.codatendimentoarquivo, new File([blob], a.nome, { type: blob.type }))
        } catch {
          previas.set(a.codatendimentoarquivo, null)
        }
      }
    })
  }

  onScopeDispose(() => {
    ativo = false
    saida.abort()
  })

  return { previas, baixar }
}
