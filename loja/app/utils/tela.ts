// a altura da prévia nas etapas: grande o bastante para conferir sem empurrar as opções para
// longe; no resumo, menor, para a lista inteira caber rolando
export function alturaPrevia(resumo = false): number {
  const tela = window.innerHeight
  return resumo
    ? Math.round(Math.max(140, Math.min(220, tela * 0.22)))
    : Math.round(Math.max(180, Math.min(360, tela * 0.32)))
}
