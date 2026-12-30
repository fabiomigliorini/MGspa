// O rosto na câmera pela Human (github.com/vladmandic/human, MIT), no navegador: só guia a
// pessoa. Quem reconhece é o servidor (o InsightFace Server, TASK-396), na foto que a tela manda:
// o rosto, a prova de vida e os gestos da selfie são conferidos lá. Aqui a Human acha o rosto,
// diz se ele está no tamanho e no lugar certos e mede a cabeça, para a tela só mandar a foto que
// tem chance de passar.
//
// É o mesmo guia do ponto e do PDV (components/midia/rosto.js), reescrito aqui: as réguas e as
// contas precisam andar juntas com as de lá. A biblioteca é grande e só baixa no primeiro uso;
// os modelos vêm do jsdelivr, na versão fixa abaixo. Só o detector e a malha do rosto.
import type { Config, Human, Input } from '@vladmandic/human'

const VERSAO = '3.3.6'

// a Human aceita configuração parcial em qualquer nível; o tipo dela só é parcial no primeiro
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
    liveness: { enabled: false }
  },
  body: { enabled: false },
  hand: { enabled: false },
  object: { enabled: false },
  gesture: { enabled: false },
  segmentation: { enabled: false }
} as unknown as Partial<Config>

// O enquadramento: a prova de vida do servidor recorta a foto em volta do rosto e recusa quando
// falta imagem em volta (rosto perto demais ou no canto). Medido no Server com as fotos do
// aparelho do ponto: o quadrado de RECORTE vezes o tamanho do rosto pelos 5 pontos (os olhos, o
// nariz e os cantos da boca), centrado neles, tem que ter DENTRO dele dentro da foto. Longe demais
// (os olhos a menos de OLHOS_MIN do lado menor da foto), o rosto fica pequeno para reconhecer.
const RECORTE = 5
const DENTRO = 0.62
const OLHOS_MIN = 0.08

// a foto que vai para o servidor: o lado maior com até 640 pixels, que chega rápido no 4G
const LADO_FOTO = 640
const QUALIDADE_FOTO = 0.85

let carregando: Promise<Human> | null = null

// Carrega uma vez só; quem chamar de novo recebe a mesma. Se falhar (sem rede), a próxima
// chamada tenta de novo.
export function carregarHuman(): Promise<Human> {
  if (!carregando) {
    carregando = (async () => {
      const { Human } = await import('@vladmandic/human')
      const human = new Human(CONFIG)
      await human.load()
      // sem rede para os modelos, o load() não dá erro: só não carrega nenhum
      const { numLoadedModels, numDefinedModels } = human.models.stats()
      if (numLoadedModels < numDefinedModels) {
        throw new Error('Os modelos do reconhecimento do rosto não carregaram.')
      }
      return human
    })().catch((erro) => {
      carregando = null
      throw erro
    })
  }
  return carregando
}

export interface MedidasRosto {
  // o nariz para a direita da imagem é a pessoa virando para a esquerda DELA (positivo)
  virada: number
  // a altura do nariz abaixo da linha dos olhos; levantar a cabeça diminui
  inclinacao: number
}

type Ponto = [number, number, number?]

// As medidas da malha, em pontos da imagem como a câmera manda (sem o espelho da tela),
// divididas pela distância entre os cantos de fora dos olhos (33 e 263), para não depender da
// distância da câmera. O servidor mede igual, pelos 5 pontos do InsightFace.
function medidas(mesh: Ponto[] | undefined): MedidasRosto | null {
  if (!mesh || mesh.length < 468) return null
  const p = (i: number) => mesh[i] as Ponto
  const [ox1, oy1] = p(33)
  const [ox2, oy2] = p(263)
  const distancia = Math.hypot(ox2 - ox1, oy2 - oy1)
  if (!distancia) return null
  const meioX = (ox1 + ox2) / 2
  const meioY = (oy1 + oy2) / 2
  return {
    virada: (p(1)[0] - meioX) / distancia,
    inclinacao: (p(1)[1] - meioY) / distancia
  }
}

// O que falta para o rosto estar bom para a foto: null quando está, ou a dica para a pessoa.
function enquadrar(mesh: Ponto[] | undefined, largura: number, altura: number): string | null {
  if (!mesh || mesh.length < 468) return 'Olhe para a câmera'
  const p = (i: number) => mesh[i] as Ponto
  const meio = (a: number, b: number): [number, number] => [(p(a)[0] + p(b)[0]) / 2, (p(a)[1] + p(b)[1]) / 2]
  // os 5 pontos do InsightFace: o meio de cada olho, a ponta do nariz e os cantos da boca
  const pontos = [meio(33, 133), meio(263, 362), p(1), p(61), p(291)]
  const xs = pontos.map(q => q[0])
  const ys = pontos.map(q => q[1])
  const menor = Math.min(largura, altura)
  const [olhoE, olhoD] = pontos as [Ponto, Ponto]
  if (Math.hypot(olhoD[0] - olhoE[0], olhoD[1] - olhoE[1]) < menor * OLHOS_MIN) {
    return 'Chegue um pouco mais perto da câmera'
  }
  const lado = RECORTE * Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys))
  const dentro = (cx: number, cy: number) => {
    const x = Math.max(0, Math.min(largura, cx + lado / 2) - Math.max(0, cx - lado / 2))
    const y = Math.max(0, Math.min(altura, cy + lado / 2) - Math.max(0, cy - lado / 2))
    return (x * y) / (lado * lado)
  }
  if (dentro((Math.max(...xs) + Math.min(...xs)) / 2, (Math.max(...ys) + Math.min(...ys)) / 2) >= DENTRO) {
    return null
  }
  // nem no meio da foto caberia: está perto demais
  return dentro(largura / 2, altura / 2) < DENTRO
    ? 'Afaste um pouco o rosto da câmera'
    : 'Deixe o rosto no meio da tela'
}

