// A montagem das fotos nas folhas, só a conta: as medidas, as vagas de cada layout, o encaixe de
// tamanhos variados e o que cada ação faz nas folhas. Tudo em milímetros, folha sempre em pé,
// origem no canto de cima à esquerda. Nada de tela: quem desenha é a montagem
// (components/montagem). As ações não mexem nas folhas que recebem: devolvem folhas novas, e a
// lista antiga continua valendo (é o que o Cancelar do editor devolve).
import { MaxRectsPacker, PACKING_LOGIC } from 'maxrects-packer'

// mudou o formato do estado ou das folhas guardadas, aumente
export const VERSAO_ESTADO = 1

// a borda que a copiadora não imprime
export const MARGEM = 5
// o branco entre as fotos, para a guilhotina refilar entre uma e outra
export const ESPACO = 3
// abaixo disso a foto sai borrada no papel
export const DPI_MINIMO = 150
// o menor lado do personalizado, em cm: menor que isso não se corta direito
export const MEDIDA_MINIMA = 2
// as vagas do mosaico têm o formato da 10x15 (2:3)
const FORMATO_MOSAICO = 1.5
// comparação de proporções e de medidas
const TOLERANCIA = 0.01
// a conta em ponto flutuante não pode recusar a peça que cabe certinho (3 × 93,667 mm + espaços)
const FOLGA = 1e-6

export interface Medida {
  // largura × altura, em mm
  l: number
  a: number
}

export const FOLHA_MM: Record<Tamanho, Medida> = {
  A4: { l: 210, a: 297 },
  A3: { l: 297, a: 420 }
}

export type Grade = '1' | '2' | '3' | 'mosaico' | '4' | '6' | '9'

// N por folha (grade), um tamanho padrão ('10x15') ou o personalizado ('9.5x12', em cm, ponto
// decimal, lado menor primeiro)
export type LayoutMontagem = Grade | `${number}x${number}`
// a misturada é a folha em que o cliente trocou o tamanho de uma foto
export type LayoutPagina = LayoutMontagem | 'misturada'

export interface OpcaoGrade {
  chave: Grade
  n: number
  colunas: number
  linhas: number
  nome?: string
}

// na ordem da tela
export const GRADES: OpcaoGrade[] = [
  { chave: '1', n: 1, colunas: 1, linhas: 1 },
  { chave: '2', n: 2, colunas: 1, linhas: 2 },
  { chave: '3', n: 3, colunas: 1, linhas: 3, nome: 'em faixa' },
  { chave: 'mosaico', n: 3, colunas: 0, linhas: 0, nome: '1 deitada e 2 de pé' },
  { chave: '4', n: 4, colunas: 2, linhas: 2 },
  { chave: '6', n: 6, colunas: 2, linhas: 3 },
  { chave: '9', n: 9, colunas: 3, linhas: 3 }
]

export const TAMANHOS_FOTO: LayoutMontagem[] = ['10x15', '13x18', '15x21', '20x25', '20x30']

// ---------------------------------------------------------------- tipos

export interface Vaga {
  x: number
  y: number
  w: number
  h: number
}

// recorte normalizado, 0 a 1, sobre a foto inteira (na orientação em que o navegador mostra)
export interface CorteFoto {
  x: number
  y: number
  w: number
  h: number
}

// o que o encaixe precisa saber da foto: a chave e o tamanho da original, em pixels
export interface FotoMedida {
  chave: string
  largura: number
  altura: number
}

// a foto que a página entrega à montagem
export interface FotoEntrada {
  chave: string
  arquivo: File
}

// uma foto numa vaga. O id é só da tela (não vai para o estado). rot 90 = girada no sentido
// horário; conter = inteira (sobra branco), senão preenchendo (recortada na proporção da vaga)
export interface ItemFoto extends Vaga {
  id: number
  foto: FotoMedida
  rot: 0 | 90
  corte: CorteFoto
  conter: boolean
  linha: boolean
}

export interface PaginaFotos {
  layout: LayoutPagina
  // na ordem de criação; no PDF, o último fica por cima
  itens: ItemFoto[]
  vazias: Vaga[]
  livre: boolean
  // como a folha estava ao entrar no modo livre
  antes: PaginaFotos | null
}

// uma foto a pôr numa vaga: com o recorte e o modo que ela já tinha, quando vem de outra vaga
export interface EntradaFoto {
  foto: FotoMedida
  corte?: CorteFoto | null
  conter?: boolean
}

// o estado (versão 1): a montagem em dados simples, que a página guarda e manda ao servidor
export type ItemEstado = {
  foto: string
  x: number
  y: number
  w: number
  h: number
  rot: 0 | 90
  corte: CorteFoto
  conter: boolean
  linha: boolean
}

export type PaginaEstado = {
  layout: LayoutPagina
  itens: ItemEstado[]
  vazias: Vaga[]
  livre: boolean
  antes: PaginaEstado | null
}

export type EstadoMontagem = {
  folha: Tamanho
  // o layout de quem começou (de todas)
  layout: LayoutMontagem | null
  // as chaves das fotos lidas, na ordem da entrada
  fotos: string[]
  paginas: PaginaEstado[]
}

// ---------------------------------------------------------------- geometria

export function areaUtil(folha: Tamanho): Medida {
  const f = FOLHA_MM[folha]
  return { l: f.l - 2 * MARGEM, a: f.a - 2 * MARGEM }
}

export function ehGrade(layout: string): layout is Grade {
  return GRADES.some(g => g.chave === layout)
}

