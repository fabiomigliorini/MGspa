// Montagem de fotos para imprimir (TASK-324): as contas da folha, sem Vue nem tela. Tudo em
// milímetros, com a folha em pé. A foto entra pela largura e altura dela em pixels e pelo recorte
// normalizado (x, y, w, h de 0 a 1 sobre a foto inteira).
//
// Cada folha tem o seu layout:
// - N por folha (as chaves de GRADES): a folha vira uma grade de N vagas iguais, com a foto inteira
//   (sobra borda branca) ou preenchendo a vaga (recortada). O mosaico (3 por folha, 1 deitada e 2
//   de pé): uma vaga grande deitada em cima e duas pequenas de pé embaixo, as três no formato da
//   10x15;
// - um tamanho (10x15, 13x18… ou o personalizado): as vagas de quantas couberem desse tamanho,
//   com a linha de corte em volta;
// - misturada: a folha em que o cliente trocou o tamanho de uma foto. As fotos de tamanhos
//   diferentes se encaixam nela gastando menos papel, e o que não cabe vai para uma folha nova
//   logo depois.
// Mexer numa folha (o layout dela, o tamanho de uma foto, mais uma cópia) rearruma só ela: as
// outras ficam como o cliente deixou.
//
// As páginas são { layout, itens, vazias, livre, antes }, onde cada item é uma foto numa vaga
// { id, foto, x, y, w, h, rot, corte, conter, linha }: a vaga (x, y, w, h), a foto girada 90° ou
// não (rot), o recorte, se cabe inteira na vaga (conter) e se leva a linha de corte (linha). A
// folha no modo livre (livre) guarda como estava no encaixe (antes), para voltar a ele.
import { MaxRectsPacker } from 'maxrects-packer'

export const FOLHAS = {
  A4: { tamanho: 'A4', largura: 210, altura: 297 },
  A3: { tamanho: 'A3', largura: 297, altura: 420 },
}

// a borda que a copiadora não imprime
export const MARGEM = 5
// o espaço em branco entre as fotos, em todos os layouts: a guilhotina refila entre uma e outra.
// No tamanho e na misturada, só quando não gasta folha a mais: senão as fotos encostam, com a
// linha de corte (a 10x15 no A4: com o espaço, cabem 2 por folha em vez de 3)
export const ESPACO = 3
// abaixo disso a foto sai borrada no papel
export const DPI_MINIMO = 150

export const TAMANHOS = [
  { tamanho: '10x15', largura: 100, altura: 150 },
  { tamanho: '13x18', largura: 130, altura: 180 },
  { tamanho: '15x21', largura: 150, altura: 210 },
  { tamanho: '20x25', largura: 200, altura: 250 },
  { tamanho: '20x30', largura: 200, altura: 300 },
]

// as opções de várias por folha, na ordem da tela: quantas fotos (n) e as colunas × linhas da
// grade, com a folha em pé; o mosaico não é grade
export const GRADES = {
  1: { n: 1, colunas: 1, linhas: 1 },
  2: { n: 2, colunas: 1, linhas: 2 },
  3: { n: 3, colunas: 1, linhas: 3, nome: 'em faixa' },
  mosaico: { n: 3, mosaico: true, nome: '1 deitada e 2 de pé' },
  4: { n: 4, colunas: 2, linhas: 2 },
  6: { n: 6, colunas: 2, linhas: 3 },
  9: { n: 9, colunas: 3, linhas: 3 },
}
export const POR_FOLHA = ['1', '2', '3', 'mosaico', '4', '6', '9']
// o formato das vagas do mosaico: o da foto 10x15
const FORMATO_MOSAICO = 1.5

// o tamanho mínimo do personalizado, em cm: menor que isso não se corta direito
export const MEDIDA_MINIMA = 2

