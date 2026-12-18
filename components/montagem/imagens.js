// Montagem de fotos (TASK-324): ler as fotos do celular e desenhar as folhas no PDF.
//
// Dezenas de fotos de 12 MP não cabem na memória do celular: a tela trabalha com uma prévia
// pequena de cada foto, e o PDF abre a original só na hora de desenhar a folha dela.
import { desenho } from './encaixe'

// o lado maior da prévia, em pixels
const PREVIA = 1200
// o Safari do iPhone não desenha canvas acima de 16,7 milhões de pixels: o A3 a 300 dpi passa
const PIXELS_MAXIMO = 16000000
// do melhor para o mais leve: se o PDF passar do tamanho que o servidor aceita, tenta o próximo
const QUALIDADES = [
  { dpi: 300, jpeg: 0.9 },
  { dpi: 300, jpeg: 0.8 },
  { dpi: 250, jpeg: 0.75 },
  { dpi: 200, jpeg: 0.7 },
]
// a linha de corte entre as fotos do tamanho padrão
const LINHA_MM = 0.15
const LINHA_COR = '#bdbdbd'

// erro com texto para mostrar ao cliente (os outros são da máquina: quem usa mostra um genérico)
const aviso = (texto) => Object.assign(new Error(texto), { aviso: true })

const carregar = (url) =>
  new Promise((resolver, rejeitar) => {
    const img = new Image()
    img.onload = () => resolver(img)
    img.onerror = () => rejeitar(new Error('imagem'))
    img.src = url
  })

const paraBlob = (canvas, qualidade) =>
  new Promise((resolver, rejeitar) =>
    canvas.toBlob(
      (b) => (b ? resolver(b) : rejeitar(new Error('canvas'))),
      'image/jpeg',
      qualidade,
    ),
  )

// a foto escolhida: o tamanho dela (já de pé, como o celular mostra) e a prévia
export const lerFoto = async (arquivo) => {
  const url = URL.createObjectURL(arquivo)
  try {
    const img = await carregar(url).catch(() => {
      throw aviso(`Não consegui abrir a foto ${arquivo.name}. Mande em JPG ou PNG.`)
    })
    const largura = img.naturalWidth
    const altura = img.naturalHeight
    const escala = Math.min(1, PREVIA / Math.max(largura, altura))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(largura * escala)
    canvas.height = Math.round(altura * escala)
    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height)
    const blob = await paraBlob(canvas, 0.85)
    canvas.width = 0
    canvas.height = 0
    const previa = await carregar(URL.createObjectURL(blob))
    return { arquivo, nome: arquivo.name, largura, altura, previa }
  } finally {
    URL.revokeObjectURL(url)
  }
}

// a miniatura da foto para uma lista: pequena, para muitas fotos não pesarem no celular. Devolve o
// endereço (blob:) da imagem; quem usa libera com URL.revokeObjectURL
export const lerMiniatura = async (arquivo, lado = 160) => {
  const url = URL.createObjectURL(arquivo)
  try {
    const img = await carregar(url)
    const escala = Math.min(1, lado / Math.max(img.naturalWidth, img.naturalHeight))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(img.naturalWidth * escala)
    canvas.height = Math.round(img.naturalHeight * escala)
    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height)
    const blob = await paraBlob(canvas, 0.7)
    canvas.width = 0
    canvas.height = 0
    return URL.createObjectURL(blob)
  } finally {
    URL.revokeObjectURL(url)
  }
}

// o lado maior que a foto precisa para encher um A3 (420 mm) a 300 dpi
const LADO_A3 = 4961

// a foto que sobe para o balcão reabrir a montagem (TASK-330): a que passa do necessário para um
// A3 a 300 dpi, do limite do canvas do iPhone ou do tamanho que o servidor aceita vai reduzida,
// em JPEG; as outras sobem como estão
export const reduzirFoto = async (arquivo, tamanhoMaximo = null) => {
  const url = URL.createObjectURL(arquivo)
  try {
    const img = await carregar(url)
    const largura = img.naturalWidth
    const altura = img.naturalHeight
    const escala = Math.min(
      1,
      LADO_A3 / Math.max(largura, altura),
      Math.sqrt(PIXELS_MAXIMO / (largura * altura)),
    )
    const tipoAceito = ['image/jpeg', 'image/png', 'image/webp'].includes(arquivo.type)
    if (escala >= 1 && tipoAceito && (!tamanhoMaximo || arquivo.size <= tamanhoMaximo)) {
      return arquivo
    }
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(largura * escala)
    canvas.height = Math.round(altura * escala)
    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height)
    let blob = null
    try {
      for (const qualidade of [0.92, 0.85, 0.75]) {
        blob = await paraBlob(canvas, qualidade)
        if (!tamanhoMaximo || blob.size <= tamanhoMaximo) break
      }
    } finally {
      canvas.width = 0
      canvas.height = 0
    }
    const nome = arquivo.name.replace(/\.[^.]*$/, '') + '.jpg'
    return new File([blob], nome, { type: 'image/jpeg' })
  } finally {
    URL.revokeObjectURL(url)
  }
}