// o tamanho em mm, em pé, do layout de tamanho ('10x15', '9.5x12'); grade e misturada: nulo
export function medidaDoLayout(layout: string): Medida | null {
  const partes = layout.match(/^(\d+(?:\.\d+)?)x(\d+(?:\.\d+)?)$/)
  return partes ? { l: Number(partes[1]) * 10, a: Number(partes[2]) * 10 } : null
}

// a chave do tamanho em cm, lado menor primeiro: chaveDoTamanho(12, 9.5) = '9.5x12'
export function chaveDoTamanho(largura: number, altura: number): LayoutMontagem {
  return `${Math.min(largura, altura)}x${Math.max(largura, altura)}`
}

// em pé ou deitado, dentro da área útil
export function cabeNaFolha(t: Medida, folha: Tamanho): boolean {
  const area = areaUtil(folha)
  return (t.l <= area.l + FOLGA && t.a <= area.a + FOLGA) || (t.a <= area.l + FOLGA && t.l <= area.a + FOLGA)
}

// o N por folha sempre cabe; a misturada não é escolha
export function layoutCabe(layout: LayoutPagina, folha: Tamanho): boolean {
  if (ehGrade(layout)) return true
  const t = medidaDoLayout(layout)
  return !!t && cabeNaFolha(t, folha)
}

// a grade ocupa a área útil inteira: da esquerda para a direita, de cima para baixo
function vagasDaGrade(colunas: number, linhas: number, folha: Tamanho): Vaga[] {
  const area = areaUtil(folha)
  const w = (area.l - (colunas - 1) * ESPACO) / colunas
  const h = (area.a - (linhas - 1) * ESPACO) / linhas
  const vagas: Vaga[] = []
  for (let l = 0; l < linhas; l++) {
    for (let c = 0; c < colunas; c++) {
      vagas.push({ x: MARGEM + c * (w + ESPACO), y: MARGEM + l * (h + ESPACO), w, h })
    }
  }
  return vagas
}

// a grande deitada em cima e as duas pequenas de pé embaixo, o bloco no meio da folha
function vagasDoMosaico(folha: Tamanho): Vaga[] {
  const area = areaUtil(folha)
  let grande = { w: area.l, h: area.l / FORMATO_MOSAICO }
  let pequena = { w: (area.l - ESPACO) / 2, h: ((area.l - ESPACO) / 2) * FORMATO_MOSAICO }
  // a folha larga demais: as três diminuem para caber na altura
  const k = Math.min(1, (area.a - ESPACO) / (grande.h + pequena.h))
  grande = { w: grande.w * k, h: grande.h * k }
  pequena = { w: pequena.w * k, h: pequena.h * k }
  const x = MARGEM + (area.l - grande.w) / 2
  const y = MARGEM + (area.a - grande.h - ESPACO - pequena.h) / 2
  const yPequenas = y + grande.h + ESPACO
  return [
    { x, y, w: grande.w, h: grande.h },
    { x, y: yPequenas, w: pequena.w, h: pequena.h },
    { x: x + pequena.w + ESPACO, y: yPequenas, w: pequena.w, h: pequena.h }
  ]
}

// ---------------------------------------------------------------- empacotar peças

interface Peca {
  w: number
  h: number
}

// a peça posta numa folha: a vaga e o índice da peça na entrada
interface Posta extends Vaga {
  peca: number
}

interface Empacotado {
  folhas: Posta[][]
  giradas: number
}

// Truque do espaço: cada peça entra com o espaço somado numa folha também com o espaço a mais;
// assim a última de cada fileira não paga o espaço depois dela. A vaga volta sem o espaço. O
// empacotador ordena as peças por conta própria e pode girar alguma (vem com as medidas trocadas).
function porMaxRects(pecas: Peca[], area: Medida, espaco: number, logic: PACKING_LOGIC): Empacotado {
  const packer = new MaxRectsPacker(area.l + espaco + FOLGA, area.a + espaco + FOLGA, 0, {
    smart: false,
    pot: false,
    square: false,
    allowRotation: true,
    border: 0,
    logic
  })
  packer.addArray(pecas.map((p, i) => ({ width: p.w + espaco, height: p.h + espaco, data: i })))
  let giradas = 0
  const folhas = packer.bins.map(bin => bin.rects.map((r) => {
    const p = pecas[r.data as number]!
    if (r.rot) giradas++
    // a medida vem da peça, não da conta com o espaço: não acumula erro de ponto flutuante
    return { x: r.x as number, y: r.y as number, w: r.rot ? p.h : p.w, h: r.rot ? p.w : p.h, peca: r.data as number }
  }))
  return { folhas, giradas }
}

// Todas iguais: todas como vieram ou todas giradas, linha a linha. Existe porque o empacotador
// às vezes gira algumas à toa (4 de 10x15 deitadas no A3 cabem numa coluna, sem girar nenhuma).
function porGradeUniforme(pecas: Peca[], area: Medida, espaco: number): Empacotado | null {
  const { w, h } = pecas[0]!
  if (!pecas.every(p => p.w === w && p.h === h)) return null
  const jeitos = [{ pw: w, ph: h, girada: false }, { pw: h, ph: w, girada: true }].map((j) => {
    const colunas = Math.floor((area.l + espaco + FOLGA) / (j.pw + espaco))
    return { ...j, colunas, cabem: colunas * Math.floor((area.a + espaco + FOLGA) / (j.ph + espaco)) }
  })
  // empate: como vieram
  const jeito = jeitos[1]!.cabem > jeitos[0]!.cabem ? jeitos[1]! : jeitos[0]!
  if (!jeito.cabem) return null
  const folhas: Posta[][] = []
  pecas.forEach((_, i) => {
    const k = i % jeito.cabem
    if (!k) folhas.push([])
    folhas.at(-1)!.push({
      x: (k % jeito.colunas) * (jeito.pw + espaco),
      y: Math.floor(k / jeito.colunas) * (jeito.ph + espaco),
      w: jeito.pw,
      h: jeito.ph,
      peca: i
    })
  })
  return { folhas, giradas: jeito.girada ? pecas.length : 0 }
}

