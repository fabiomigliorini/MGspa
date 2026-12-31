// Seta de voltar (TASK-383): volta pela navegação de dentro do app. Sem página anterior do
// app (link direto, aba nova por Ctrl+clique), vai para o destino padrão da tela, no lugar da
// página atual. `history.state.back` é preenchido pelo vue-router só em navegação interna; o
// `window.history.length` contava também as páginas de fora do app.
export function goBack(router, destino = '/') {
  if (router.options.history.state?.back) {
    router.back()
  } else {
    router.replace(destino || '/')
  }
}

// Clique na seta que também é link (`:to` com o destino padrão): Ctrl, Shift, botão do meio
// e afins seguem abrindo o destino em outra aba; o clique comum volta pelo histórico.
export function cliqueVoltar(e, router, destino) {
  if (e?.metaKey || e?.altKey || e?.ctrlKey || e?.shiftKey || (e?.button ?? 0) !== 0) return
  e?.preventDefault()
  goBack(router, destino)
}
