// Rosto pela Human (TASK-82 e TASK-313): acha os rostos de uma imagem e gera a assinatura do
// rosto (o embedding do modelo faceres: 1024 números, normalizados para norma 1). A foto marcada
// como rosto na galeria da pessoa guarda essa assinatura (tblpessoamidia.assinaturarosto), e o
// aparelho do ponto compara a do rosto na câmera com ela, no servidor: soma(a * b) = cosseno.
//
// A Human (github.com/vladmandic/human, MIT) roda no navegador. A biblioteca é grande e só é
// baixada no primeiro uso; os modelos vêm do jsdelivr, na versão fixa abaixo. Trocar a VERSAO
// muda o MODELO: assinaturas de modelos diferentes não se comparam, e as fotos de rosto
// precisam ser marcadas de novo.

const VERSAO = '3.3.6'

// gravado em tblpessoamidia.modelorosto, junto da assinatura
export const MODELO = `human-faceres-${VERSAO}`

const CONFIG = {
  modelBasePath: `https://cdn.jsdelivr.net/npm/@vladmandic/human@${VERSAO}/models/`,
  // sem cache de quadro: cada chamada olha a imagem de agora
  cacheSensitivity: 0,
  face: {
    enabled: true,
    // mais de um, para saber quantos rostos a imagem tem
    detector: { maxDetected: 5, minConfidence: 0.5 },
    mesh: { enabled: true },
    iris: { enabled: false },
    emotion: { enabled: false },
    description: { enabled: true },
    antispoof: { enabled: true },
    liveness: { enabled: true },
  },
  body: { enabled: false },
  hand: { enabled: false },
  object: { enabled: false },
  gesture: { enabled: false },
  segmentation: { enabled: false },
}

let carregando = null

// Carrega uma vez só; quem chamar de novo recebe a mesma. Se falhar (sem rede), a próxima
// chamada tenta de novo.
export function carregarHuman() {
  if (!carregando) {
    carregando = (async () => {
      const { Human } = await import('@vladmandic/human')
      const human = new Human(CONFIG)
      await human.load()
      return human
    })().catch((e) => {
      carregando = null
      throw e
    })
  }
  return carregando
}

function normalizar(vetor) {
  const norma = Math.sqrt(vetor.reduce((soma, v) => soma + v * v, 0))
  if (!norma) return null
  return vetor.map((v) => v / norma)
}

// entrada: HTMLVideoElement | HTMLImageElement | HTMLCanvasElement | ImageBitmap
// devolve { rostos, assinatura, real, vivo, caixa }: assinatura, real (antispoof, 0..1), vivo
// (prova de vida, 0..1) e caixa só quando há exatamente um rosto.
export async function assinaturaDoRosto(entrada) {
  const human = await carregarHuman()
  const resultado = await human.detect(entrada)
  const rostos = resultado.face || []
  if (rostos.length !== 1) {
    return { rostos: rostos.length, assinatura: null, real: 0, vivo: 0, caixa: null }
  }
  const rosto = rostos[0]
  const [x, y, largura, altura] = rosto.box
  return {
    rostos: 1,
    assinatura: rosto.embedding?.length ? normalizar(Array.from(rosto.embedding)) : null,
    real: rosto.real ?? 0,
    vivo: rosto.live ?? 0,
    caixa: { x, y, largura, altura },
  }
}
