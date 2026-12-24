// As fotos da montagem no celular: a leitura, com uma prévia pequena para a tela, e o desenho de
// uma foto na folha (na tela, na miniatura e no PDF). Dezenas de fotos de 12 MP não cabem na
// memória do celular: a tela trabalha com a prévia e o PDF abre a original só na hora da folha.
const PREVIA = 1200

export interface FotoLida extends FotoMedida {
  arquivo: File
  nome: string
  // a foto reduzida, já carregada: usada no editor, no enquadrar, na escolha e nas miniaturas
  previa: HTMLImageElement
  urlPrevia: string
}

// o navegador não abriu a foto (formato que ele não lê, arquivo estragado)
export class FotoNaoAbre extends Error {}

function carregarImagem(url: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const imagem = new Image()
    imagem.onload = () => resolve(imagem)
    imagem.onerror = () => reject(new FotoNaoAbre('imagem não abriu'))
    imagem.src = url
  })
}

function canvasParaBlob(canvas: HTMLCanvasElement, qualidade: number): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob(b => (b ? resolve(b) : reject(new Error('canvas vazio'))), 'image/jpeg', qualidade)
  })
}

// o canvas zerado libera a memória na hora (o Safari do iPhone segura até o coletor passar)
export function zerarCanvas(canvas: HTMLCanvasElement) {
  canvas.width = 0
  canvas.height = 0
}

// A largura e a altura são as que o navegador mostra, já de pé como o celular mostra (ele aplica
// a orientação do EXIF ao abrir). A prévia: lado maior até 1200 px, nunca amplia, JPEG 0,85.
export async function lerFoto(chave: string, arquivo: File): Promise<FotoLida> {
  const url = URL.createObjectURL(arquivo)
  const canvas = document.createElement('canvas')
  let largura: number
  let altura: number
  try {
    const original = await carregarImagem(url)
    largura = original.naturalWidth
    altura = original.naturalHeight
    if (!largura || !altura) throw new FotoNaoAbre('imagem sem tamanho')
    const escala = Math.min(1, PREVIA / Math.max(largura, altura))
    canvas.width = Math.max(1, Math.round(largura * escala))
    canvas.height = Math.max(1, Math.round(altura * escala))
    canvas.getContext('2d')!.drawImage(original, 0, 0, canvas.width, canvas.height)
  } finally {
    URL.revokeObjectURL(url)
  }
  try {
    const blob = await canvasParaBlob(canvas, 0.85)
    const urlPrevia = URL.createObjectURL(blob)
    const previa = await carregarImagem(urlPrevia)
    return { chave, arquivo, nome: arquivo.name, largura, altura, previa, urlPrevia }
  } finally {
    zerarCanvas(canvas)
  }
}

export function liberarFoto(foto: FotoLida) {
  URL.revokeObjectURL(foto.urlPrevia)
}

// a original, para o PDF: quem abre fecha
export async function abrirOriginal(arquivo: File): Promise<{ imagem: HTMLImageElement, fechar: () => void }> {
  const url = URL.createObjectURL(arquivo)
  try {
    const imagem = await carregarImagem(url)
    return {
      imagem,
      fechar: () => {
        URL.revokeObjectURL(url)
        imagem.src = ''
      }
    }
  } catch (erro) {
    URL.revokeObjectURL(url)
    throw erro
  }
}

// O recorte da foto no retângulo em que ela aparece na vaga. Girada, vai deitada em torno do
// centro: a largura da foto na altura do retângulo.
export function desenharItem(contexto: CanvasRenderingContext2D, item: ItemFoto, imagem: HTMLImageElement, pxPorMm: number) {
  const d = desenhoDoItem(item)
  const iw = imagem.naturalWidth
  const ih = imagem.naturalHeight
  const sx = item.corte.x * iw
  const sy = item.corte.y * ih
  const sw = item.corte.w * iw
  const sh = item.corte.h * ih
  const x = d.x * pxPorMm
  const y = d.y * pxPorMm
  const w = d.w * pxPorMm
  const h = d.h * pxPorMm
  if (item.rot !== 90) {
    contexto.drawImage(imagem, sx, sy, sw, sh, x, y, w, h)
    return
  }
  contexto.save()
  contexto.translate(x + w / 2, y + h / 2)
  contexto.rotate(Math.PI / 2)
  contexto.drawImage(imagem, sx, sy, sw, sh, -h / 2, -w / 2, h, w)
  contexto.restore()
}

// A miniatura da folha na lista: fundo branco, vagas vazias cinza, as fotos pela prévia. Sem
// linha de corte e sem margem. JPEG 0,8, como endereço de dados.
export function desenharMiniatura(pagina: PaginaFotos, folha: Tamanho, largura: number): string {
  const papel = FOLHA_MM[folha]
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(largura)
  canvas.height = Math.round((largura * papel.a) / papel.l)
  const px = canvas.width / papel.l
  const contexto = canvas.getContext('2d')!
  contexto.fillStyle = '#ffffff'
  contexto.fillRect(0, 0, canvas.width, canvas.height)
  contexto.fillStyle = '#e0e0e0'
  for (const v of pagina.vazias) contexto.fillRect(v.x * px, v.y * px, v.w * px, v.h * px)
  contexto.imageSmoothingQuality = 'high'
  for (const item of pagina.itens) {
    const previa = (item.foto as FotoLida).previa
    if (previa?.complete && previa.naturalWidth) desenharItem(contexto, item, previa, px)
  }
  const url = canvas.toDataURL('image/jpeg', 0.8)
  zerarCanvas(canvas)
  return url
}
