// A foto que sobe ao servidor para o balcão reabrir a montagem: o necessário para encher um A3 a
// 300 dpi (4961 px no lado maior) e abaixo do limite de canvas do Safari do iPhone (16,7 milhões
// de pixels). A que já cabe sobe como veio; a outra vira JPEG, da melhor qualidade que cabe no
// limite de tamanho.
const LADO_A3 = 4961
const PIXELS_MAXIMO = 16_000_000

function canvasParaBlob(canvas: HTMLCanvasElement, qualidade: number): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob(b => (b ? resolve(b) : reject(new Error('canvas vazio'))), 'image/jpeg', qualidade)
  })
}

export async function reduzirFoto(arquivo: File, tamanhoMaximo: number | null): Promise<File> {
  // a foto do celular de pé vem deitada, com a rotação no EXIF: a reduzida já sai virada
  const imagem = await createImageBitmap(arquivo, { imageOrientation: 'from-image' })
  try {
    const { width, height } = imagem
    const escala = Math.min(1, LADO_A3 / Math.max(width, height), Math.sqrt(PIXELS_MAXIMO / (width * height)))
    const tipoAceito = ['image/jpeg', 'image/png', 'image/webp'].includes(arquivo.type)
    if (escala >= 1 && tipoAceito && (!tamanhoMaximo || arquivo.size <= tamanhoMaximo)) return arquivo

    const canvas = document.createElement('canvas')
    canvas.width = Math.round(width * escala)
    canvas.height = Math.round(height * escala)
    canvas.getContext('2d')!.drawImage(imagem, 0, 0, canvas.width, canvas.height)
    let blob: Blob | null = null
    for (const qualidade of [0.92, 0.85, 0.75]) {
      blob = await canvasParaBlob(canvas, qualidade)
      if (!tamanhoMaximo || blob.size <= tamanhoMaximo) break
    }
    canvas.width = 0
    canvas.height = 0
    return new File([blob!], arquivo.name.replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' })
  } finally {
    imagem.close()
  }
}
