import { Notify } from 'quasar'

// Erro de Vue que ninguém tratou (a tela quebrou): avisa a pessoa em vez de deixar a tela
// parada sem explicação (TASK-383). Instalado pelo boot/errorHandler.js de cada app.
export function instalarErrorHandler(app) {
  app.config.errorHandler = (err, _instance, info) => {
    console.error('Erro Vue não tratado:', err, info)
    Notify.create({
      type: 'negative',
      message: 'Erro inesperado. Se persistir, recarregue a página.',
      timeout: 5000,
    })
  }
}