// menos folhas; empate, menos peças giradas (a folha fica mais arrumada); empate, o primeiro
function melhor(candidatos: Empacotado[]): Empacotado {
  return candidatos.reduce((a, b) =>
    b.folhas.length < a.folhas.length || (b.folhas.length === a.folhas.length && b.giradas < a.giradas) ? b : a
  )
}

// nenhum acerta sempre (no A3, as 6 de 10x15 cabem numa folha só num deles): tenta todos
function candidatos(pecas: Peca[], area: Medida, espaco: number): Empacotado[] {
  const lista = [PACKING_LOGIC.MAX_AREA, PACKING_LOGIC.MAX_EDGE, PACKING_LOGIC.FILL_WIDTH]
    .map(logic => porMaxRects(pecas, area, espaco, logic))
  const grade = porGradeUniforme(pecas, area, espaco)
  return grade ? [...lista, grade] : lista
}

function empacotar(pecas: Peca[], area: Medida, espaco: number): Empacotado {
  return melhor(candidatos(pecas, area, espaco))
}

const capacidades = new Map<string, number>()

// quantas peças iguais cabem numa folha: empacota mais do que cabe e fica com a folha mais cheia
function capacidade(peca: Peca, area: Medida, espaco: number): number {
  const chave = `${peca.w}x${peca.h}|${area.l}x${area.a}|${espaco}`
  let c = capacidades.get(chave)
  if (c === undefined) {
    const n = Math.min(200, 2 * Math.floor((area.l * area.a) / (peca.w * peca.h)) + 1)
    const pecas = Array.from({ length: n }, () => peca)
    c = Math.max(...candidatos(pecas, area, espaco).flatMap(r => r.folhas.map(f => f.length)))
    capacidades.set(chave, c)
  }
  return c
}

// Cada medida enche folhas só dela; as sobras de todas se misturam no fim. Misturando tudo de
// uma vez, o empacotador espalha e gasta folha a mais (5 de 9,5x12 e 2 de 10x15 cabem em duas).
function porGrupos(pecas: Peca[], area: Medida, espaco: number): Empacotado | null {
  const grupos = new Map<string, number[]>()
  pecas.forEach((p, i) => {
    const chave = `${Math.min(p.w, p.h)}x${Math.max(p.w, p.h)}`
    grupos.set(chave, [...(grupos.get(chave) ?? []), i])
  })
  if (grupos.size < 2) return null

  const folhas: Posta[][] = []
  let giradas = 0
  const juntar = (indices: number[]) => {
    const r = empacotar(indices.map(i => pecas[i]!), area, espaco)
    folhas.push(...r.folhas.map(f => f.map(p => ({ ...p, peca: indices[p.peca]! }))))
    giradas += r.giradas
  }
  const sobras: number[] = []
  for (const indices of grupos.values()) {
    const c = capacidade(pecas[indices[0]!]!, area, espaco)
    const cheias = c ? Math.floor(indices.length / c) : 0
    for (let f = 0; f < cheias; f++) juntar(indices.slice(f * c, (f + 1) * c))
    sobras.push(...indices.slice(cheias * c))
  }
  if (sobras.length) juntar(sobras)
  return { folhas, giradas }
}

// entre tudo junto e por grupos: menos folhas; empate, menos giradas; empate, junto
function melhorComEspaco(pecas: Peca[], area: Medida, espaco: number): Empacotado {
  const grupos = porGrupos(pecas, area, espaco)
  const junto = empacotar(pecas, area, espaco)
  return grupos ? melhor([junto, grupos]) : junto
}

// O bloco ocupado fica no meio da área útil: a margem igual dos dois lados.
function centralizar(postas: Posta[], area: Medida): Posta[] {
  const largura = Math.max(...postas.map(p => p.x + p.w))
  const altura = Math.max(...postas.map(p => p.y + p.h))
  const dx = MARGEM + (area.l - largura) / 2
  const dy = MARGEM + (area.a - altura) / 2
  return postas.map(p => ({ ...p, x: p.x + dx, y: p.y + dy }))
}

// As peças nas folhas, com 3 mm entre elas; encostadas só se assim gastar menos folhas.
function encaixarPecas(pecas: Peca[], folha: Tamanho): Posta[][] {
  if (!pecas.length) return []
  const area = areaUtil(folha)
  let r = melhorComEspaco(pecas, area, ESPACO)
  if (r.folhas.length > 1) {
    const encostadas = melhorComEspaco(pecas, area, 0)
    if (encostadas.folhas.length < r.folhas.length) r = encostadas
  }
  return r.folhas.map(f => centralizar(f, area))
}

// ---------------------------------------------------------------- tamanhos

const vagasDeTamanho = new Map<string, Vaga[]>()

// quantas cabem encostadas: o número do "Cabem N por folha"
export function quantasCabem(t: Medida, folha: Tamanho): number {
  return cabeNaFolha(t, folha) ? capacidade({ w: t.l, h: t.a }, areaUtil(folha), 0) : 0
}

// as vagas da folha de um tamanho: as que cabem, com espaço se não gastar folha a mais, de cima
// para baixo e da esquerda para a direita
function vagasDoTamanho(t: Medida, folha: Tamanho): Vaga[] {
  const chave = `${t.l}x${t.a}|${folha}`
  let vagas = vagasDeTamanho.get(chave)
  if (!vagas) {
    const n = quantasCabem(t, folha)
    const postas = n ? encaixarPecas(Array.from({ length: n }, () => ({ w: t.l, h: t.a })), folha)[0]! : []
    vagas = postas
      .map(({ x, y, w, h }) => ({ x, y, w, h }))
      .sort((a, b) => Math.round(a.y) - Math.round(b.y) || a.x - b.x)
    vagasDeTamanho.set(chave, vagas)
  }
  return vagas
}