export const liberarFoto = (foto) => {
  if (foto.previa?.src?.startsWith('blob:')) URL.revokeObjectURL(foto.previa.src)
}

// desenha a foto do item no contexto (em mm, com a escala já aplicada)
export const desenharItem = (ctx, item, img) => {
  const d = desenho(item)
  const { corte } = item
  const sx = corte.x * img.naturalWidth
  const sy = corte.y * img.naturalHeight
  const sw = corte.w * img.naturalWidth
  const sh = corte.h * img.naturalHeight
  ctx.save()
  ctx.translate(d.x + d.w / 2, d.y + d.h / 2)
  if (item.rot) {
    // girada: a largura da foto vai na altura da vaga
    ctx.rotate(Math.PI / 2)
    ctx.drawImage(img, sx, sy, sw, sh, -d.h / 2, -d.w / 2, d.h, d.w)
  } else {
    ctx.drawImage(img, sx, sy, sw, sh, -d.w / 2, -d.h / 2, d.w, d.h)
  }
  ctx.restore()
}

// uma folha em JPEG, com as fotos originais
const desenharFolha = async (pagina, folha, dpi, qualidade) => {
  const pxPorMm = dpi / 25.4
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(folha.largura * pxPorMm)
  canvas.height = Math.round(folha.altura * pxPorMm)
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.imageSmoothingQuality = 'high'
  ctx.scale(pxPorMm, pxPorMm)

  // cada original abre uma vez por folha e sai da memória no fim dela
  const abertas = new Map()
  try {
    for (const item of pagina.itens) {
      if (!abertas.has(item.foto)) {
        const url = URL.createObjectURL(item.foto.arquivo)
        abertas.set(item.foto, { url, img: await carregar(url) })
      }
      desenharItem(ctx, item, abertas.get(item.foto).img)
    }
  } finally {
    for (const { url } of abertas.values()) URL.revokeObjectURL(url)
  }

  ctx.strokeStyle = LINHA_COR
  ctx.lineWidth = LINHA_MM
  for (const item of pagina.itens.filter((i) => i.linha)) {
    ctx.strokeRect(item.x, item.y, item.w, item.h)
  }

  const blob = await paraBlob(canvas, qualidade)
  canvas.width = 0
  canvas.height = 0
  return blob
}

// o PDF da montagem, uma folha por página, do tamanho do papel. Passou do tamanho máximo,
// desenha de novo mais leve; nem o mais leve coube, recusa
export const gerarPdf = async (paginas, folha, { tamanhoMaximo = null, aoProgredir } = {}) => {
  const polegadas = (folha.largura / 25.4) * (folha.altura / 25.4)
  const dpiMaximo = Math.floor(Math.sqrt(PIXELS_MAXIMO / polegadas))
  for (const q of QUALIDADES) {
    const dpi = Math.min(q.dpi, dpiMaximo)
    const jpegs = []
    let total = 0
    for (const [i, pagina] of paginas.entries()) {
      aoProgredir?.(i + 1, paginas.length)
      const jpeg = await desenharFolha(pagina, folha, dpi, q.jpeg)
      jpegs.push(jpeg)
      total += jpeg.size
    }
    // a casca do PDF é pouca coisa: uns poucos KB por página
    if (tamanhoMaximo && total + 20000 * paginas.length > tamanhoMaximo) continue

    const { jsPDF } = await import('jspdf')
    const pdf = new jsPDF({
      unit: 'mm',
      format: folha.tamanho.toLowerCase(),
      orientation: 'portrait',
      compress: true,
    })
    for (const [i, jpeg] of jpegs.entries()) {
      if (i) pdf.addPage()
      const bytes = new Uint8Array(await jpeg.arrayBuffer())
      pdf.addImage(bytes, 'JPEG', 0, 0, folha.largura, folha.altura, undefined, 'NONE')
    }
    return pdf.output('blob')
  }
  throw aviso('São fotos demais para uma montagem só. Divida em duas montagens.')
}
