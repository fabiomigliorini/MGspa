// O texto que a tela mostra de um erro da API: o primeiro erro de validação, senão a mensagem
// do servidor, senão o texto padrão da tela (sem resposta: sem conexão, tempo esgotado). O erro
// do servidor (500 em diante) fica no texto padrão: a mensagem dele é técnica ("Server Error").
interface Resposta {
  message?: string
  errors?: Record<string, string[]>
}

export function mensagemErro(erro: unknown, padrao: string): string {
  const e = erro as { data?: Resposta, status?: number, statusCode?: number } | null
  if ((e?.status ?? e?.statusCode ?? 0) >= 500) return padrao
  const resposta = e?.data
  if (!resposta || typeof resposta !== 'object') return padrao
  const primeiro = Object.values(resposta.errors ?? {})[0]?.[0]
  return primeiro || resposta.message || padrao
}