// as vagas de uma folha do layout; tamanho que não cabe não tem vaga
export function vagasDoLayout(layout: LayoutMontagem, folha: Tamanho): Vaga[] {
  if (layout === 'mosaico') return vagasDoMosaico(folha)
  const grade = GRADES.find(g => g.chave === layout)
  if (grade) return vagasDaGrade(grade.colunas, grade.linhas, folha)
  const t = medidaDoLayout(layout)
  return t ? vagasDoTamanho(t, folha) : []
}

// na grade e no mosaico não vai linha de corte; no tamanho e na misturada, vai
function linhaDoLayout(layout: LayoutPagina): boolean {
  return !ehGrade(layout)
}

// ---------------------------------------------------------------- a foto numa vaga

export function corteCentral(foto: FotoMedida, proporcao: number | null): CorteFoto {
  if (!proporcao) return { x: 0, y: 0, w: 1, h: 1 }
  const r = foto.largura / foto.altura
  if (r > proporcao) {
    const w = proporcao / r
    return { x: (1 - w) / 2, y: 0, w, h: 1 }
  }
  const h = r / proporcao
  return { x: 0, y: (1 - h) / 2, w: 1, h }
}

// quadrada conta como de pé
function fotoDeitada(foto: FotoMedida): boolean {
  return foto.largura > foto.altura
}

function vagaDeitada(vaga: Vaga): boolean {
  return vaga.w > vaga.h
}

function proporcaoDoCorte(foto: FotoMedida, corte: CorteFoto): number {
  return (corte.w * foto.largura) / (corte.h * foto.altura)
}

// a proporção da vaga do ponto de vista da foto
function proporcaoDaVaga(vaga: Vaga, rot: 0 | 90): number {
  return rot === 90 ? vaga.h / vaga.w : vaga.w / vaga.h
}

// a foto gira para cortar menos: deitada numa vaga de pé vai de lado, e vice-versa
function giroComoVaga(foto: FotoMedida, vaga: Vaga): 0 | 90 {
  if (Math.abs(vaga.w - vaga.h) < TOLERANCIA) return 0
  return fotoDeitada(foto) === vagaDeitada(vaga) ? 0 : 90
}

// O giro e o recorte de uma foto posta numa vaga nova. O recorte que veio junto (a cópia, a foto
// que troca de vaga) fica se a proporção casa com a vaga, em pé ou girada.
function acomodar(foto: FotoMedida, vaga: Vaga, conter: boolean, corte: CorteFoto | null): Pick<ItemFoto, 'rot' | 'corte'> {
  if (conter) return { rot: giroComoVaga(foto, vaga), corte: { x: 0, y: 0, w: 1, h: 1 } }
  if (corte) {
    const p = proporcaoDoCorte(foto, corte)
    if (Math.abs(p - vaga.w / vaga.h) <= TOLERANCIA) return { rot: 0, corte }
    if (Math.abs(p - vaga.h / vaga.w) <= TOLERANCIA) return { rot: 90, corte }
  }
  const rot = giroComoVaga(foto, vaga)
  return { rot, corte: corteCentral(foto, proporcaoDaVaga(vaga, rot)) }
}

let ultimoId = 0

function novoItem(entrada: EntradaFoto, vaga: Vaga, linha: boolean, id = ++ultimoId): ItemFoto {
  const conter = entrada.conter ?? false
  return {
    id,
    foto: entrada.foto,
    x: vaga.x,
    y: vaga.y,
    w: vaga.w,
    h: vaga.h,
    linha,
    conter,
    ...acomodar(entrada.foto, vaga, conter, conter ? null : (entrada.corte ?? null))
  }
}

function vagaDo(item: ItemFoto): Vaga {
  return { x: item.x, y: item.y, w: item.w, h: item.h }
}

// onde a foto aparece na vaga: preenchendo, a vaga inteira; inteira, o maior retângulo da
// proporção da foto, no meio
export function desenhoDoItem(item: ItemFoto): Vaga {
  if (!item.conter) return vagaDo(item)
  let r = proporcaoDoCorte(item.foto, item.corte)
  if (item.rot === 90) r = 1 / r
  const w = Math.min(item.w, item.h * r)
  const h = w / r
  return { x: item.x + (item.w - w) / 2, y: item.y + (item.h - h) / 2, w, h }
}

// os pixels da original usados por milímetro do papel, no lado que rende menos
export function dpiDoItem(item: ItemFoto): number {
  const d = desenhoDoItem(item)
  const [mmL, mmA] = item.rot === 90 ? [d.h, d.w] : [d.w, d.h]
  const pxL = item.corte.w * item.foto.largura
  const pxA = item.corte.h * item.foto.altura
  return Math.min(pxL / (mmL / 25.4), pxA / (mmA / 25.4))
}

export function itemBorrado(item: ItemFoto): boolean {
  return dpiDoItem(item) < DPI_MINIMO
}

// antes de escolher: o tamanho orientado como a foto, preenchendo com o recorte do meio
export function dpiNoTamanho(foto: FotoMedida, t: Medida): number {
  const deitada = fotoDeitada(foto)
  const vaga = {
    x: 0,
    y: 0,
    w: deitada ? Math.max(t.l, t.a) : Math.min(t.l, t.a),
    h: deitada ? Math.min(t.l, t.a) : Math.max(t.l, t.a)
  }
  return dpiDoItem(novoItem({ foto }, vaga, false, 0))
}

