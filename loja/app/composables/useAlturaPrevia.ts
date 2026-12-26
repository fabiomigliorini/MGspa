// a altura da prévia nas etapas: grande o bastante para conferir sem empurrar as opções para
// longe; no resumo, menor, para a lista inteira caber rolando. Acompanha a tela: girar o celular
// muda a altura
export function useAlturaPrevia(resumo = false) {
  const { height } = useWindowSize()
  return computed(() => resumo
    ? Math.round(Math.max(140, Math.min(220, height.value * 0.22)))
    : Math.round(Math.max(180, Math.min(360, height.value * 0.32))))
}