// o tamanho pela chave: o padrão vem da tabela; o personalizado vem na própria chave, em cm,
// com o lado menor primeiro ("9.5x12")
export const tamanhoDe = (chave) => {
  const padrao = TAMANHOS.find((t) => t.tamanho === chave)
  if (padrao) return padrao
  const [largura, altura] = String(chave).split('x').map(Number)
  return { tamanho: chave, largura: largura * 10, altura: altura * 10, personalizado: true }
}

// a chave do tamanho personalizado, em pé: a moldura segue a foto, como nos padrões
export const chaveDoTamanho = (a, b) => `${Math.min(+a, +b)}x${Math.max(+a, +b)}`

// a medida para mostrar: "9,5 × 12 cm"
export const medidaDe = (chave) => {
  const t = tamanhoDe(chave)
  const cm = (mm) => String(mm / 10).replace('.', ',')
  return `${cm(t.largura)} × ${cm(t.altura)} cm`
}

// o espaço que imprime, dentro da margem
export const area = (folha) => ({
  largura: folha.largura - 2 * MARGEM,
  altura: folha.altura - 2 * MARGEM,
})

// o tamanho padrão cabe na folha, em pé ou deitado?
export const cabe = (t, folha) => {
  const a = area(folha)
  return (
    (t.largura <= a.largura && t.altura <= a.altura) ||
    (t.altura <= a.largura && t.largura <= a.altura)
  )
}

// as vagas do mosaico: a grande deitada em cima, na largura da folha, e as duas de pé lado a lado
// embaixo, as três no mesmo formato; o bloco fica no meio da folha
const vagasDoMosaico = (folha) => {
  const a = area(folha)
  let grande = { w: a.largura, h: a.largura / FORMATO_MOSAICO }
  let pequena = { w: (a.largura - ESPACO) / 2, h: ((a.largura - ESPACO) / 2) * FORMATO_MOSAICO }
  // na folha larga demais, as três diminuem até caber
  const k = Math.min(1, (a.altura - ESPACO) / (grande.h + pequena.h))
  grande = { w: grande.w * k, h: grande.h * k }
  pequena = { w: pequena.w * k, h: pequena.h * k }
  const x = MARGEM + (a.largura - grande.w) / 2
  const y = MARGEM + (a.altura - grande.h - ESPACO - pequena.h) / 2
  return [
    { x, y, ...grande },
    { x, y: y + grande.h + ESPACO, ...pequena },
    { x: x + pequena.w + ESPACO, y: y + grande.h + ESPACO, ...pequena },
  ]
}

// as vagas do N por folha, da esquerda para a direita e de cima para baixo
export const vagasDaGrade = (chave, folha) => {
  if (GRADES[chave].mosaico) return vagasDoMosaico(folha)
  const { colunas, linhas } = GRADES[chave]
  const a = area(folha)
  const w = (a.largura - (colunas - 1) * ESPACO) / colunas
  const h = (a.altura - (linhas - 1) * ESPACO) / linhas
  const vagas = []
  for (let l = 0; l < linhas; l++) {
    for (let c = 0; c < colunas; c++) {
      vagas.push({ x: MARGEM + c * (w + ESPACO), y: MARGEM + l * (h + ESPACO), w, h })
    }
  }
  return vagas
}

// o maior recorte da proporção pedida, no meio da foto
export const corteCentral = (foto, proporcao) => {
  if (!proporcao) return { x: 0, y: 0, w: 1, h: 1 }
  const r = foto.largura / foto.altura
  if (r > proporcao) {
    const w = proporcao / r
    return { x: (1 - w) / 2, y: 0, w, h: 1 }
  }
  const h = r / proporcao
  return { x: 0, y: (1 - h) / 2, w: 1, h }
}

// a proporção da vaga do ponto de vista da foto (girada, a largura da foto vai na altura da vaga)
export const proporcaoDaVaga = (item) => (item.rot ? item.h / item.w : item.w / item.h)

