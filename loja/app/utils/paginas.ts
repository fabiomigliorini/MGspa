// "Quais páginas vai imprimir?": o texto do cliente (10-20, 30-35) vira a lista de páginas.
// É a mesma leitura do servidor: "a", meia-risca e traço com espaços viram traço; vírgula,
// ponto e vírgula e espaço separam os trechos.

export type LeituraPaginas = { paginas: number[], erro?: undefined } | { paginas?: undefined, erro: string }

export function lerPaginas(texto: string, total: number): LeituraPaginas {
  const trechos = texto
    .toLowerCase()
    .replace(/\s*(?:–|-|\ba\b)\s*/g, '-')
    .split(/[\s,;]+/)
    .filter(Boolean)
  if (!trechos.length) return { erro: 'Informe as páginas, como 10-20, 30-35' }

  const paginas = new Set<number>()
  for (const trecho of trechos) {
    const partes = trecho.match(/^(\d+)(?:-(\d+))?$/)
    if (!partes) return { erro: `Não entendi "${trecho}": use números e traço, como 10-20, 30-35` }
    const de = Number(partes[1])
    const ate = partes[2] === undefined ? de : Number(partes[2])
    if (de < 1) return { erro: 'A primeira página é a 1' }
    if (ate < de) return { erro: `${trecho}: o intervalo vai da menor para a maior` }
    if (ate > total) return { erro: `O arquivo tem ${plural(total, 'página', 'páginas')}` }
    for (let p = de; p <= ate; p++) paginas.add(p)
  }
  return { paginas: [...paginas].sort((a, b) => a - b) }
}

// [10, 11, 12, 30] → "10-12, 30"
export function escreverPaginas(paginas: number[]): string {
  const ordem = [...new Set(paginas)].sort((a, b) => a - b)
  const trechos: string[] = []
  for (let i = 0; i < ordem.length; i++) {
    const de = ordem[i]!
    let ate = de
    while (ordem[i + 1] === ate + 1) ate = ordem[++i]!
    trechos.push(de === ate ? String(de) : `${de}-${ate}`)
  }
  return trechos.join(', ')
}