// a vaga da mesma medida, em pé ou deitada
function mesmaMedida(a: Vaga, b: Vaga): boolean {
  const igual = (x: number, y: number) => Math.abs(x - y) <= TOLERANCIA
  return (igual(a.w, b.w) && igual(a.h, b.h)) || (igual(a.w, b.h) && igual(a.h, b.w))
}

function mesmaVaga(a: Vaga, b: Vaga): boolean {
  const igual = (x: number, y: number) => Math.abs(x - y) <= TOLERANCIA
  return igual(a.x, b.x) && igual(a.y, b.y) && igual(a.w, b.w) && igual(a.h, b.h)
}

// para onde a foto pode ir ao ser arrastada: no N por folha, qualquer vaga; no tamanho e na
// misturada, só a de mesma medida
export function vagasCompativeis(pagina: PaginaFotos, a: Vaga, b: Vaga): boolean {
  return ehGrade(pagina.layout) || mesmaMedida(a, b)
}

// ---------------------------------------------------------------- montar as folhas

// as entradas em ordem nas folhas do layout; a última fica com as vagas que sobraram vazias.
// Sem foto nenhuma, uma folha vazia. Tamanho que não cabe: nenhuma folha.
export function montarFolhas(entradas: EntradaFoto[], layout: LayoutMontagem, folha: Tamanho): PaginaFotos[] {
  if (layout === 'mosaico') return montarMosaico(entradas, folha)
  const vagas = vagasDoLayout(layout, folha)
  if (!vagas.length) return []
  const linha = linhaDoLayout(layout)
  const paginas: PaginaFotos[] = []
  for (let i = 0; i === 0 || i < entradas.length; i += vagas.length) {
    const bloco = entradas.slice(i, i + vagas.length)
    paginas.push({
      layout,
      itens: bloco.map((e, k) => novoItem(e, vagas[k]!, linha)),
      vazias: vagas.slice(bloco.length),
      livre: false,
      antes: null
    })
  }
  return paginas
}

// a que já traz recorte e está preenchendo vale pelo recorte; as outras, pela foto
function entradaDeitada(e: EntradaFoto): boolean {
  return e.corte && !e.conter ? proporcaoDoCorte(e.foto, e.corte) > 1 : fotoDeitada(e.foto)
}

// A grande leva a próxima deitada (sem deitada, uma de pé girada, se sobram mais de 2 de pé); as
// pequenas, até 2 de pé, completadas com deitadas giradas. A ordem não é a da lista: são dois grupos.
function montarMosaico(entradas: EntradaFoto[], folha: Tamanho): PaginaFotos[] {
  const vagas = vagasDoMosaico(folha)
  const deitadas = entradas.filter(entradaDeitada)
  const dePe = entradas.filter(e => !entradaDeitada(e))
  const paginas: PaginaFotos[] = []
  do {
    const grande = deitadas.shift() ?? (dePe.length > 2 ? dePe.shift() : undefined)
    const pequenas = dePe.splice(0, 2)
    while (pequenas.length < 2 && deitadas.length) pequenas.push(deitadas.shift()!)
    const nas = [grande, pequenas[0], pequenas[1]]
    paginas.push({
      layout: 'mosaico',
      itens: nas.flatMap((e, k) => (e ? [novoItem(e, vagas[k]!, false)] : [])),
      vazias: vagas.filter((_, k) => !nas[k]),
      livre: false,
      antes: null
    })
  } while (deitadas.length || dePe.length)
  return paginas
}

function vagasPorFolha(layout: LayoutMontagem, folha: Tamanho): number {
  return vagasDoLayout(layout, folha).length
}

// Para encher a folha: menos fotos que vagas e a conta dividindo certinho, cada uma repete
// seguida (1 foto no 6 por folha, 6 vezes; 2 fotos, 3 vezes cada). Senão, uma vez cada.
function repetirParaEncher(entradas: EntradaFoto[], n: number): EntradaFoto[] {
  const k = entradas.length
  if (!k || k >= n || n % k) return entradas
  return entradas.flatMap(e => Array.from({ length: n / k }, () => e))
}

// a escolha de todas, o Montar de novo e a troca da folha: com a repetição
export function montarTodas(entradas: EntradaFoto[], layout: LayoutMontagem, folha: Tamanho): PaginaFotos[] {
  return montarFolhas(repetirParaEncher(entradas, vagasPorFolha(layout, folha)), layout, folha)
}

// ---------------------------------------------------------------- as ações

// o resultado das ações que podem criar folhas: quantas apareceram logo depois da folha e para
// qual folha (0-based) foi a foto ou a cópia
export interface MudancaFolhas {
  paginas: PaginaFotos[]
  novas: number
  destino?: number
}

function trocaPagina(paginas: PaginaFotos[], i: number, novas: PaginaFotos[]): PaginaFotos[] {
  return [...paginas.slice(0, i), ...novas, ...paginas.slice(i + 1)]
}

function trocaItem(pagina: PaginaFotos, id: number, troca: (item: ItemFoto) => ItemFoto): PaginaFotos {
  return { ...pagina, itens: pagina.itens.map(it => (it.id === id ? troca(it) : it)) }
}

function entradaDo(item: ItemFoto): EntradaFoto {
  return { foto: item.foto, corte: item.corte, conter: item.conter }
}

// só esta folha muda, com a repetição; o que não couber vai para folhas novas logo depois
export function trocarLayoutDaFolha(paginas: PaginaFotos[], i: number, layout: LayoutMontagem, folha: Tamanho): MudancaFolhas {
  const pagina = paginas[i]!
  if (pagina.layout === layout) return { paginas, novas: 0 }
  const novas = montarTodas(pagina.itens.map(entradaDo), layout, folha)
  if (!novas.length) return { paginas, novas: 0 }
  return { paginas: trocaPagina(paginas, i, novas), novas: novas.length - 1 }
}