// onde a foto aparece: cobrindo a vaga (o recorte já tem a proporção dela) ou inteira e centrada
export const desenho = (item) => {
  if (!item.conter) return { x: item.x, y: item.y, w: item.w, h: item.h }
  let r = (item.corte.w * item.foto.largura) / (item.corte.h * item.foto.altura)
  if (item.rot) r = 1 / r
  let w = item.w
  let h = w / r
  if (h > item.h) {
    h = item.h
    w = h * r
  }
  return { x: item.x + (item.w - w) / 2, y: item.y + (item.h - h) / 2, w, h }
}

// a resolução da foto no papel, em pontos por polegada
export const dpi = (item) => {
  const d = desenho(item)
  const [mmW, mmH] = item.rot ? [d.h, d.w] : [d.w, d.h]
  const pxW = item.corte.w * item.foto.largura
  const pxH = item.corte.h * item.foto.altura
  return Math.min(pxW / (mmW / 25.4), pxH / (mmH / 25.4))
}

export const deitada = (foto) => foto.largura > foto.altura

// a foto como vai para o papel, já recortada, é deitada? (a inteira tem o recorte da foto toda)
const deitadaNoCorte = (e) => e.corte.w * e.foto.largura > e.corte.h * e.foto.altura
const vagaDeitada = (v) => v.w > v.h
const vagaQuadrada = (v) => Math.abs(v.w - v.h) < 0.01

const novoId = (() => {
  let n = 0
  return () => ++n
})()

// ---- os layouts ----
export const MISTURADA = 'misturada'
export const ehGrade = (layout) => !!GRADES[layout]
// o tamanho e a misturada levam a linha de corte em volta da foto; o N por folha, não
const linhaDo = (layout) => !ehGrade(layout)

// o layout cabe na folha? (o N por folha sempre cabe)
export const layoutCabe = (layout, folha) =>
  ehGrade(layout) || (layout !== MISTURADA && cabe(tamanhoDe(layout), folha))

// ---- a foto na vaga ----
// a foto nova na vaga: inteira, de pé ou deitada como a vaga; cobrindo, o recorte que ela já tem
// serve se casa com a vaga (girada ou não), senão recorta de novo no meio, girada para cortar menos
const acomodarNaVaga = (item) => {
  const comoAVaga = vagaQuadrada(item) || deitada(item.foto) === vagaDeitada(item) ? 0 : 90
  if (item.conter) {
    item.corte = { x: 0, y: 0, w: 1, h: 1 }
    item.rot = comoAVaga
    return
  }
  if (item.corte) {
    const r = (item.corte.w * item.foto.largura) / (item.corte.h * item.foto.altura)
    if (Math.abs(r - item.w / item.h) < 0.01) {
      item.rot = 0
      return
    }
    if (Math.abs(r - item.h / item.w) < 0.01) {
      item.rot = 90
      return
    }
  }
  item.rot = comoAVaga
  item.corte = corteCentral(item.foto, proporcaoDaVaga(item))
}

// a entrada é a foto que vai para uma vaga: { foto, conter, corte } (o recorte é opcional)
const naVaga = (entrada, vaga, linha) => {
  const item = {
    id: novoId(),
    foto: entrada.foto,
    x: vaga.x,
    y: vaga.y,
    w: vaga.w,
    h: vaga.h,
    rot: 0,
    corte: entrada.corte ? { ...entrada.corte } : null,
    conter: !!entrada.conter,
    linha,
  }
  acomodarNaVaga(item)
  return item
}

const entradaDe = (item) => ({ foto: item.foto, conter: item.conter, corte: item.corte })

// a resolução que a foto teria no tamanho, antes de pôr na folha: para avisar na hora de escolher
export const dpiNoTamanho = (foto, chave) => {
  const t = tamanhoDe(chave)
  // a moldura segue a foto: foto deitada, tamanho deitado
  const [w, h] = deitada(foto) ? [t.altura, t.largura] : [t.largura, t.altura]
  return dpi(naVaga({ foto }, { x: 0, y: 0, w, h }, false))
}

