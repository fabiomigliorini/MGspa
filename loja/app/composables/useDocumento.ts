// O documento da página de assinar, pelo token do link, sem login: abre, pede o desafio da
// selfie e grava a assinatura. O que o servidor devolve depois de assinar já é o documento novo.
export function useDocumento(token: string) {
  const { $api } = useNuxtApp()
  const config = useRuntimeConfig()
  const url = `v1/documento/publico/${token}`

  const { data, error, refresh } = useApi<{ data: DocumentoPublico }>(url)

  const documento = computed(() => data.value?.data ?? null)
  const naoEncontrado = computed(() => error.value?.statusCode === 404)

  async function pedirSelfie(): Promise<DesafioSelfie> {
    const { data: desafio } = await $api<{ data: DesafioSelfie }>(`${url}/selfie`, { method: 'POST' })
    return desafio
  }

  async function assinar(assinatura: string, codigo: string): Promise<void> {
    data.value = await $api<{ data: DocumentoPublico }>(`${url}/assinatura`, {
      method: 'POST',
      body: { assinatura, codigo }
    })
  }

  // o PDF assinado abre direto pelo endereço: o token do link é a senha
  const urlPdf = `${config.public.apiUrl}${url}/pdf`

  // o PDF que a pessoa assina, no documento que é um PDF (o espelho do ponto)
  const urlOriginal = `${config.public.apiUrl}${url}/original`

  return { documento, naoEncontrado, error, refresh, pedirSelfie, assinar, urlPdf, urlOriginal }
}
