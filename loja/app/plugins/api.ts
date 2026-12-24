// O $fetch da API do Laravel, com o endereço do runtimeConfig (NUXT_PUBLIC_API_URL).
// timeout: sem ele, uma conexão morta pendura a chamada por minutos. Accept: sem ele, o erro do
// GET volta como página HTML do Laravel (e o login vencido, como redirecionamento para o login),
// e a tela não lê a mensagem. retry: o $fetch repete o GET que falha, e aí o "Sem conexão" leva o
// dobro do tempo e cada recusa por excesso (429) vira dois pedidos.
export default defineNuxtPlugin(() => {
  const config = useRuntimeConfig()

  const api = $fetch.create({
    baseURL: config.public.apiUrl,
    timeout: 15000,
    retry: 0,
    headers: { Accept: 'application/json' }
  })

  return {
    provide: {
      api
    }
  }
})