// ---- o encaixe dos tamanhos ----
// o melhor empacotamento de um monte de peças: o empacotador tenta três jeitos, mais a grade
// uniforme, e fica com o de menos folhas (nenhum acerta sempre: no A3, as 6 de 10x15 cabem numa
// folha só num deles); no empate, com o que gira menos fotos (a folha fica mais arrumada)
const melhorDe = (candidatos) =>
  candidatos
    .filter(Boolean)
    .reduce((melhor, c) =>
      c.folhas.length < melhor.folhas.length ||
      (c.folhas.length === melhor.folhas.length && c.giradas < melhor.giradas)
        ? c
        : melhor,
    )

// O espaço entre as fotos: cada peça ocupa o espaço a mais na largura e na altura, e a folha
// também (a última de cada fileira não precisa do espaço depois dela); no fim, as vagas voltam à
// medida da foto
const candidatosDe = (pecas, a, espaco) => {
  const comEspaco = { largura: a.largura + espaco, altura: a.altura + espaco }
  const semEspaco = (c) => ({
    ...c,
    folhas: c.folhas.map((rects) =>
      rects.map((r) => ({ ...r, width: r.width - espaco, height: r.height - espaco })),
    ),
  })
  const candidatos = [0, 1, 2].map((logic) => {
    const empacotador = new MaxRectsPacker(comEspaco.largura, comEspaco.altura, 0, {
      smart: false,
      pot: false,
      square: false,
      allowRotation: true,
      border: 0,
      logic,
    })
    empacotador.addArray(pecas.map((p) => ({ width: p.w + espaco, height: p.h + espaco, data: p })))
    const folhas = empacotador.bins.map((b) => b.rects.map((r) => ({ ...r })))
    return { folhas, giradas: folhas.flat().filter((r) => r.rot).length }
  })
  return [...candidatos, emGrade(pecas, comEspaco, espaco)].filter(Boolean).map(semEspaco)
}

const empacotar = (pecas, a, espaco) => melhorDe(candidatosDe(pecas, a, espaco))

// quantas peças iguais cabem numa folha: empacota mais do que a área comporta e conta a folha
// mais cheia de todos os jeitos (o escolhido desempata pela foto menos girada e pode encher menos)
const capacidade = (peca, a, espaco) => {
  const n = Math.min(200, 2 * Math.floor((a.largura * a.altura) / (peca.w * peca.h)) + 1)
  const pecas = Array(n).fill(peca)
  return Math.max(...candidatosDe(pecas, a, espaco).flatMap((c) => c.folhas.map((f) => f.length)))
}

// os iguais primeiro: cada tamanho enche as folhas dele, e só as sobras de todos se misturam
// (misturando tudo de uma vez, o empacotador espalha as peças e gasta uma folha a mais: 5 de
// 9,5x12 e 2 de 10x15 cabem em duas folhas, 4 numa e as outras 3 na outra)
const porGrupos = (pecas, a, espaco) => {
  const grupos = new Map()
  for (const p of pecas) {
    const chave = `${Math.min(p.w, p.h)}x${Math.max(p.w, p.h)}`
    if (!grupos.has(chave)) grupos.set(chave, [])
    grupos.get(chave).push(p)
  }
  if (grupos.size < 2) return null
  const folhas = []
  const sobras = []
  for (const grupo of grupos.values()) {
    const cabem = capacidade(grupo[0], a, espaco)
    const cheias = Math.floor(grupo.length / cabem)
    for (let i = 0; i < cheias; i++) {
      folhas.push(...empacotar(grupo.slice(i * cabem, (i + 1) * cabem), a, espaco).folhas)
    }
    sobras.push(...grupo.slice(cheias * cabem))
  }
  if (sobras.length) folhas.push(...empacotar(sobras, a, espaco).folhas)
  return { folhas, giradas: folhas.flat().filter((r) => r.rot).length }
}

