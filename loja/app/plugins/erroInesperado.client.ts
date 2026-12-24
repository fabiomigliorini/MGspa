// O erro de programa que ninguém tratou não pode deixar o cliente olhando para uma tela parada:
// avisa e sugere recarregar.
export default defineNuxtPlugin((nuxtApp) => {
  const toast = useToast()
  const avisar = () => {
    toast.add({ title: 'Erro inesperado. Se persistir, recarregue a página.', color: 'error' })
  }

  nuxtApp.hook('vue:error', avisar)
  window.addEventListener('unhandledrejection', avisar)
})
