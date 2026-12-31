import { Notify } from 'quasar'
import { extrairErro } from './extrairErro'

// Avisos dos apps (TASK-383): verde deu certo, laranja atenção, vermelho erro.

export function notifySuccess(message) {
  Notify.create({
    color: 'green-5',
    textColor: 'white',
    icon: 'done',
    message,
  })
}

export function notifyWarning(message) {
  Notify.create({
    color: 'orange-5',
    textColor: 'white',
    icon: 'warning',
    message,
  })
}

const ESCAPE = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }
const escapar = (texto) => String(texto).replace(/[&<>"']/g, (c) => ESCAPE[c])

// Recebe o erro do axios (ou o texto pronto). Com vários erros de validação, mostra um por
// linha: o texto vem do servidor, então cada linha é escapada antes de virar html. `opcoes` vai
// junto para o Notify (o PDV deixa o aviso na tela até fechar: timeout 0 e o X).
export function notifyError(error, fallback = 'Ocorreu um erro', opcoes = {}) {
  const message = typeof error === 'string' ? error : extrairErro(error, fallback)
  const linhas = String(message).split('\n')
  Notify.create({
    color: 'red-5',
    textColor: 'white',
    icon: 'error',
    ...opcoes,
    ...(linhas.length > 1
      ? { html: true, multiLine: true, message: linhas.map(escapar).join('<br>') }
      : { message }),
  })
}