// as peças ({ w, h }) nas folhas que gastarem menos: as vagas de cada folha, com a peça de cada
// uma, e o bloco no meio da folha (a margem fica igual dos dois lados). Com o espaço entre as
// fotos, a não ser que ele gaste folha a mais: aí encostam
const posicionar = (pecas, folha) => {
  const a = area(folha)
  const jeito = (espaco) => melhorDe([empacotar(pecas, a, espaco), porGrupos(pecas, a, espaco)])
  const comEspaco = jeito(ESPACO)
  const encostadas = comEspaco.folhas.length > 1 ? jeito(0) : comEspaco
  const melhor = encostadas.folhas.length < comEspaco.folhas.length ? encostadas : comEspaco
  return melhor.folhas.map((rects) => {
    const largura = Math.max(...rects.map((r) => r.x + r.width))
    const altura = Math.max(...rects.map((r) => r.y + r.height))
    const dx = MARGEM + (a.largura - largura) / 2
    const dy = MARGEM + (a.altura - altura) / 2
    return rects.map((r) => ({ x: r.x + dx, y: r.y + dy, w: r.width, h: r.height, peca: r.data }))
  })
}

// fotos todas do mesmo tamanho: a grade simples, todas em pé ou todas deitadas (o empacotador às
// vezes gira algumas à toa: 4 de 10x15 deitadas no A3 cabem numa coluna, sem girar nenhuma). A
// área já vem com o espaço entre as fotos
function emGrade(pecas, a, espaco) {
  const { w, h } = pecas[0]
  if (!pecas.every((p) => p.w === w && p.h === h)) return null
  let melhor = null
  for (const rot of [false, true]) {
    const [pw, ph] = rot ? [h + espaco, w + espaco] : [w + espaco, h + espaco]
    const colunas = Math.floor(a.largura / pw)
    const cabem = colunas * Math.floor(a.altura / ph)
    if (cabem && (!melhor || cabem > melhor.cabem)) melhor = { rot, pw, ph, colunas, cabem }
  }
  if (!melhor) return null
  const folhas = []
  for (let i = 0; i < pecas.length; i += melhor.cabem) {
    folhas.push(
      pecas.slice(i, i + melhor.cabem).map((p, j) => ({
        x: (j % melhor.colunas) * melhor.pw,
        y: Math.floor(j / melhor.colunas) * melhor.ph,
        width: melhor.pw,
        height: melhor.ph,
        rot: melhor.rot,
        data: p,
      })),
    )
  }
  return { folhas, giradas: melhor.rot ? pecas.length : 0 }
}

// quantas fotos do tamanho cabem numa folha: com o espaço entre elas, ou encostadas, se assim
// couber mais
export const quantasCabem = (t, folha) =>
  cabe(t, folha) ? capacidade({ w: t.largura, h: t.altura }, area(folha), 0) : 0

// as vagas da folha cheia de um tamanho, de cima para baixo e da esquerda para a direita
const vagasDoTamanho = (chave, folha) => {
  const t = tamanhoDe(chave)
  const n = quantasCabem(t, folha)
  if (!n) return []
  const [primeira] = posicionar(
    Array.from({ length: n }, () => ({ w: t.largura, h: t.altura })),
    folha,
  )
  return primeira
    .map(({ x, y, w, h }) => ({ x, y, w, h }))
    .sort((a, b) => Math.round(a.y - b.y) || a.x - b.x)
}

const vagasDoLayout = (layout, folha) =>
  ehGrade(layout) ? vagasDaGrade(layout, folha) : vagasDoTamanho(layout, folha)