export interface LeituraRosto {
  rostos: number
  // só com um rosto: as medidas da cabeça e o que falta no enquadramento (null: está bom)
  medidas: MedidasRosto | null
  enquadramento: string | null
}

// O rosto perto demais da câmera (ou cortado na borda) a Human não acha: sem rosto no quadro, ela
// procura de novo no quadro reduzido, com BORDA vezes o tamanho dele em cinza em volta. Achou lá,
// a pessoa precisa se afastar ou centralizar o rosto.
const BORDA = 1.8
const LADO_BORDA = 640
let comBorda: HTMLCanvasElement | null = null

async function procurarComBorda(human: Human, entrada: HTMLVideoElement, largura: number, altura: number): Promise<Ponto[] | null> {
  const escala = Math.min(1, LADO_BORDA / (Math.max(largura, altura) * BORDA))
  comBorda ??= document.createElement('canvas')
  comBorda.width = Math.round(largura * BORDA * escala)
  comBorda.height = Math.round(altura * BORDA * escala)
  const x = comBorda.getContext('2d')
  if (!x) return null
  x.fillStyle = '#808080'
  x.fillRect(0, 0, comBorda.width, comBorda.height)
  const dx = (largura * (BORDA - 1) * escala) / 2
  const dy = (altura * (BORDA - 1) * escala) / 2
  x.drawImage(entrada, dx, dy, largura * escala, altura * escala)
  const rostos = (await human.detect(comBorda)).face ?? []
  const rosto = rostos.length === 1 ? rostos[0] : undefined
  if (!rosto) return null
  // a malha de volta para o quadro da câmera
  return (rosto.mesh as Ponto[]).map(([px, py]) => [(px - dx) / escala, (py - dy) / escala] as Ponto)
}

// Um quadro da câmera: quantos rostos, as medidas da cabeça e o enquadramento.
export async function medirRosto(entrada: HTMLVideoElement): Promise<LeituraRosto> {
  const human = await carregarHuman()
  const resultado = await human.detect(entrada as Input)
  const rostos = resultado.face ?? []
  const largura = entrada.videoWidth
  const altura = entrada.videoHeight
  const rosto = rostos.length === 1 ? rostos[0] : undefined
  if (rosto) {
    const mesh = rosto.mesh as Ponto[]
    return { rostos: 1, medidas: medidas(mesh), enquadramento: enquadrar(mesh, largura, altura) }
  }
  const perto = rostos.length ? null : await procurarComBorda(human, entrada, largura, altura)
  if (!perto) return { rostos: rostos.length, medidas: null, enquadramento: null }
  return {
    rostos: 1,
    medidas: medidas(perto),
    enquadramento: enquadrar(perto, largura, altura) || 'Afaste um pouco o rosto da câmera'
  }
}

// A foto do quadro de agora, em JPEG e sem o espelho da tela, reduzida para o lado maior caber
// em LADO_FOTO: é ela que vai para o servidor.
export function fotografar(video: HTMLVideoElement): Promise<Blob | null> {
  const escala = Math.min(1, LADO_FOTO / Math.max(video.videoWidth, video.videoHeight))
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(video.videoWidth * escala)
  canvas.height = Math.round(video.videoHeight * escala)
  canvas.getContext('2d')?.drawImage(video, 0, 0, canvas.width, canvas.height)
  return new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', QUALIDADE_FOTO))
}

// Os gestos, medidos aqui pela malha contra a foto de frente que foi para o servidor. O servidor
// confere de novo, com régua mais folgada: a tela só manda a foto do gesto quando ela mesma viu o
// gesto.
const FRENTE_MAX = 0.12 // de frente: o nariz quase no meio dos olhos
const VIRADA_MIN = 0.15 // virar o rosto: uns 25 graus
const LEVANTAR_MIN = 0.1 // levantar a cabeça: uns 15 graus

export type Gesto = 'esquerda' | 'direita' | 'cima'

export const GESTOS: Record<Gesto, { icone: string, texto: string, curto: string }> = {
  esquerda: { icone: 'i-lucide-arrow-left', texto: 'Vire o rosto para a sua esquerda', curto: 'Esquerda' },
  direita: { icone: 'i-lucide-arrow-right', texto: 'Vire o rosto para a sua direita', curto: 'Direita' },
  cima: { icone: 'i-lucide-arrow-up', texto: 'Levante a cabeça', curto: 'Levantar' }
}

export const deFrente = (m: MedidasRosto | null) => !!m && Math.abs(m.virada) <= FRENTE_MAX

export function cumpriuGesto(gesto: string, frente: MedidasRosto | null, agora: MedidasRosto | null): boolean {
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
