// Guarda o aviso do Chrome de que dá para instalar o app (TASK-382) e segura a faixa dele, para não
// aparecerem as duas: quem convida é o cartão da loja (InstalarApp). Instalado, o aviso sai.
import type { AvisoInstalar } from '~/composables/useInstalarApp'

export default defineNuxtPlugin(() => {
  const { aviso } = useInstalarApp()

  window.addEventListener('beforeinstallprompt', (evento) => {
    evento.preventDefault()
    aviso.value = evento as AvisoInstalar
  })

  window.addEventListener('appinstalled', () => {
    aviso.value = null
  })
})
