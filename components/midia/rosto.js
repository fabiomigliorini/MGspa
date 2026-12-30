// O rosto na câmera pela Human (TASK-82, TASK-313 e TASK-396): só guia a pessoa. Quem reconhece
// é o servidor (o InsightFace Server, api/app/Mg/Rosto/InsightFaceService.php), na foto que a
// tela manda: a assinatura do rosto, a prova de vida e o gesto do desafio são conferidos lá. Aqui
// a Human acha o rosto, diz se ele está no tamanho e no lugar certos e mede a cabeça, para a tela
// só mandar a foto que tem chance de passar.
//
// A Human (github.com/vladmandic/human, MIT) roda no navegador. A biblioteca é grande e só é
// baixada no primeiro uso; os modelos vêm do jsdelivr, na versão fixa abaixo. Só o detector e a
// malha do rosto: os modelos de assinatura, antispoof e prova de vida não baixam mais.

const VERSAO = '3.3.6'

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
    description: { enabled: false },
    antispoof: { enabled: false },
    liveness: { enabled: false },
  },
  body: { enabled: false },
  hand: { enabled: false },
  object: { enabled: false },
  gesture: { enabled: false },
  segmentation: { enabled: false },
}

// O enquadramento: a prova de vida do servidor recorta a foto em volta do rosto e recusa quando
// falta imagem em volta (rosto perto demais ou no canto: 6 das 11 fotos do aparelho do ponto, na
// TASK-396). Medido no Server com 461 recortes das fotos do aparelho: o quadrado de RECORTE vezes
// o tamanho do rosto pelos 5 pontos (os olhos, o nariz e os cantos da boca), centrado neles, tem
// que ter DENTRO dele dentro da foto. Longe demais (os olhos a menos de OLHOS_MIN do lado menor
// da foto), o rosto fica pequeno para reconhecer.
const RECORTE = 5
const DENTRO = 0.62
const OLHOS_MIN = 0.08

// a foto que vai para o servidor: o lado maior com até 640 pixels, que chega rápido no 4G
const LADO_FOTO = 640
const QUALIDADE_FOTO = 0.85

let carregando = null

// Carrega uma vez só; quem chamar de novo recebe a mesma. Se falhar (sem rede), a próxima
// chamada tenta de novo.
export function carregarHuman() {
  if (!carregando) {
    carregando = (async () => {
      const { Human } = await import('@vladmandic/human')
      const human = new Human(CONFIG)
      await human.load()
      // sem rede para os modelos, o load() não dá erro: só não carrega nenhum (TASK-369)
      const { numLoadedModels, numDefinedModels } = human.models.stats()
      if (numLoadedModels < numDefinedModels) {
        throw new Error('Os modelos do reconhecimento do rosto não carregaram.')
      }
      return human
    })().catch((e) => {
      carregando = null
      throw e
    })
  }
  return carregando
}

// As medidas da malha do rosto que os gestos do desafio usam, em pontos da imagem como a câmera
// manda (sem o espelho da tela), divididas pela distância entre os cantos de fora dos olhos (33 e
// 263), para não depender da distância da câmera:
//  - virada: o nariz (1) para a direita da imagem é a pessoa virando para a esquerda DELA
//    (positivo); para a esquerda da imagem, para a direita dela (negativo);
//  - inclinacao: a altura do nariz abaixo da linha dos olhos; levantar a cabeça diminui.
// O servidor mede igual, pelos 5 pontos do InsightFace (RostoGestoService).
function medidas(mesh) {
  if (!mesh || mesh.length < 468) return null
  const [ox1, oy1] = mesh[33]
  const [ox2, oy2] = mesh[263]
  const distancia = Math.hypot(ox2 - ox1, oy2 - oy1)
  if (!distancia) return null
  const meioX = (ox1 + ox2) / 2
  const meioY = (oy1 + oy2) / 2
  return {
    virada: (mesh[1][0] - meioX) / distancia,
    inclinacao: (mesh[1][1] - meioY) / distancia,
  }
}

// Os 5 pontos do rosto na malha, os mesmos que o InsightFace usa: o meio de cada olho, a ponta
// do nariz e os cantos da boca.
function cincoPontos(mesh) {
  const meio = (a, b) => [(mesh[a][0] + mesh[b][0]) / 2, (mesh[a][1] + mesh[b][1]) / 2]
  return [meio(33, 133), meio(263, 362), mesh[1], mesh[61], mesh[291]]
}

// O que falta para o rosto estar bom para a foto: null quando está, ou a dica para a pessoa.
function enquadrar(mesh, largura, altura) {
  if (!mesh || mesh.length < 468) return 'Olhe para a câmera'
  const pontos = cincoPontos(mesh)
  const xs = pontos.map((p) => p[0])
  const ys = pontos.map((p) => p[1])
  const menor = Math.min(largura, altura)
  const olhos = Math.hypot(pontos[1][0] - pontos[0][0], pontos[1][1] - pontos[0][1])
  if (olhos < menor * OLHOS_MIN) return 'Chegue um pouco mais perto da câmera'
  const lado =
    RECORTE * Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys))
  const dentro = (cx, cy) => {
    const x = Math.max(0, Math.min(largura, cx + lado / 2) - Math.max(0, cx - lado / 2))
    const y = Math.max(0, Math.min(altura, cy + lado / 2) - Math.max(0, cy - lado / 2))
    return (x * y) / (lado * lado)
  }
  const cx = (Math.max(...xs) + Math.min(...xs)) / 2
  const cy = (Math.max(...ys) + Math.min(...ys)) / 2
  if (dentro(cx, cy) >= DENTRO) return null
  // nem no meio da foto caberia: está perto demais
  return dentro(largura / 2, altura / 2) < DENTRO
    ? 'Afaste um pouco o rosto da câmera'
    : 'Deixe o rosto no meio da tela'
}

