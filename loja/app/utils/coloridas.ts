// Os atalhos "Coloridas" e "Preto e branco" do Só algumas: uma sugestão, o cliente confere nas
// miniaturas. A página desenhada com 160 px de largura; tem cor o pixel em que o canal mais forte
// passa o mais fraco em mais de 48 (abaixo disso é cinza: o ruído do escaneado, o papel
// amarelado). É colorida a página com uns 10 pixels de cor: acha até o logotipo pequeno.
const LARGURA = 160
const DIFERENCA = 48
const FRACAO = 0.0003

export async function acharColoridas(
  arquivo: Blob,
  aoProgredir: (feitas: number, total: number) => void,
  sinal: AbortSignal
): Promise<boolean[]> {
  const { doc, fechar } = await abrirPdf(arquivo)
  try {
    const coloridas: boolean[] = []
    for (let n = 1; n <= doc.numPages; n++) {
      if (sinal.aborted) throw new DOMException('cancelado', 'AbortError')
      aoProgredir(n - 1, doc.numPages)
      const canvas = await desenharPagina(doc, n, l => LARGURA / l, true)
      const { data } = canvas.getContext('2d')!.getImageData(0, 0, canvas.width, canvas.height)
      const minimo = Math.max(4, (data.length / 4) * FRACAO)
      let comCor = 0
      for (let i = 0; i < data.length && comCor < minimo; i += 4) {
        const r = data[i]!
        const g = data[i + 1]!
        const b = data[i + 2]!
        if (Math.max(r, g, b) - Math.min(r, g, b) > DIFERENCA) comCor++
      }
      coloridas.push(comCor >= minimo)
    }
    return coloridas
  } finally {
    fechar()
  }
}
