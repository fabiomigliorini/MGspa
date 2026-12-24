// JSON com as chaves dos objetos em ordem: o mesmo dado escrito sempre do mesmo jeito, para
// comparar (o jsonb do servidor devolve as chaves em outra ordem).
export function textoEstavel(valor: unknown): string {
  return JSON.stringify(valor, (_, v) =>
    v && typeof v === 'object' && !Array.isArray(v)
      ? Object.fromEntries(Object.keys(v).sort().map(k => [k, v[k]]))
      : v
  )
}
