// Montagem de fotos para imprimir (TASK-324): as contas da folha, sem Vue nem tela. Tudo em
// milímetros, com a folha em pé. A foto entra pela largura e altura dela em pixels e pelo recorte
// normalizado (x, y, w, h de 0 a 1 sobre a foto inteira).
//
// Cada foto escolhe:
// - um tamanho padrão (10x15, 13x18…): recortada na proporção do tamanho, e os tamanhos padrão se
//   misturam nas mesmas folhas, no encaixe que gastar menos folhas;
// - N por folha: a folha vira uma grade de N vagas iguais, a foto inteira (sobra borda branca) ou
//   preenchendo a vaga (recortada). Cada N tem as suas folhas; a última fica com as vagas vazias.
//
// O resultado são as páginas: { grade, itens, vazias }, onde cada item é uma foto numa vaga
// { foto, x, y, w, h, rot, corte, conter, linha }: a vaga (x, y, w, h), a foto girada 90° ou não
// (rot), o recorte, se cabe inteira na vaga (conter) e se leva a linha de corte (linha).
import { MaxRectsPacker } from 'maxrects-packer'

export const FOLHAS = {
  A4: { tamanho: 'A4', largura: 210, altura: 297 },
  A3: { tamanho: 'A3', largura: 297, altura: 420 },
}

// a borda que a copiadora não imprime
export const MARGEM = 5
// o espaço entre as vagas do N por folha (as do tamanho padrão encostam, com a linha de corte)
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

export const POR_FOLHA = [1, 2, 4, 6, 9]
// colunas × linhas de cada N, com a folha em pé
const GRADES = { 1: [1, 1], 2: [1, 2], 4: [2, 2], 6: [2, 3], 9: [3, 3] }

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