// ---- as folhas ----
// o mosaico: a foto deitada na vaga grande e as de pé nas pequenas. Sobrando fotos de um jeito
// só, elas entram giradas na vaga do outro jeito; no fim, com uma ou duas de pé, a grande fica
// vazia em vez de girar uma delas
const emMosaico = (entradas, folha) => {
  const vagas = vagasDoMosaico(folha)
  const ehDeitada = (e) => (e.corte && !e.conter ? deitadaNoCorte(e) : deitada(e.foto))
  const dePe = entradas.filter((e) => !ehDeitada(e))
  const deitadas = entradas.filter(ehDeitada)
  const paginas = []
  do {
    const grande = deitadas.shift() || (dePe.length > 2 ? dePe.shift() : null)
    const pequenas = dePe.splice(0, 2)
    while (pequenas.length < 2 && deitadas.length) pequenas.push(deitadas.shift())
    const daFolha = [grande, ...pequenas]
    paginas.push({
      layout: 'mosaico',
      itens: vagas
        .map((v, j) => [v, daFolha[j]])
        .filter(([, e]) => e)
        .map(([v, e]) => naVaga(e, v, false)),
      vazias: vagas.filter((v, j) => !daFolha[j]).map((v) => ({ ...v })),
    })
  } while (dePe.length || deitadas.length)
  return paginas
}

// as fotos em ordem nas folhas do layout; a última fica com as vagas que sobraram vazias. Sem foto
// nenhuma, uma folha com todas as vagas vazias
export const paginasDoLayout = (layout, entradas, folha) => {
  if (GRADES[layout]?.mosaico) return emMosaico(entradas, folha)
  const vagas = vagasDoLayout(layout, folha)
  if (!vagas.length) return []
  const paginas = []
  let i = 0
  do {
    const daFolha = entradas.slice(i, i + vagas.length)
    paginas.push({
      layout,
      itens: daFolha.map((e, j) => naVaga(e, vagas[j], linhaDo(layout))),
      vazias: vagas.slice(daFolha.length).map((v) => ({ ...v })),
    })
    i += vagas.length
  } while (i < entradas.length)
  return paginas
}

// no layout escolhido (N por folha ou um tamanho), as fotos que são menos que as vagas e dividem as
// vagas certinho se repetem até encher a folha, cada uma junto das cópias dela (1 foto no 6 por
// folha: 6 vezes; 2 fotos: 3 vezes cada; 1 foto 10x15 no A4: 3 vezes); senão, uma vez cada (5
// fotos no 9 por folha: sobram 4 vagas vazias)
const repetirNaFolha = (entradas, layout, folha) => {
  const n = ehGrade(layout) ? GRADES[layout].n : vagasDoTamanho(layout, folha).length
  const k = entradas.length
  if (!n || !k || k >= n || n % k) return entradas
  return entradas.flatMap((e) => Array.from({ length: n / k }, () => e))
}

// as fotos da montagem, uma vez cada, todas no mesmo layout
export const montar = (fotos, layout, folha) =>
  paginasDoLayout(
    layout,
    fotos.map((foto) => ({ foto })),
    folha,
  )

// todas as fotos no layout escolhido para todas, repetidas até encher a folha
export const montarTodas = (fotos, layout, folha) =>
  paginasDoLayout(
    layout,
    repetirNaFolha(
      fotos.map((foto) => ({ foto })),
      layout,
      folha,
    ),
    folha,
  )

// a folha misturada: as fotos, cada uma no tamanho dela, se encaixam de novo; o que não coube vai
// para folhas novas, logo depois
const misturar = (itens, folha) =>
  posicionar(
    itens.map((item) => ({ w: item.w, h: item.h, item })),
    folha,
  ).map((vagas) => ({
    layout: MISTURADA,
    itens: vagas.map(({ x, y, w, h, peca }) => {
      const { item } = peca
      Object.assign(item, { x, y, w, h, linha: true })
      acomodarNaVaga(item)
      return item
    }),
    vazias: [],
  }))

