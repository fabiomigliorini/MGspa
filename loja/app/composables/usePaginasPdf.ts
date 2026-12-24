// As páginas de um PDF desenhadas para a tela, sob demanda e uma de cada vez: a apostila de 300
// páginas não trava o celular. Cada página vira uma imagem (object URL), liberada ao sair.
export function usePaginasPdf(arquivo: MaybeRefOrGetter<Blob | null>) {
  const total = ref<number | null>(null)
  // altura ÷ largura da primeira página; o A4 até saber
  const proporcao = ref(1.414)
  const falhou = ref(false)

  let aberto: Promise<PdfAberto | null> = Promise.resolve(null)
  let vez: Promise<unknown> = Promise.resolve()
  const urls: string[] = []

  function fechar() {
    void aberto.then(a => a?.fechar())
    aberto = Promise.resolve(null)
    urls.splice(0).forEach(u => URL.revokeObjectURL(u))
  }

  watch(() => toValue(arquivo), (blob) => {
    fechar()
    total.value = null
    falhou.value = false
    if (!blob) return
    // a resposta de um arquivo trocado no meio do caminho não desenha por cima do novo
    const este = abrirPdf(blob).then(async (a) => {
      if (este !== aberto) {
        a.fechar()
        return null
      }
      total.value = a.doc.numPages
      const pagina = await a.doc.getPage(1)
      const { width, height } = pagina.getViewport({ scale: 1 })
      proporcao.value = height / width
      pagina.cleanup()
      return a
    }).catch(() => {
      if (este === aberto) falhou.value = true
      return null
    })
    aberto = este
  }, { immediate: true })

  // a página com a largura em pixels de tela (vezes a densidade, para ficar nítida)
  function desenhar(numero: number, largura: number, qualidade = 0.85): Promise<string | null> {
    const doc = aberto
    const feito = vez.then(async () => {
      const a = await doc
      if (!a || doc !== aberto) return null
      try {
        const canvas = await desenharPagina(a.doc, numero, l => largura / l)
        const url = await canvasParaUrl(canvas, qualidade)
        if (doc !== aberto) {
          URL.revokeObjectURL(url)
          return null
        }
        urls.push(url)
        return url
      } catch {
        return null
      }
    })
    vez = feito
    return feito
  }

  onScopeDispose(fechar)

  return { total, proporcao, falhou, desenhar }
}