// as vagas do N por folha, da esquerda para a direita e de cima para baixo
export const vagasDaGrade = (n, folha) => {
  const [colunas, linhas] = GRADES[n]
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

// a proporção (largura ÷ altura) que o recorte da foto precisa ter; null = inteira, sem recorte.
// "girada" é a moldura girada na tela de corte: no tamanho padrão, a foto deitada (15x10); no N
// por folha, a foto entra na vaga girada 90°
export const proporcaoDoCorte = (foto, folha) => {
  if (foto.modo === 'tamanho') {
    const t = tamanhoDe(foto.tamanho)
    return foto.girada ? t.altura / t.largura : t.largura / t.altura
  }
  if (!foto.preencher) return null
  const v = vagasDaGrade(foto.porFolha, folha)[0]
  return foto.girada ? v.h / v.w : v.w / v.h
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

// a resolução que a foto teria com a escolha, antes de montar: para avisar na hora de escolher
export const dpiDaEscolha = (foto, escolha, folha) => {
  let vaga
  if (escolha.modo === 'tamanho') {
    // a moldura segue a foto: foto deitada, tamanho deitado
    const t = tamanhoDe(escolha.tamanho)
    vaga = deitada(foto) ? { w: t.altura, h: t.largura } : { w: t.largura, h: t.altura }
  } else {
    vaga = vagasDaGrade(escolha.porFolha, folha)[0]
  }
  const conter = escolha.modo === 'grade' && !escolha.preencher
  return dpi({
    foto,
    x: 0,
    y: 0,
    w: vaga.w,
    h: vaga.h,
    rot: 0,
    corte: corteCentral(foto, conter ? null : vaga.w / vaga.h),
    conter,
  })
}

export const deitada = (foto) => foto.largura > foto.altura

const novoId = (() => {
  let n = 0
  return () => ++n
})()

// a foto na vaga: o recorte vem da foto; a girada do N por folha entra a 90°
const itemNaVaga = (foto, vaga, rot, linha) => ({
  id: novoId(),
  foto,
  x: vaga.x,
  y: vaga.y,
  w: vaga.w,
  h: vaga.h,
  rot,
  corte: { ...foto.corte },
  conter: foto.modo === 'grade' && !foto.preencher,
  linha,
})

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

const candidatosDe = (pecas, a) => {
  const candidatos = [0, 1, 2].map((logic) => {
    const empacotador = new MaxRectsPacker(a.largura, a.altura, 0, {
      smart: false,
      pot: false,
      square: false,
      allowRotation: true,
      border: 0,
      logic,
    })
    empacotador.addArray(pecas.map((p) => ({ width: p.w, height: p.h, data: p })))
    const folhas = empacotador.bins.map((b) => b.rects.map((r) => ({ ...r })))
    return { folhas, giradas: folhas.flat().filter((r) => r.rot).length }
  })
  return [...candidatos, emGrade(pecas, a)].filter(Boolean)
}

const empacotar = (pecas, a) => melhorDe(candidatosDe(pecas, a))

// quantas peças iguais cabem numa folha: empacota mais do que a área comporta e conta a folha
// mais cheia de todos os jeitos (o escolhido desempata pela foto menos girada e pode encher menos)
const capacidade = (peca, a) => {
  const n = Math.min(200, 2 * Math.floor((a.largura * a.altura) / (peca.w * peca.h)) + 1)
  const pecas = Array(n).fill(peca)
  return Math.max(...candidatosDe(pecas, a).flatMap((c) => c.folhas.map((f) => f.length)))
}

// os iguais primeiro: cada tamanho enche as folhas dele, e só as sobras de todos se misturam
// (misturando tudo de uma vez, o empacotador espalha as peças e gasta uma folha a mais: 5 de
// 9,5x12 e 2 de 10x15 cabem em duas folhas, 4 numa e as outras 3 na outra)
const porGrupos = (pecas, a) => {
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
    const cabem = capacidade(grupo[0], a)
    const cheias = Math.floor(grupo.length / cabem)
    for (let i = 0; i < cheias; i++) {
      folhas.push(...empacotar(grupo.slice(i * cabem, (i + 1) * cabem), a).folhas)
    }
    sobras.push(...grupo.slice(cheias * cabem))
  }
  if (sobras.length) folhas.push(...empacotar(sobras, a).folhas)
  return { folhas, giradas: folhas.flat().filter((r) => r.rot).length }
}

// os tamanhos padrão (e os personalizados) misturados nas mesmas folhas
const encaixar = (pecas, folha) => {
  const a = area(folha)
  const melhor = melhorDe([empacotar(pecas, a), porGrupos(pecas, a)])
  return melhor.folhas.map((rects) => {
    // o bloco das fotos no meio da folha: a margem fica igual dos dois lados
    const largura = Math.max(...rects.map((r) => r.x + r.width))
    const altura = Math.max(...rects.map((r) => r.y + r.height))
    const dx = MARGEM + (a.largura - largura) / 2
    const dy = MARGEM + (a.altura - altura) / 2
    const itens = rects.map((r) =>
      itemNaVaga(
        r.data.foto,
        { x: r.x + dx, y: r.y + dy, w: r.width, h: r.height },
        r.rot ? 90 : 0,
        true,
      ),
    )
    return { grade: null, itens, vazias: [] }
  })
}

// fotos todas do mesmo tamanho: a grade simples, todas em pé ou todas deitadas (o empacotador às
// vezes gira algumas à toa: 4 de 10x15 deitadas no A3 cabem numa coluna, sem girar nenhuma)
function emGrade(pecas, a) {
  const { w, h } = pecas[0]
  if (!pecas.every((p) => p.w === w && p.h === h)) return null
  let melhor = null
  for (const rot of [false, true]) {
    const [pw, ph] = rot ? [h, w] : [w, h]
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

// as páginas da montagem: primeiro os tamanhos padrão, depois cada N por folha
export const montar = (fotos, folha) => {
  const paginas = []
  const pecas = []
  for (const foto of fotos.filter((f) => f.modo === 'tamanho')) {
    const t = tamanhoDe(foto.tamanho)
    const [w, h] = foto.girada ? [t.altura, t.largura] : [t.largura, t.altura]
    for (let c = 0; c < foto.copias; c++) pecas.push({ w, h, foto })
  }
  if (pecas.length) paginas.push(...encaixar(pecas, folha))

  for (const n of POR_FOLHA) {
    const fila = fotos
      .filter((f) => f.modo === 'grade' && f.porFolha === n)
      .flatMap((f) => Array(f.copias).fill(f))
    if (!fila.length) continue
    const vagas = vagasDaGrade(n, folha)
    for (let i = 0; i < fila.length; i += n) {
      const daFolha = fila.slice(i, i + n)
      paginas.push({
        grade: n,
        itens: daFolha.map((f, j) => itemNaVaga(f, vagas[j], f.girada ? 90 : 0, false)),
        vazias: vagas.slice(daFolha.length).map((v) => ({ ...v })),
      })
    }
  }
  return paginas
}

// quantas fotos do tamanho padrão cabem numa folha
export const quantasCabem = (t, folha) =>
  cabe(t, folha) ? capacidade({ w: t.largura, h: t.altura }, area(folha)) : 0

// a vaga é do mesmo tamanho (em pé ou deitada)?
export const mesmaVaga = (a, b) =>
  Math.abs(Math.min(a.w, a.h) - Math.min(b.w, b.h)) < 0.01 &&
  Math.abs(Math.max(a.w, a.h) - Math.max(b.w, b.h)) < 0.01

// a foto que mudou de vaga gira para casar o recorte com a vaga nova; se nenhum casa, recorta
// de novo no meio
const acomodar = (item) => {
  if (item.conter) return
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
  acomodar(a)
  acomodar(b)
}

// a foto vai para uma vaga vazia, e a dela fica vazia
export const mover = (pagina, item, vazia) => {
  const antiga = { x: item.x, y: item.y, w: item.w, h: item.h }
  Object.assign(item, { x: vazia.x, y: vazia.y, w: vazia.w, h: vazia.h })
  pagina.vazias = pagina.vazias.filter((v) => v !== vazia).concat([antiga])
  acomodar(item)
}

// gira a foto 90° na vaga; a que cobre a vaga é recortada de novo, no meio
export const girar = (item) => {
  item.rot = item.rot ? 0 : 90
  if (!item.conter) item.corte = corteCentral(item.foto, proporcaoDaVaga(item))
}

// tira a foto da folha: a vaga fica vazia (no modo livre, some)
export const tirar = (pagina, item, livre) => {
  pagina.itens = pagina.itens.filter((i) => i !== item)
  if (!livre) pagina.vazias.push({ x: item.x, y: item.y, w: item.w, h: item.h })
}

// modo livre: a foto inteira passa a ocupar só o que aparece dela, e as vagas somem
export const soltar = (paginas) => {
  for (const p of paginas) {
    for (const item of p.itens) {
      if (item.conter) Object.assign(item, desenho(item), { conter: false })
    }
    p.vazias = []
  }
}