// a folha troca de layout: as fotos dela entram no novo (repetidas até encher a folha), e o que
// não couber vai para folhas novas logo depois. Devolve quantas folhas ela virou
export const trocarLayout = (paginas, i, layout, folha) => {
  const novas = paginasDoLayout(
    layout,
    repetirNaFolha(paginas[i].itens.map(entradaDe), layout, folha),
    folha,
  )
  paginas.splice(i, 1, ...novas)
  return novas.length
}

// a foto troca de tamanho, e a folha dela vira misturada. Devolve a folha onde a foto ficou
export const trocarTamanho = (paginas, i, item, chave, folha) => {
  const t = tamanhoDe(chave)
  // a moldura segue a foto: foto deitada, tamanho deitado
  const [w, h] = deitada(item.foto) ? [t.altura, t.largura] : [t.largura, t.altura]
  Object.assign(item, { w, h, conter: false, corte: null })
  const novas = misturar(paginas[i].itens, folha)
  paginas.splice(i, 1, ...novas)
  return i + novas.findIndex((p) => p.itens.includes(item))
}

// a foto numa vaga vazia da folha
export const colocar = (pagina, vazia, entrada) => {
  pagina.vazias = pagina.vazias.filter((v) => v !== vazia)
  const item = naVaga(entrada, vazia, linhaDo(pagina.layout))
  pagina.itens.push(item)
  return item
}

// mais uma cópia da foto do item: do mesmo jeito dela, na primeira vaga vazia da folha; sem vaga,
// na folha seguinte se for do mesmo layout e tiver vaga, senão numa folha nova logo depois. Na
// misturada, do mesmo tamanho, e a folha se encaixa de novo. Devolve a folha onde a cópia ficou
export const copiar = (paginas, i, item, folha) => {
  const p = paginas[i]
  const entrada = entradaDe(item)
  if (p.layout === MISTURADA) {
    const copia = { ...item, id: novoId(), corte: { ...item.corte } }
    const novas = misturar([...p.itens, copia], folha)
    paginas.splice(i, 1, ...novas)
    return i + novas.findIndex((n) => n.itens.includes(copia))
  }
  for (const j of [i, i + 1]) {
    const q = paginas[j]
    if (q && q.layout === p.layout && q.vazias.length) {
      colocar(q, q.vazias[0], entrada)
      return j
    }
  }
  paginas.splice(i + 1, 0, ...paginasDoLayout(p.layout, [entrada], folha))
  return i + 1
}

// ---- o ajuste no editor ----
// a foto pode ir para a outra vaga? No tamanho, só para uma do mesmo tamanho (em pé ou deitada);
// no N por folha, para qualquer vaga da folha (no mosaico, as três têm o mesmo formato)
export const podeTrocar = (pagina, a, b) => ehGrade(pagina.layout) || mesmaVaga(a, b)

const mesmaVaga = (a, b) =>
  Math.abs(Math.min(a.w, a.h) - Math.min(b.w, b.h)) < 0.01 &&
  Math.abs(Math.max(a.w, a.h) - Math.max(b.w, b.h)) < 0.01

// a foto que veio da vaga "de" gira para casar o recorte com a vaga nova; se nenhum casa, recorta
// de novo no meio. A inteira gira junto quando a vaga nova está no outro sentido (no mosaico)
const acomodar = (item, de) => {
  if (item.conter) {
    if (vagaDeitada(de) !== vagaDeitada(item)) item.rot = item.rot ? 0 : 90
    return
  }
  const r = (item.corte.w * item.foto.largura) / (item.corte.h * item.foto.altura)
  const deitada = item.w / item.h
  const empe = item.h / item.w
  if (Math.abs(r - deitada) < 0.01) item.rot = 0
  else if (Math.abs(r - empe) < 0.01) item.rot = 90
  else item.corte = corteCentral(item.foto, proporcaoDaVaga(item))
}