const dimensoes = (entrada) => [
  entrada.videoWidth || entrada.naturalWidth || entrada.width,
  entrada.videoHeight || entrada.naturalHeight || entrada.height,
]

// O rosto perto demais da câmera (ou cortado na borda) a Human não acha: sem rosto no quadro, ela
// procura de novo no quadro reduzido, com BORDA vezes o tamanho dele em cinza em volta. Achou lá,
// a pessoa precisa se afastar ou centralizar o rosto (TASK-396: as fotos do Igor de perto demais).
const BORDA = 1.8
const LADO_BORDA = 640
let comBorda = null

async function procurarComBorda(human, entrada, largura, altura) {
  const escala = Math.min(1, LADO_BORDA / (Math.max(largura, altura) * BORDA))
  comBorda ||= document.createElement('canvas')
  comBorda.width = Math.round(largura * BORDA * escala)
  comBorda.height = Math.round(altura * BORDA * escala)
  const x = comBorda.getContext('2d')
  x.fillStyle = '#808080'
  x.fillRect(0, 0, comBorda.width, comBorda.height)
  const dx = (largura * (BORDA - 1) * escala) / 2
  const dy = (altura * (BORDA - 1) * escala) / 2
  x.drawImage(entrada, dx, dy, largura * escala, altura * escala)
  const rostos = (await human.detect(comBorda)).face || []
  if (rostos.length !== 1) return null
  // a malha de volta para o quadro da câmera
  return rostos[0].mesh.map(([px, py]) => [(px - dx) / escala, (py - dy) / escala])
}

// Um quadro da câmera: quantos rostos, as medidas da cabeça e o enquadramento (a dica do que
// falta, ou null quando o rosto está bom para a foto). Medidas e enquadramento, só com um rosto.
// entrada: HTMLVideoElement | HTMLImageElement | HTMLCanvasElement | ImageBitmap
export async function medirRosto(entrada) {
  const human = await carregarHuman()
  const resultado = await human.detect(entrada)
  const rostos = resultado.face || []
  const [largura, altura] = dimensoes(entrada)
  if (rostos.length === 1) {
    return {
      rostos: 1,
      medidas: medidas(rostos[0].mesh),
      enquadramento: enquadrar(rostos[0].mesh, largura, altura),
    }
  }
  const perto = rostos.length ? null : await procurarComBorda(human, entrada, largura, altura)
  if (!perto) return { rostos: rostos.length, medidas: null, enquadramento: null }
  return {
    rostos: 1,
    medidas: medidas(perto),
    enquadramento: enquadrar(perto, largura, altura) || 'Afaste um pouco o rosto da câmera',
  }
}

// A foto do quadro de agora, em JPEG e sem o espelho da tela, reduzida para o lado maior caber
// em LADO_FOTO: é ela que vai para o servidor reconhecer.
export function fotografar(video) {
  const [largura, altura] = dimensoes(video)
  const escala = Math.min(1, LADO_FOTO / Math.max(largura, altura))
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(largura * escala)
  canvas.height = Math.round(altura * escala)
  canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height)
  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALIDADE_FOTO))
}

// Os gestos do desafio, medidos aqui pela malha contra a foto de frente que foi para o servidor.
// O servidor confere de novo, com régua mais folgada: a tela só manda a foto do gesto quando ela
// mesma viu o gesto.
const FRENTE_MAX = 0.12 // de frente: o nariz quase no meio dos olhos
const VIRADA_MIN = 0.15 // virar o rosto: uns 25 graus
const LEVANTAR_MIN = 0.1 // levantar a cabeça: uns 15 graus

export const GESTOS = {
  esquerda: { icone: 'arrow_back', texto: 'Vire o rosto para a sua esquerda', curto: 'Esquerda' },
  direita: { icone: 'arrow_forward', texto: 'Vire o rosto para a sua direita', curto: 'Direita' },
  cima: { icone: 'arrow_upward', texto: 'Levante a cabeça', curto: 'Levantar' },
}

export const deFrente = (m) => !!m && Math.abs(m.virada) <= FRENTE_MAX

export function cumpriuGesto(gesto, frente, agora) {
  if (!frente || !agora) return false
  switch (gesto) {
    case 'esquerda':
      return agora.virada - frente.virada >= VIRADA_MIN
    case 'direita':
      return frente.virada - agora.virada >= VIRADA_MIN
    case 'cima':
      return frente.inclinacao - agora.inclinacao >= LEVANTAR_MIN
    default:
      return false
  }
}
