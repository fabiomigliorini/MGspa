// As páginas coloridas do PDF (TASK-324): o celular desenha cada página pequena e procura pixel
// com cor, que é o canal mais forte bem acima do mais fraco. É uma sugestão: o cliente confere
// nas miniaturas e marca ou desmarca. O pdf.js só carrega quando alguém pede.

// a largura da miniatura: dá para reconhecer a página e acha até o logotipo pequeno
const LARGURA = 160
// abaixo disso é cinza: o ruído do escaneado, o papel amarelado
const SATURACAO = 48
// a fração da página com cor que já conta como colorida (uns 10 pixels da miniatura)
const FRACAO = 0.0003

// cada página: { pagina, miniatura, miniaturaPb, colorida }; null quando parou no meio
export const acharColoridas = async (arquivo, aoAvancar, parou) => {
  const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs')
  const worker = await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')
  pdfjs.GlobalWorkerOptions.workerSrc = worker.default
  const tarefa = pdfjs.getDocument({ data: await arquivo.arrayBuffer() })
  try {
    const documento = await tarefa.promise
    const canvas = document.createElement('canvas')
    const contexto = canvas.getContext('2d', { willReadFrequently: true })
    const paginas = []
    for (let n = 1; n <= documento.numPages; n++) {
      if (parou()) return null
      const folha = await documento.getPage(n)
      const base = folha.getViewport({ scale: 1 })
      const viewport = folha.getViewport({ scale: LARGURA / base.width })
      canvas.width = Math.floor(viewport.width)
      canvas.height = Math.floor(viewport.height)
      contexto.fillStyle = '#fff'
      contexto.fillRect(0, 0, canvas.width, canvas.height)
      await folha.render({ canvas, viewport }).promise
      folha.cleanup()
      const miniatura = canvas.toDataURL('image/jpeg', 0.7)

      // conta os pixels com cor e, no mesmo passo, deixa a página cinza: como sai no preto e branco
      const imagem = contexto.getImageData(0, 0, canvas.width, canvas.height)
      const d = imagem.data
      let comCor = 0
      for (let i = 0; i < d.length; i += 4) {
        const r = d[i]
        const g = d[i + 1]
        const b = d[i + 2]
        if (Math.max(r, g, b) - Math.min(r, g, b) > SATURACAO) comCor++
        const cinza = Math.round(0.299 * r + 0.587 * g + 0.114 * b)
        d[i] = cinza
        d[i + 1] = cinza
        d[i + 2] = cinza
      }
      contexto.putImageData(imagem, 0, 0)
      paginas.push({
        pagina: n,
        miniatura,
        miniaturaPb: canvas.toDataURL('image/jpeg', 0.7),
        colorida: comCor >= Math.max(4, (d.length / 4) * FRACAO),
      })
      aoAvancar(n, documento.numPages)
    }
    return paginas
  } finally {
    tarefa.destroy()
  }
}