// troca duas fotos de vaga
export const trocar = (a, b) => {
  for (const k of ['foto', 'corte', 'conter', 'rot']) {
    const v = a[k]
    a[k] = b[k]
    b[k] = v
  }
  acomodar(a, b)
  acomodar(b, a)
}

// a foto vai para uma vaga vazia, e a dela fica vazia
export const mover = (pagina, item, vazia) => {
  const antiga = { x: item.x, y: item.y, w: item.w, h: item.h }
  Object.assign(item, { x: vazia.x, y: vazia.y, w: vazia.w, h: vazia.h })
  pagina.vazias = pagina.vazias.filter((v) => v !== vazia).concat([antiga])
  acomodar(item, antiga)
}

// gira a foto 90° na vaga; a que cobre a vaga é recortada de novo, no meio
export const girar = (item) => {
  item.rot = item.rot ? 0 : 90
  if (!item.conter) item.corte = corteCentral(item.foto, proporcaoDaVaga(item))
}

// a foto inteira na vaga (sobra borda branca) ou preenchendo (recortada no meio)
export const alternarInteira = (item) => {
  item.conter = !item.conter
  item.corte = null
  acomodarNaVaga(item)
}

// tira a foto da folha: a vaga fica vazia (no modo livre, some)
export const tirar = (pagina, item, livre) => {
  pagina.itens = pagina.itens.filter((i) => i !== item)
  if (!livre) pagina.vazias.push({ x: item.x, y: item.y, w: item.w, h: item.h })
}

// modo livre da folha: guarda como ela estava no encaixe, a foto inteira passa a ocupar só o que
// aparece dela, e as vagas somem
export const soltar = (pagina) => {
  pagina.antes = copiarPagina(pagina)
  for (const item of pagina.itens) {
    if (item.conter) Object.assign(item, desenho(item), { conter: false })
  }
  pagina.vazias = []
  pagina.livre = true
}

// uma cópia da folha, para voltar a ela como estava (o Cancelar do editor, o fim do modo livre)
export const copiarPagina = (p) => ({
  ...p,
  itens: p.itens.map((i) => ({ ...i, corte: { ...i.corte } })),
  vazias: p.vazias.map((v) => ({ ...v })),
  antes: p.antes ? copiarPagina(p.antes) : null,
})
export const copiarPaginas = (paginas) => paginas.map(copiarPagina)

// ---- guardar e voltar (o rascunho do pedido) ----
// a versão do estado guardado: o servidor guarda a montagem com ela, e o balcão só reabre a que
// conhece (TASK-330). Mudou o formato do estado ou das folhas guardadas, aumente
export const VERSAO_ESTADO = 1

// as folhas em dados simples: a foto vai pela chave dela
const guardarPagina = (p) => ({
  layout: p.layout,
  itens: p.itens.map(({ foto, x, y, w, h, rot, corte, conter, linha }) => ({
    foto: foto.id,
    x,
    y,
    w,
    h,
    rot,
    corte: { ...corte },
    conter,
    linha,
  })),
  vazias: p.vazias.map((v) => ({ ...v })),
  livre: !!p.livre,
  antes: p.antes ? guardarPagina(p.antes) : null,
})
export const guardarPaginas = (paginas) => paginas.map(guardarPagina)

// as folhas guardadas de volta, com as fotos pela chave; a foto que não está mais some da folha
const restaurarPagina = (p, fotoDaChave) => ({
  layout: p.layout,
  itens: p.itens
    .filter((i) => fotoDaChave(i.foto))
    .map((i) => ({ ...i, id: novoId(), foto: fotoDaChave(i.foto), corte: { ...i.corte } })),
  vazias: p.vazias.map((v) => ({ ...v })),
  livre: !!p.livre,
  antes: p.antes ? restaurarPagina(p.antes, fotoDaChave) : null,
})
export const restaurarPaginas = (guardadas, fotoDaChave) =>
  guardadas.map((p) => restaurarPagina(p, fotoDaChave))
