// As páginas que o cliente escolhe de um PDF (TASK-324): "10-20, 30-35" vira a lista das
// páginas, e o PDF é cortado no próprio celular, para chegar no balcão só com elas. O pdf-lib
// só carrega quando alguém corta: a página do setor abre leve.

// lê a escolha: números e intervalos ("10-20" ou "10 a 20") separados por vírgula, ponto e
// vírgula ou espaço. Devolve as páginas em ordem, sem repetir, ou o motivo da recusa.
export const lerPaginas = (texto, total) => {
  const partes = String(texto || '')
    .replace(/\s*(-|–|\ba\b)\s*/gi, '-')
    .split(/[,;\s]+/)
    .filter(Boolean)
  if (!partes.length) return { erro: 'Informe as páginas, como 10-20, 30-35' }
  const paginas = new Set()
  for (const parte of partes) {
    const m = parte.match(/^(\d+)(?:-(\d+))?$/)
    if (!m) return { erro: `Não entendi "${parte}": use números e traço, como 10-20, 30-35` }
    const de = parseInt(m[1])
    const ate = m[2] ? parseInt(m[2]) : de
    if (de < 1) return { erro: 'A primeira página é a 1' }
    if (de > ate) return { erro: `${parte}: o intervalo vai da menor para a maior` }
    if (ate > total) return { erro: `O arquivo tem ${total} ${total == 1 ? 'página' : 'páginas'}` }
    for (let p = de; p <= ate; p++) paginas.add(p)
  }
  return { paginas: [...paginas].sort((a, b) => a - b) }
}

// a escolha escrita de volta, curta: [10, 11, 12, 30] → "10-12, 30"
export const escreverPaginas = (paginas) => {
  const trechos = []
  for (const p of paginas) {
    const ultimo = trechos[trechos.length - 1]
    if (ultimo && p === ultimo[1] + 1) ultimo[1] = p
    else trechos.push([p, p])
  }
  return trechos.map(([de, ate]) => (de === ate ? `${de}` : `${de}-${ate}`)).join(', ')
}

// o PDF só com as páginas escolhidas, com o nome dizendo quais são
export const cortarPdf = async (arquivo, paginas) => {
  const { PDFDocument } = await import('pdf-lib')
  const origem = await PDFDocument.load(await arquivo.arrayBuffer(), { ignoreEncryption: true })
  if (origem.isEncrypted) {
    const erro = new Error(
      'Este PDF é protegido e não dá para separar as páginas. Escolha Todas ou mande um PDF sem proteção.',
    )
    erro.aviso = true
    throw erro
  }
  const destino = await PDFDocument.create()
  const copiadas = await destino.copyPages(
    origem,
    paginas.map((p) => p - 1),
  )
  copiadas.forEach((p) => destino.addPage(p))
  const bytes = await destino.save()
  const base = arquivo.name.replace(/\.pdf$/i, '')
  return new File([bytes], `${base} (p. ${escreverPaginas(paginas)}).pdf`, {
    type: 'application/pdf',
  })
}
