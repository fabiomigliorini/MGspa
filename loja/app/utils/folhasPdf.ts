// O PDF das folhas montadas: uma página por folha que tem foto, na ordem, cada uma uma imagem
// JPEG do tamanho exato do papel desenhada das fotos originais (a margem de 5 mm já vai dentro,
// em branco; sem marca de corte nem sangria). Tenta da melhor qualidade para a mais leve até
// caber no limite de quem recebe. O jsPDF só carrega no Concluir.

// o Safari do iPhone não desenha canvas acima de uns 16,7 milhões de pixels
const PIXELS_MAXIMO = 16_000_000
// a casca do PDF é pouca coisa: uns poucos KB por página
const CASCA_POR_FOLHA = 20_000
// a linha de corte, em mm
const LINHA_DE_CORTE = 0.15

const TENTATIVAS = [
  { dpi: 300, qualidade: 0.9 },
  { dpi: 300, qualidade: 0.8 },
  { dpi: 250, qualidade: 0.75 },
  { dpi: 200, qualidade: 0.7 }
]

// nem a qualidade mais leve coube no limite de tamanho
export class MontagemGrandeDemais extends Error {}

// o A4 cabe a 406 dpi; o A3 para em 287 (a 300 passaria do limite do canvas)
function dpiMaximo(folha: Tamanho): number {
  const papel = FOLHA_MM[folha]
  return Math.floor(Math.sqrt(PIXELS_MAXIMO / ((papel.l / 25.4) * (papel.a / 25.4))))
}

function canvasParaJpeg(canvas: HTMLCanvasElement, qualidade: number): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob(b => (b ? resolve(b) : reject(new Error('canvas vazio'))), 'image/jpeg', qualidade)
  })
}

// Cada original abre uma vez por folha (as fotos repetidas reaproveitam) e fecha no fim dela.
// Desenha na ordem dos itens (o último por cima) e, depois, a linha de corte em volta da vaga.
async function desenharFolha(pagina: PaginaFotos, folha: Tamanho, dpi: number, qualidade: number): Promise<Blob> {
  const papel = FOLHA_MM[folha]
  const px = dpi / 25.4
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(papel.l * px)
  canvas.height = Math.round(papel.a * px)
  const abertas = new Map<string, Awaited<ReturnType<typeof abrirOriginal>>>()
  try {
    const contexto = canvas.getContext('2d')!
    contexto.fillStyle = '#ffffff'
    contexto.fillRect(0, 0, canvas.width, canvas.height)
    contexto.imageSmoothingEnabled = true
    contexto.imageSmoothingQuality = 'high'
    for (const item of pagina.itens) {
      let original = abertas.get(item.foto.chave)
      if (!original) {
        original = await abrirOriginal((item.foto as FotoLida).arquivo)
        abertas.set(item.foto.chave, original)
      }
      desenharItem(contexto, item, original.imagem, px)
    }
    contexto.strokeStyle = '#bdbdbd'
    contexto.lineWidth = LINHA_DE_CORTE * px
    for (const item of pagina.itens) {
      if (item.linha) contexto.strokeRect(item.x * px, item.y * px, item.w * px, item.h * px)
    }
    return await canvasParaJpeg(canvas, qualidade)
  } finally {
    abertas.forEach(o => o.fechar())
    zerarCanvas(canvas)
  }
}

// tamanhoMaximo em bytes, nulo sem limite; aoAvancar(i, n) antes de desenhar cada folha
export async function gerarPdfFolhas(
  paginas: PaginaFotos[],
  folha: Tamanho,
  tamanhoMaximo: number | null,
  aoAvancar: (atual: number, total: number) => void
): Promise<File> {
  const folhas = paginas.filter(p => p.itens.length)
  const maximo = dpiMaximo(folha)
  let imagens: Uint8Array[] | null = null
  for (const tentativa of TENTATIVAS) {
    const dpi = Math.min(tentativa.dpi, maximo)
    const feitas: Uint8Array[] = []
    let soma = 0
    for (const [i, pagina] of folhas.entries()) {
      aoAvancar(i + 1, folhas.length)
      const jpeg = await desenharFolha(pagina, folha, dpi, tentativa.qualidade)
      soma += jpeg.size
      // já passou: nem adianta desenhar o resto nesta qualidade
      if (tamanhoMaximo && soma + CASCA_POR_FOLHA * folhas.length > tamanhoMaximo) break
      feitas.push(new Uint8Array(await jpeg.arrayBuffer()))
    }
    if (feitas.length === folhas.length) {
      imagens = feitas
      break
    }
  }
  if (!imagens) throw new MontagemGrandeDemais('São fotos demais para uma montagem só. Divida em duas montagens.')

  const { jsPDF } = await import('jspdf')
  const papel = FOLHA_MM[folha]
  const pdf = new jsPDF({ unit: 'mm', format: folha === 'A3' ? 'a3' : 'a4', orientation: 'portrait', compress: true })
  imagens.forEach((jpeg, i) => {
    if (i) pdf.addPage()
    // o JPEG vai como veio, sem recompressão
    pdf.addImage(jpeg, 'JPEG', 0, 0, papel.l, papel.a, undefined, 'NONE')
  })
  const n = imagens.length
  return new File([pdf.output('blob')], `Fotos ${folha} - ${n} ${n === 1 ? 'folha' : 'folhas'}.pdf`, { type: 'application/pdf' })
}
