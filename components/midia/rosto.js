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

// A Human guarda na instância a configuração de cada detect(): quem chama diz sempre quais
// partes quer ligadas, senão o detect leve do desafio desligaria a assinatura do próximo.
const COMPLETO = {
  face: {
    iris: { enabled: false },
    description: { enabled: true },
    antispoof: { enabled: true },
    liveness: { enabled: true },
  },
}
// só a malha do rosto: para os gestos do desafio (TASK-320), lê mais quadros por segundo
const LEVE = {
  face: {
    iris: { enabled: false },
    description: { enabled: false },
    antispoof: { enabled: false },
    liveness: { enabled: false },
  },
}
// a malha e o modelo dos olhos (iris), só no piscar: a malha sozinha mal mexe a pálpebra quando
// o olho fecha, e o modelo dos olhos redesenha o contorno dela
const OLHOS = { face: { ...LEVE.face, iris: { enabled: true } } }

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

function normalizar(vetor) {
  const norma = Math.sqrt(vetor.reduce((soma, v) => soma + v * v, 0))
  if (!norma) return null
  return vetor.map((v) => v / norma)
}

// As medidas da malha do rosto que os gestos do desafio usam (TASK-320), em pontos da imagem
// como a câmera manda (sem o espelho da tela), divididas pela distância entre os cantos de
// fora dos olhos (33 e 263), para não depender da distância da câmera:
//  - virada: o nariz (1) para a direita da imagem é a pessoa virando para a esquerda DELA
//    (positivo); para a esquerda da imagem, para a direita dela (negativo);
//  - inclinacao: a altura do nariz abaixo da linha dos olhos; levantar a cabeça diminui;
//  - olhos: a abertura dos dois olhos, pela mesma conta do gesto "blink" da Human; fechar
//    diminui.
function medidas(mesh) {
  if (!mesh || mesh.length < 468) return null
  const [ox1, oy1] = mesh[33]
  const [ox2, oy2] = mesh[263]
  const distancia = Math.hypot(ox2 - ox1, oy2 - oy1)
  if (!distancia) return null
  const meioX = (ox1 + ox2) / 2
  const meioY = (oy1 + oy2) / 2
  const abertura = (a, b, c, d) => {
    const base = Math.abs(mesh[c][1] - mesh[d][1])
    return base ? Math.abs(mesh[a][1] - mesh[b][1]) / base : 0
  }
  return {
    virada: (mesh[1][0] - meioX) / distancia,
    inclinacao: (mesh[1][1] - meioY) / distancia,
    olhos: (abertura(374, 386, 443, 450) + abertura(145, 159, 223, 230)) / 2,
  }
}

// entrada: HTMLVideoElement | HTMLImageElement | HTMLCanvasElement | ImageBitmap
// devolve { rostos, assinatura, real, vivo, caixa, medidas }: assinatura, real (antispoof,
// 0..1), vivo (prova de vida, 0..1), caixa e medidas só quando há exatamente um rosto.
export async function assinaturaDoRosto(entrada) {
  const human = await carregarHuman()
  const resultado = await human.detect(entrada, COMPLETO)
  const rostos = resultado.face || []
  if (rostos.length !== 1) {
    return { rostos: rostos.length, assinatura: null, real: 0, vivo: 0, caixa: null, medidas: null }
  }
  const rosto = rostos[0]
  const [x, y, largura, altura] = rosto.box
  return {
    rostos: 1,
    assinatura: rosto.embedding?.length ? normalizar(Array.from(rosto.embedding)) : null,
    real: rosto.real ?? 0,
    vivo: rosto.live ?? 0,
    caixa: { x, y, largura, altura },
    medidas: medidas(rosto.mesh),
  }
}

// A assinatura do rosto de uma foto (arquivo ou o endereço dela), ou o motivo de não ser rosto:
// devolve { assinatura } ou { motivo }. A galeria, ao marcar o rosto, e o termo de adesão, ao
// emitir e ao anexar o papel (TASK-337), leem a foto por aqui.
export async function lerRosto(foto) {
  let blob = foto
  if (typeof foto === 'string') {
    try {
      const ret = await fetch(foto)
      blob = ret.ok ? await ret.blob() : null
    } catch {
      blob = null
    }
    if (!blob) return { motivo: 'Não consegui abrir a foto para conferir o rosto.' }
  }
  let r
  try {
    const bitmap = await createImageBitmap(blob)
    try {
      r = await assinaturaDoRosto(bitmap)
    } finally {
      bitmap.close()
    }
  } catch {
    return { motivo: 'Não consegui carregar o reconhecimento de rosto.' }
  }
  if (r.rostos === 0) return { motivo: 'Não achei rosto nesta foto.' }
  if (r.rostos > 1)
    return { motivo: `A foto tem ${r.rostos} rostos: o rosto precisa estar sozinho.` }
  if (!r.assinatura) return { motivo: 'Não consegui ler o rosto desta foto.' }
  return { assinatura: r.assinatura }
}

// O modelo dos olhos, que só o piscar do desafio usa: baixa uma vez, à parte da Human, para não
// pesar em quem só lê a assinatura (galeria, ponto). Sem rede, o piscar mede pela malha sozinha.
export async function carregarOlhos() {
  const human = await carregarHuman()
  await human.load(OLHOS)
}

// Só as medidas, sem a assinatura: o detect leve dos gestos do desafio (TASK-320). Com olhos,
// passa também pelo modelo dos olhos (o piscar).
// devolve { rostos, medidas }: medidas só quando há exatamente um rosto.
export async function medirRosto(entrada, { olhos = false } = {}) {
  const human = await carregarHuman()
  const resultado = await human.detect(entrada, olhos ? OLHOS : LEVE)
  const rostos = resultado.face || []
  return { rostos: rostos.length, medidas: rostos.length === 1 ? medidas(rostos[0].mesh) : null }
}

// O quanto duas assinaturas de norma 1 se parecem (cosseno), a mesma conta do servidor.
export function semelhanca(a, b) {
  if (!a || !b || a.length !== b.length) return 0
  let soma = 0
  for (let i = 0; i < a.length; i++) soma += a[i] * b[i]
  return soma
}
