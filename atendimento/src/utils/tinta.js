// O branco de cada página do PDF (TASK-324), para o sulfite não receber página carregada de
// tinta na jato de tinta. A jato de tinta (o A4 colorido e todo A3) encharca o sulfite com tinta
// demais: o papel enruga e enrosca na impressora. O A4 preto e branco sai na laser, que não molha
// o papel, e não tem limite. A regra do Fábio (17/12/2026), para o sulfite que vai para a jato de
// tinta: toda página que vai para o papel precisa ter branco (pixel sem impressão) em pelo menos
// 50% da área no A4 colorido e 80% no A3 (o A3 sulfite é para texto e projeto). Se uma página fica
// abaixo, no A4 o colorido fica desabilitado com o motivo (sobra o preto e branco) e no A3 o
// sulfite; o cartão e o fotográfico aguentam a tinta e não têm limite.
//
// A conta: o celular desenha cada página com o pdf.js e olha todos os pixels. Branco é o pixel em
// que nenhuma tinta passa de 10%: o fundo levemente acinzentado ou amarelado, a sujeira do
// escaneado e a borda borrada das letras quase não levam tinta e contam como branco; o fundo cinza
// de verdade conta como impressão (o cinza #C8C8C8 pede uns 22% de tinta). Cada canal do pixel diz
// o quanto vai de uma tinta (o que falta de vermelho é ciano, de verde é magenta, de azul é
// amarelo), então o pixel é branco quando o canal mais baixo está em pelo menos 90% do máximo: 230
// de 255.
//
// A resolução: 200 dpi no tamanho da página do PDF. A borda de cada letra sai em pixels meio
// cinzas, e quanto menor a resolução, mais deles passam de 10% e a página de texto parece ter mais
// tinta do que tem. Medido em 17/12/2026, a página de texto corrido bem cheia (Helvetica 10,
// margem de 1,4 cm) dá 78% de branco a 120 dpi, 80% a 150, 81 a 83% a 200 e 83 a 84% a 300: abaixo
// de 200 ela cairia nos 80% do A3. Acima, a apostila grande demora demais no celular. A página
// gigante (a planta em A0) desenha com no máximo 8 milhões de pixels (o A3 a 200 dpi tem 7,7). O
// pdf.js só carrega quando chega um PDF.

// o branco mínimo de cada página no sulfite, de 0 a 1, no tamanho e na cor; null quando sai na
// laser e não tem limite
export const brancoMinimo = (tamanho, colorido) => {
  if (tamanho === 'A3') return 0.8
  if (tamanho === 'A4' && colorido) return 0.5
  return null
}

// a tinta que ainda conta como branco, de 0 a 1, e o canal que corresponde a ela (230)
const TINTA_DO_BRANCO = 0.1
const CANAL_BRANCO = Math.ceil(255 * (1 - TINTA_DO_BRANCO))

// o PDF mede 72 pontos por polegada
const DPI = 200
const MAXIMO_PIXELS = 8000000

// mede as páginas uma a uma, na ordem, e avisa a cada uma: aoMedir(pagina, branco, total), com o
// branco de 0 a 1. parou() interrompe no meio. Devolve false quando o PDF não abre aqui
export const medirBranco = async (arquivo, aoMedir, parou) => {
  let tarefa = null
  try {
    const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs')
    const worker = await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default
    tarefa = pdfjs.getDocument({ data: await arquivo.arrayBuffer() })
    const documento = await tarefa.promise
    const canvas = document.createElement('canvas')
    const contexto = canvas.getContext('2d', { willReadFrequently: true })
    for (let n = 1; n <= documento.numPages; n++) {
      if (parou()) return true
      const folha = await documento.getPage(n)
      const base = folha.getViewport({ scale: 1 })
      const escala = Math.min(DPI / 72, Math.sqrt(MAXIMO_PIXELS / (base.width * base.height)))
      const viewport = folha.getViewport({ scale: escala })
      canvas.width = Math.max(1, Math.floor(viewport.width))
      canvas.height = Math.max(1, Math.floor(viewport.height))
      // o fundo do PDF é transparente: sem o branco por baixo, ele viria preto
      contexto.fillStyle = '#fff'
      contexto.fillRect(0, 0, canvas.width, canvas.height)
      await folha.render({ canvas, viewport }).promise
      folha.cleanup()
      const d = contexto.getImageData(0, 0, canvas.width, canvas.height).data
      let brancos = 0
      for (let i = 0; i < d.length; i += 4) {
        if (d[i] >= CANAL_BRANCO && d[i + 1] >= CANAL_BRANCO && d[i + 2] >= CANAL_BRANCO) brancos++
      }
      aoMedir(n, brancos / (d.length / 4), documento.numPages)
      // solta a tela entre uma página e outra: a medição corre enquanto o cliente escolhe
      await new Promise((r) => setTimeout(r, 0))
    }
    return true
  } catch {
    return false
  } finally {
    tarefa?.destroy()
  }
}