interface Reencaixe extends EntradaFoto {
  id: number
  w: number
  h: number
}

// a misturada: cada foto com a medida da vaga dela, encaixadas de novo; sem vagas vazias
function reencaixar(lista: Reencaixe[], folha: Tamanho): PaginaFotos[] {
  return encaixarPecas(lista, folha).map(postas => ({
    layout: 'misturada' as const,
    itens: [...postas].sort((a, b) => a.peca - b.peca).map(p => novoItem(lista[p.peca]!, p, true, lista[p.peca]!.id)),
    vazias: [],
    livre: false,
    antes: null
  }))
}

function reencaixeDo(item: ItemFoto): Reencaixe {
  return { ...entradaDo(item), id: item.id, w: item.w, h: item.h }
}

function folhaDoItem(novas: PaginaFotos[], id: number): number {
  return novas.findIndex(p => p.itens.some(it => it.id === id))
}

// A vaga da foto passa a ter o tamanho escolhido, orientado como a foto, e a foto preenche sem o
// recorte antigo. A folha vira misturada: todas reencaixadas, cada uma com a medida que tinha.
export function trocarTamanhoDaFoto(paginas: PaginaFotos[], i: number, id: number, t: Medida, folha: Tamanho): MudancaFolhas {
  const lista = paginas[i]!.itens.map((it) => {
    if (it.id !== id) return reencaixeDo(it)
    const deitada = fotoDeitada(it.foto)
    const maior = Math.max(t.l, t.a)
    const menor = Math.min(t.l, t.a)
    return { id, foto: it.foto, conter: false, corte: null, w: deitada ? maior : menor, h: deitada ? menor : maior }
  })
  const novas = reencaixar(lista, folha)
  return { paginas: trocaPagina(paginas, i, novas), novas: novas.length - 1, destino: i + folhaDoItem(novas, id) }
}

// a foto numa vaga vazia da folha: preenchendo, com o recorte que trouxer ou o do meio
export function porFotoNaVaga(pagina: PaginaFotos, k: number, entrada: EntradaFoto, id?: number): PaginaFotos {
  const vaga = pagina.vazias[k]!
  return {
    ...pagina,
    itens: [...pagina.itens, novoItem(entrada, vaga, linhaDoLayout(pagina.layout), id)],
    vazias: pagina.vazias.filter((_, j) => j !== k)
  }
}

// A cópia herda foto, recorte e inteira/preencher. Na misturada, a folha se encaixa de novo;
// nas outras, vai na primeira vaga vazia desta folha, da seguinte (do mesmo layout) ou de uma
// folha nova logo depois.
export function copiarItem(paginas: PaginaFotos[], i: number, id: number, folha: Tamanho): MudancaFolhas {
  const pagina = paginas[i]!
  const item = pagina.itens.find(it => it.id === id)!
  const copia = ++ultimoId
  if (pagina.layout === 'misturada') {
    const novas = reencaixar([...pagina.itens.map(reencaixeDo), { ...reencaixeDo(item), id: copia }], folha)
    return { paginas: trocaPagina(paginas, i, novas), novas: novas.length - 1, destino: i + folhaDoItem(novas, copia) }
  }
  if (pagina.vazias.length) {
    return { paginas: trocaPagina(paginas, i, [porFotoNaVaga(pagina, 0, entradaDo(item), copia)]), novas: 0, destino: i }
  }
  const seguinte = paginas[i + 1]
  if (seguinte && seguinte.layout === pagina.layout && seguinte.vazias.length) {
    return { paginas: trocaPagina(paginas, i + 1, [porFotoNaVaga(seguinte, 0, entradaDo(item), copia)]), novas: 0, destino: i + 1 }
  }
  const nova = montarFolhas([entradaDo(item)], pagina.layout, folha)
  return { paginas: [...paginas.slice(0, i + 1), ...nova, ...paginas.slice(i + 1)], novas: nova.length, destino: i + 1 }
}

// A foto que chega numa vaga vinda de outra, olhando a vaga de onde veio: a inteira só alterna o
// giro se a orientação da vaga mudou; a preenchendo mantém o recorte se ele casa com a vaga, em
// pé ou girada, senão recorta no meio com o giro que veio.
function mudarDeVaga(item: ItemFoto, vaga: Vaga): ItemFoto {
  const movido = { ...item, x: vaga.x, y: vaga.y, w: vaga.w, h: vaga.h }
  if (item.conter) {
    return vagaDeitada(vaga) === vagaDeitada(item) ? movido : { ...movido, rot: item.rot === 90 ? 0 : 90 }
  }
  const p = proporcaoDoCorte(item.foto, item.corte)
  if (Math.abs(p - vaga.w / vaga.h) <= TOLERANCIA) return { ...movido, rot: 0 }
  if (Math.abs(p - vaga.h / vaga.w) <= TOLERANCIA) return { ...movido, rot: 90 }
  return { ...movido, corte: corteCentral(item.foto, proporcaoDaVaga(vaga, item.rot)) }
}

// arrastar uma sobre a outra: as vagas ficam; as fotos (com recorte, modo e giro) trocam
export function trocarItens(pagina: PaginaFotos, idA: number, idB: number): PaginaFotos {
  const a = pagina.itens.find(it => it.id === idA)!
  const b = pagina.itens.find(it => it.id === idB)!
  return {
    ...pagina,
    itens: pagina.itens.map((it) => {
      if (it.id === idA) return mudarDeVaga(b, vagaDo(a))
      if (it.id === idB) return mudarDeVaga(a, vagaDo(b))
      return it
    })
  }
}

