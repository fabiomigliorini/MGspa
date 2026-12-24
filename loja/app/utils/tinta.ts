// O branco de cada página (0 a 1): a jato de tinta encharca o sulfite quando a página é muito
// impressa (regra de 17/12/2026). Mede o PDF inteiro como veio, página a página, e avisa cada
// uma assim que mede: a tela vai liberando ou recusando enquanto o cliente escolhe.
//
// A 200 dpi a página de texto bem cheia dá 81 a 83% de branco; abaixo disso ela cairia nos 80%
// do A3. A página gigante (a planta em A0) desenha com no máximo 8 milhões de pixels.
// Branco = os três canais a partir de 230 (nenhuma tinta passa de 10%): o fundo amarelado e a
// sujeira do escaneado contam como branco, o fundo cinza de verdade conta como impressão.
const DPI = 200
const PIXELS = 8_000_000
const BRANCO = 230

export async function medirTinta(
  arquivo: Blob,
  aoMedir: (pagina: number, branco: number) => void,
  sinal: AbortSignal
): Promise<boolean> {
  let aberto: PdfAberto
  try {
    aberto = await abrirPdf(arquivo)
  } catch {
    return false
  }
  try {
    for (let n = 1; n <= aberto.doc.numPages; n++) {
      if (sinal.aborted) return true
      const canvas = await desenharPagina(aberto.doc, n, (l, a) => Math.min(DPI / 72, Math.sqrt(PIXELS / (l * a))), true)
      const { data } = canvas.getContext('2d')!.getImageData(0, 0, canvas.width, canvas.height)
      let brancos = 0
      for (let i = 0; i < data.length; i += 4) {
        if (data[i]! >= BRANCO && data[i + 1]! >= BRANCO && data[i + 2]! >= BRANCO) brancos++
      }
      if (sinal.aborted) return true
      aoMedir(n, brancos / (data.length / 4))
      // cede a vez à tela entre uma página e outra
      await new Promise(resolve => setTimeout(resolve))
    }
    return true
  } catch {
    return false
  } finally {
    aberto.fechar()
  }
}
