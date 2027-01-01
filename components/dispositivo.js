import { Platform } from 'quasar'

// O que o navegador sabe de si para o cadastro do perfil (tbldispositivoperfil): a localização,
// obrigatória, e a plataforma. Usado pelo PDV do negocios e pelo aparelho do pátio do agro
// (TASK-197, TASK-383).

// Localizacao (obrigatoria): vale a posicao de ate' 1 min, nunca mais velha. Cada tentativa
// espera o navegador por 10 s; a resposta que chegar depois fica guardada so' em memoria e serve
// para a proxima tentativa enquanto tiver ate' 1 min (TASK-197)
const IDADE_POSICAO = 60 * 1000
const ESPERA_POSICAO = 10 * 1000
let posicao = null
let pedido = null

// pedido sem timeout: quem desiste e' o localizar(), e a resposta atrasada nao se perde. Um
// pedido por vez: a janela ao abrir e a sincronizacao que abre sozinha pedem juntas
const pedirPosicao = () => {
  if (!pedido) {
    pedido = new Promise((resolve, reject) => {
      navigator.geolocation.getCurrentPosition(
        (p) => {
          posicao = p
          resolve(p)
        },
        reject,
        { maximumAge: IDADE_POSICAO },
      )
    }).finally(() => (pedido = null))
  }
  return pedido
}

const posicaoRecente = () => posicao && Date.now() - posicao.timestamp <= IDADE_POSICAO

// desiste em 10 s ou quando a sincronizacao e' cancelada (signal)
export const localizar = async (signal) => {
  if (posicaoRecente()) {
    return posicao
  }
  let espera
  try {
    return await Promise.race([
      pedirPosicao(),
      new Promise((_, reject) => {
        espera = setTimeout(
          () => reject(new Error('o navegador não respondeu em 10 segundos')),
          ESPERA_POSICAO,
        )
        signal?.addEventListener('abort', () => reject(signal.reason), { once: true })
      }),
    ])
  } finally {
    clearTimeout(espera)
  }
}

// plataforma, navegador e versão, como o cadastro de dispositivo guarda
export const dadosDoNavegador = () => {
  const plat = Platform.is
  return {
    plataforma: plat.platform,
    navegador: plat.name,
    versaonavegador: plat.version,
    desktop: plat.desktop ? 1 : 0,
  }
}
