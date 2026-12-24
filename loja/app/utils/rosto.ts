// O rosto pela Human (github.com/vladmandic/human, MIT), no navegador: a assinatura do rosto (o
// embedding do modelo faceres, 1024 números de norma 1) e as medidas da malha que os gestos da
// selfie conferem. O servidor compara a assinatura com a da foto marcada como rosto na galeria
// da pessoa (tblpessoamidia.assinaturarosto): soma(a * b) = cosseno.
//
// É o mesmo motor do ponto e do PDV (components/midia/rosto.js), reescrito aqui: a versão, os
// limites e as contas precisam andar juntos com o de lá. Trocar a VERSAO muda o MODELO_ROSTO, e
// assinaturas de modelos diferentes não se comparam: as fotos de rosto precisam ser marcadas de
// novo. A biblioteca é grande e só baixa no primeiro uso; os modelos vêm do jsdelivr.
import type { Config, Human, Input } from '@vladmandic/human'

const VERSAO = '3.3.6'

// gravado em tblpessoamidia.modelorosto, junto da assinatura
export const MODELO_ROSTO = `human-faceres-${VERSAO}`

// a Human aceita configuração parcial em qualquer nível; o tipo dela só é parcial no primeiro
type ConfigParcial = Partial<Config>
const parcial = (c: unknown) => c as ConfigParcial

const CONFIG = parcial({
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
    liveness: { enabled: true }
  },
  body: { enabled: false },
  hand: { enabled: false },
  object: { enabled: false },
  gesture: { enabled: false },
  segmentation: { enabled: false }
})

// A Human guarda na instância a configuração de cada detect(): quem chama diz sempre quais
// partes quer ligadas, senão o detect leve dos gestos desligaria a assinatura do próximo.
const COMPLETO = parcial({
  face: {
    iris: { enabled: false },
    description: { enabled: true },
    antispoof: { enabled: true },
    liveness: { enabled: true }
  }
})
// só a malha do rosto: para os gestos, lê mais quadros por segundo
const LEVE_FACE = {
  iris: { enabled: false },
  description: { enabled: false },
  antispoof: { enabled: false },
  liveness: { enabled: false }
}
const LEVE = parcial({ face: LEVE_FACE })
// a malha e o modelo dos olhos (iris), só no piscar: a malha sozinha mal mexe a pálpebra quando
// o olho fecha, e o modelo dos olhos redesenha o contorno dela
const OLHOS = parcial({ face: { ...LEVE_FACE, iris: { enabled: true } } })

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

// O modelo dos olhos, que só o piscar usa: baixa uma vez, à parte, depois da Human.
export async function carregarOlhos(): Promise<void> {
  const human = await carregarHuman()
  await human.load(OLHOS)
}

export interface MedidasRosto {
  // o nariz para a direita da imagem é a pessoa virando para a esquerda DELA (positivo)
  virada: number
  // a altura do nariz abaixo da linha dos olhos; levantar a cabeça diminui
  inclinacao: number
  // a abertura dos dois olhos, pela conta do gesto "blink" da Human; fechar diminui
  olhos: number
}

type Ponto = [number, number, number?]

// As medidas da malha, em pontos da imagem como a câmera manda (sem o espelho da tela),
// divididas pela distância entre os cantos de fora dos olhos (33 e 263), para não depender da
// distância da câmera.
function medidas(mesh: Ponto[] | undefined): MedidasRosto | null {
  if (!mesh || mesh.length < 468) return null
  const p = (i: number) => mesh[i] as Ponto
  const [ox1, oy1] = p(33)
  const [ox2, oy2] = p(263)
  const distancia = Math.hypot(ox2 - ox1, oy2 - oy1)
  if (!distancia) return null
  const meioX = (ox1 + ox2) / 2
  const meioY = (oy1 + oy2) / 2
  const abertura = (a: number, b: number, c: number, d: number) => {
    const base = Math.abs(p(c)[1] - p(d)[1])
    return base ? Math.abs(p(a)[1] - p(b)[1]) / base : 0
  }
  return {
    virada: (p(1)[0] - meioX) / distancia,
    inclinacao: (p(1)[1] - meioY) / distancia,
    olhos: (abertura(374, 386, 443, 450) + abertura(145, 159, 223, 230)) / 2
  }
}

function normalizar(vetor: number[]): number[] | null {
  const norma = Math.sqrt(vetor.reduce((soma, v) => soma + v * v, 0))
  if (!norma) return null
  return vetor.map(v => v / norma)
}

export interface LeituraRosto {
  rostos: number
  // assinatura, real (antispoof, 0 a 1), vivo (prova de vida, 0 a 1) e medidas só com um rosto
  assinatura: number[] | null
  real: number
  vivo: number
  medidas: MedidasRosto | null
}

// A leitura completa de um quadro: quantos rostos, a assinatura, o antispoof e a prova de vida.
export async function assinaturaDoRosto(entrada: Input): Promise<LeituraRosto> {
  const human = await carregarHuman()
  const resultado = await human.detect(entrada, COMPLETO)
  const rostos = resultado.face ?? []
  const rosto = rostos.length === 1 ? rostos[0] : undefined
  if (!rosto) return { rostos: rostos.length, assinatura: null, real: 0, vivo: 0, medidas: null }
  return {
    rostos: 1,
    assinatura: rosto.embedding?.length ? normalizar(Array.from(rosto.embedding)) : null,
    real: rosto.real ?? 0,
    vivo: rosto.live ?? 0,
    medidas: medidas(rosto.mesh as Ponto[])
  }
}

// Só as medidas, sem a assinatura: a leitura leve dos gestos. Com olhos, passa também pelo
// modelo dos olhos (o piscar).
export async function medirRosto(entrada: Input, { olhos = false } = {}): Promise<{ rostos: number, medidas: MedidasRosto | null }> {
  const human = await carregarHuman()
  const resultado = await human.detect(entrada, olhos ? OLHOS : LEVE)
  const rostos = resultado.face ?? []
  return { rostos: rostos.length, medidas: rostos.length === 1 ? medidas(rostos[0]?.mesh as Ponto[]) : null }
}

// O quanto duas assinaturas de norma 1 se parecem (cosseno), a mesma conta do servidor.
export function semelhancaRosto(a: number[] | null, b: number[] | null): number {
  if (!a || !b || a.length !== b.length) return 0
  let soma = 0
  for (let i = 0; i < a.length; i++) soma += (a[i] ?? 0) * (b[i] ?? 0)
  return soma
}
