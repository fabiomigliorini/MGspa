// Mensagem de erro de uma resposta da API: todos os erros de validação, um por linha
// (TASK-383), senão a mensagem geral, senão o fallback.
export function extrairErro(error, fallback = 'Ocorreu um erro') {
  const data = error?.response?.data
  if (!data) return error?.message || fallback
  if (data.errors) {
    const mensagens = [...new Set(Object.values(data.errors).flat().filter(Boolean))]
    if (mensagens.length) return mensagens.join('\n')
  }
  // os controllers do RH respondem { erro: '...' } em 422; fora dele há `erro` booleano
  if (typeof data.erro === 'string') return data.erro
  return data.message || data.mensagem || fallback
}
