// Formatação para a tela: #00000123 e 24/12/2026 13:45.

export function formataCodigo(codigo: number | null | undefined, digitos = 8): string {
  return '#' + String(codigo ?? '').padStart(digitos, '0')
}

// 'YYYY-MM-DD HH:mm:ss', no horário local, como a API manda. Lido como texto, sem Date:
// assim o fuso do aparelho não mexe na hora.
export function formataTimestamp(texto: string | null | undefined): string {
  const partes = texto?.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/)
  if (!partes) return ''
  const [, ano, mes, dia, hora, minuto] = partes
  return `${dia}/${mes}/${ano} ${hora}:${minuto}`
}

// só o dia, do mesmo texto: 24/12/2026
export function formataData(texto: string | null | undefined): string {
  return formataTimestamp(texto).slice(0, 10)
}

export function formataDistancia(metros: number): string {
  return metros < 1000
    ? `${metros} m`
    : `${(metros / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} km`
}

// R$ 1.234,50; sem valor, "R$ —"
export function formataMoeda(valor: number | null | undefined): string {
  if (typeof valor !== 'number' || !Number.isFinite(valor)) return 'R$ —'
  return 'R$ ' + valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

// "1 página", "3 páginas"
export function plural(n: number, singular: string, varios: string): string {
  return `${n} ${n === 1 ? singular : varios}`
}

// "a cor e os lados"; "o tamanho, o papel e a cor"
export function juntaLista(partes: string[]): string {
  if (partes.length < 2) return partes.join('')
  return partes.slice(0, -1).join(', ') + ' e ' + partes[partes.length - 1]
}

// a hora local de um horário em segundos (o da prova de presença): 14:05
export function formataHora(segundos: number): string {
  const d = new Date(segundos * 1000)
  return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0')
}
