// O PDF aberto no celular (pdf.js): contar as páginas, ler o tamanho da folha e desenhar as
// páginas para a prévia, as miniaturas e as medições. O pdf.js só carrega quando aparece um
// PDF: a página do setor abre leve.
import type { PDFDocumentProxy } from 'pdfjs-dist'

type Pdfjs = typeof import('pdfjs-dist')

let carregando: Promise<Pdfjs> | null = null

export function carregarPdfjs(): Promise<Pdfjs> {
  carregando ??= Promise.all([
    // o build legacy roda também no Safari dos iPhones mais antigos
    import('pdfjs-dist/legacy/build/pdf.mjs') as Promise<Pdfjs>,
    import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')
  ]).then(([pdfjs, worker]) => {
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default
    return pdfjs
  })
  return carregando
}

export interface PdfAberto {
  doc: PDFDocumentProxy
  fechar: () => void
}

// quem libera o documento no pdf.js é a tarefa que o abriu: fechar() é obrigatório
export async function abrirPdf(arquivo: Blob): Promise<PdfAberto> {
  const pdfjs = await carregarPdfjs()
  const tarefa = pdfjs.getDocument({ data: new Uint8Array(await arquivo.arrayBuffer()) })
  try {
    const doc = await tarefa.promise
    return { doc, fechar: () => void tarefa.destroy() }
  } catch (erro) {
    void tarefa.destroy()
    throw erro
  }
}

export interface InfoPdf {
  paginas: number
  formato: Tamanho
  // altura ÷ largura da primeira página
  proporcao: number
}

// O que não abre (senha, arquivo estragado) volta nulo: o servidor conta e diz o motivo no envio.
// A3 quando o lado maior passa de 1100 pt: entre o A4 (842) e o A3 (1191).
export async function lerPdf(arquivo: Blob): Promise<InfoPdf | null> {
  try {
    const { doc, fechar } = await abrirPdf(arquivo)
    try {
      const pagina = await doc.getPage(1)
      const { width, height } = pagina.getViewport({ scale: 1 })
      pagina.cleanup()
      return {
        paginas: doc.numPages,
        formato: Math.max(width, height) >= 1100 ? 'A3' : 'A4',
        proporcao: height / width
      }
    } finally {
      fechar()
    }
  } catch {
    return null
  }
}

// A página num canvas, sobre branco (o fundo do PDF é transparente). A escala vem do tamanho
// da página em pontos (72 por polegada). O contexto é criado aqui, com transparência: no canvas
// opaco que o pdf.js cria, o Chrome desenha o texto preto com bordas coloridas (o antialiasing
// por subpixel), e a página de texto parecia colorida. leitura: os pixels vão ser lidos.
export async function desenharPagina(
  doc: PDFDocumentProxy,
  numero: number,
  escala: (largura: number, altura: number) => number,
  leitura = false
): Promise<HTMLCanvasElement> {
  const pagina = await doc.getPage(numero)
  try {
    const base = pagina.getViewport({ scale: 1 })
    const viewport = pagina.getViewport({ scale: escala(base.width, base.height) })
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.floor(viewport.width))
    canvas.height = Math.max(1, Math.floor(viewport.height))
    const contexto = canvas.getContext('2d', { willReadFrequently: leitura })!
    contexto.fillStyle = '#ffffff'
    contexto.fillRect(0, 0, canvas.width, canvas.height)
    await pagina.render({ canvas: null, canvasContext: contexto, viewport, background: '#ffffff' }).promise
    return canvas
  } finally {
    pagina.cleanup()
  }
}

export function canvasParaUrl(canvas: HTMLCanvasElement, qualidade = 0.85): Promise<string> {
  return new Promise((resolve, reject) => {
    canvas.toBlob(
      blob => (blob ? resolve(URL.createObjectURL(blob)) : reject(new Error('canvas vazio'))),
      'image/jpeg',
      qualidade
    )
  })
}