// arrastar para a vaga vazia: a foto vai para lá e a vaga dela fica vazia, no fim da lista
export function moverItem(pagina: PaginaFotos, id: number, k: number): PaginaFotos {
  const item = pagina.itens.find(it => it.id === id)!
  const vaga = pagina.vazias[k]!
  return {
    ...pagina,
    itens: pagina.itens.map(it => (it.id === id ? mudarDeVaga(it, vaga) : it)),
    vazias: [...pagina.vazias.filter((_, j) => j !== k), vagaDo(item)]
  }
}

// No encaixe, alterna o giro; a preenchendo recorta de novo no meio. No livre, troca largura e
// altura no mesmo centro, sem recortar, e ajusta para dentro da folha.
export function girarItem(pagina: PaginaFotos, id: number, folha: Tamanho): PaginaFotos {
  return trocaItem(pagina, id, (it) => {
    const rot = it.rot === 90 ? 0 : 90
    if (!pagina.livre) {
      return { ...it, rot, corte: it.conter ? it.corte : corteCentral(it.foto, proporcaoDaVaga(it, rot)) }
    }
    const papel = FOLHA_MM[folha]
    // maior que a folha depois de girar: diminui na proporção
    const k = Math.min(1, papel.l / it.h, papel.a / it.w)
    const w = it.h * k
    const h = it.w * k
    const x = Math.min(Math.max(0, it.x + it.w / 2 - w / 2), papel.l - w)
    const y = Math.min(Math.max(0, it.y + it.h / 2 - h / 2), papel.a - h)
    return { ...it, rot, x, y, w, h }
  })
}

// alterna inteira e preenchendo: o recorte antigo se perde
export function alternarInteira(pagina: PaginaFotos, id: number): PaginaFotos {
  return trocaItem(pagina, id, (it) => {
    const conter = !it.conter
    return { ...it, conter, ...acomodar(it.foto, it, conter, null) }
  })
}

export function enquadrarItem(pagina: PaginaFotos, id: number, corte: CorteFoto): PaginaFotos {
  return trocaItem(pagina, id, it => ({ ...it, corte }))
}

// no modo livre, a foto movida e redimensionada à mão
export function posicionarItem(pagina: PaginaFotos, id: number, vaga: Vaga): PaginaFotos {
  return trocaItem(pagina, id, it => ({ ...it, ...vaga }))
}

// no encaixe a vaga fica vazia; no livre, a foto só some
export function tirarItem(pagina: PaginaFotos, id: number): PaginaFotos {
  const item = pagina.itens.find(it => it.id === id)!
  return {
    ...pagina,
    itens: pagina.itens.filter(it => it.id !== id),
    vazias: pagina.livre ? pagina.vazias : [...pagina.vazias, vagaDo(item)]
  }
}

// Guarda como estava. A inteira passa a ocupar só o que aparece dela e vira preenchendo com a
// foto toda; as vagas vazias somem.
export function entrarLivre(pagina: PaginaFotos): PaginaFotos {
  return {
    ...pagina,
    itens: pagina.itens.map(it => (it.conter ? { ...it, ...desenhoDoItem(it), conter: false } : it)),
    vazias: [],
    livre: true,
    antes: { ...pagina, livre: false, antes: null }
  }
}

// A folha volta a ser como estava ao entrar no livre. Sem a cópia (estado antigo), as fotos dela
// são montadas de novo no layout de quem começou, podendo virar várias folhas.
export function voltarAoEncaixe(paginas: PaginaFotos[], i: number, layout: LayoutMontagem | null, folha: Tamanho): MudancaFolhas {
  const pagina = paginas[i]!
  if (pagina.antes) return { paginas: trocaPagina(paginas, i, [pagina.antes]), novas: 0 }
  const novas = layout ? montarFolhas(pagina.itens.map(it => ({ foto: it.foto })), layout, folha) : []
  if (!novas.length) return { paginas, novas: 0 }
  return { paginas: trocaPagina(paginas, i, novas), novas: novas.length - 1 }
}

// Fotos que chegam depois: a primeira na vaga do Adicionar, se ela continua vazia; as outras nas
// vagas vazias, folha por folha; o que sobrar em folhas novas no fim, sem repetição. destinos =
// a folha (0-based) de cada foto nova.
export function colocarFotosNovas(
  paginas: PaginaFotos[],
  fotos: FotoMedida[],
  layout: LayoutMontagem,
  folha: Tamanho,
  alvo: { pagina: number, vaga: Vaga } | null = null
): { paginas: PaginaFotos[], destinos: number[] } {
  const lista = [...paginas]
  const destinos: number[] = []
  const resto = [...fotos]
  const pagina = alvo ? lista[alvo.pagina] : undefined
  const k = pagina ? pagina.vazias.findIndex(v => mesmaVaga(v, alvo!.vaga)) : -1
  if (pagina && k >= 0 && resto.length) {
    lista[alvo!.pagina] = porFotoNaVaga(pagina, k, { foto: resto.shift()! })
    destinos.push(alvo!.pagina)
  }
  for (let i = 0; i < lista.length && resto.length; i++) {
    while (lista[i]!.vazias.length && resto.length) {
      lista[i] = porFotoNaVaga(lista[i]!, 0, { foto: resto.shift()! })
      destinos.push(i)
    }
  }
  if (resto.length) {
    const novas = montarFolhas(resto.map(foto => ({ foto })), layout, folha)
    novas.forEach((p, j) => p.itens.forEach(() => destinos.push(lista.length + j)))
    lista.push(...novas)
  }
  return { paginas: lista, destinos }
}

