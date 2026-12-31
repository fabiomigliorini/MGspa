/**
 * Baixa um arquivo protegido por Bearer e retorna uma blob URL pronta para uso
 * em iframe :src, <q-img :src>, window.open, <a :href>, etc.
 *
 * @param {Object} api - instância axios autenticada do app
 * @param {string} url - rota relativa do arquivo
 * @param {string|null} mimeType - mime type do blob (ex: 'application/pdf', 'application/xml');
 *   null usa o Content-Type devolvido pela API (curinga tipo 'image/*' o navegador nao exibe, baixa)
 * @param {Object} [params] - query params
 * @param {Object} [config] - opções do pedido (ex: { skipLogin: true })
 * @returns {Promise<string>} blob URL — chamar URL.revokeObjectURL(...) quando não precisar mais
 */
export async function blobUrlFromApi(api, url, mimeType, params = {}, config = {}) {
  const { data } = await api.get(url, {
    params,
    responseType: 'blob',
    skipLoading: true,
    ...config,
  })
  return URL.createObjectURL(new Blob([data], { type: mimeType ?? data.type }))
}