// A foto que a página tirou: sai de todas as folhas (e da cópia de antes do livre); no encaixe a
// vaga fica vazia. A folha que tinha a foto e ficou sem nenhuma sai.
export function tirarFotos(paginas: PaginaFotos[], chaves: Set<string>): PaginaFotos[] {
  const tirar = (p: PaginaFotos): PaginaFotos => {
    const fora = p.itens.filter(it => chaves.has(it.foto.chave))
    return {
      ...p,
      itens: p.itens.filter(it => !chaves.has(it.foto.chave)),
      vazias: p.livre ? p.vazias : [...p.vazias, ...fora.map(vagaDo)],
      antes: p.antes ? tirar(p.antes) : null
    }
  }
  return paginas.flatMap((p) => {
    const tinha = p.itens.some(it => chaves.has(it.foto.chave))
    const nova = tirar(p)
    return tinha && !nova.itens.length ? [] : [nova]
  })
}

// uma folha vazia no fim, no layout da última (a misturada não tem vagas: a de quem começou)
export function maisUmaFolha(paginas: PaginaFotos[], layout: LayoutMontagem, folha: Tamanho): PaginaFotos[] {
  const ultima = paginas.at(-1)
  const deQual = ultima && ultima.layout !== 'misturada' ? ultima.layout : layout
  return [...paginas, ...montarFolhas([], deQual, folha)]
}

// ---------------------------------------------------------------- o estado

function paginaParaEstado(p: PaginaFotos): PaginaEstado {
  return {
    layout: p.layout,
    itens: p.itens.map(it => ({
      foto: it.foto.chave,
      x: it.x,
      y: it.y,
      w: it.w,
      h: it.h,
      rot: it.rot,
      corte: { ...it.corte },
      conter: it.conter,
      linha: it.linha
    })),
    vazias: p.vazias.map(v => ({ x: v.x, y: v.y, w: v.w, h: v.h })),
    livre: p.livre,
    antes: p.antes ? paginaParaEstado(p.antes) : null
  }
}

export function paraEstado(folha: Tamanho, layout: LayoutMontagem | null, fotos: string[], paginas: PaginaFotos[]): EstadoMontagem {
  return { folha, layout, fotos: [...fotos], paginas: paginas.map(paginaParaEstado) }
}

// ---- a leitura: o estado vem do aparelho ou do servidor, então tudo é conferido

type Solto = Record<string, unknown>

function objeto(v: unknown): Solto | null {
  return v && typeof v === 'object' && !Array.isArray(v) ? (v as Solto) : null
}

function numero(v: unknown): v is number {
  return typeof v === 'number' && Number.isFinite(v)
}

function lerVaga(v: unknown): Vaga | null {
  const o = objeto(v)
  return o && numero(o.x) && numero(o.y) && numero(o.w) && numero(o.h) && o.w > 0 && o.h > 0
    ? { x: o.x, y: o.y, w: o.w, h: o.h }
    : null
}

function lerLayout(v: unknown): LayoutPagina | null {
  if (typeof v !== 'string') return null
  return v === 'misturada' || ehGrade(v) || medidaDoLayout(v) ? (v as LayoutPagina) : null
}

function lerItem(v: unknown, fotos: Map<string, FotoMedida>): ItemFoto | null {
  const o = objeto(v)
  const vaga = lerVaga(o)
  const corte = lerVaga(o?.corte)
  const foto = typeof o?.foto === 'string' ? fotos.get(o.foto) : undefined
  if (!o || !vaga || !corte || !foto || (o.rot !== 0 && o.rot !== 90)) return null
  return { id: ++ultimoId, foto, ...vaga, rot: o.rot, corte, conter: o.conter === true, linha: o.linha === true }
}

// o item cuja foto não existe mais sai sem deixar vaga vazia
function lerPagina(v: unknown, fotos: Map<string, FotoMedida>, livre: boolean | null): PaginaFotos | null {
  const o = objeto(v)
  const layout = lerLayout(o?.layout)
  if (!o || !layout) return null
  const itens = (Array.isArray(o.itens) ? o.itens : []).map(i => lerItem(i, fotos)).filter((i): i is ItemFoto => !!i)
  const ehLivre = livre ?? o.livre === true
  const vazias = ehLivre ? [] : (Array.isArray(o.vazias) ? o.vazias : []).map(lerVaga).filter((x): x is Vaga => !!x)
  const antes = ehLivre && livre === null ? lerPagina(o.antes, fotos, false) : null
  return { layout, itens, vazias, livre: ehLivre, antes }
}

// Reabre a montagem como estava, se o estado é da mesma folha, tem layout e tem folhas. Devolve
// também as chaves que o estado conhecia: as fotos fora delas são novas. O formato antigo (livre
// no topo, de antes de 17/12/2026) põe todas as folhas no livre, sem a cópia de antes.
export function deEstado(estado: unknown, folha: Tamanho, fotos: FotoMedida[]): {
  layout: LayoutMontagem
  paginas: PaginaFotos[]
  conhecidas: Set<string>
} | null {
  const o = objeto(estado)
  const layout = lerLayout(o?.layout)
  if (!o || o.folha !== folha || !layout || layout === 'misturada' || !Array.isArray(o.paginas) || !o.paginas.length) {
    return null
  }
  const porChave = new Map(fotos.map(f => [f.chave, f]))
  const livre = o.livre === true ? true : null
  const paginas = o.paginas
    .map(p => lerPagina(p, porChave, livre))
    .filter((p): p is PaginaFotos => !!p && (p.itens.length > 0 || p.vazias.length > 0))
  const conhecidas = new Set((Array.isArray(o.fotos) ? o.fotos : []).filter((c): c is string => typeof c === 'string'))
  return { layout, paginas, conhecidas }
}
