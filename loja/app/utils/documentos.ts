// CPF/CNPJ e celular como o cliente digita.

// (66) 99999-9999 enquanto digita
export function mascaraCelular(texto: string): string {
  const d = texto.replace(/\D/g, '').slice(0, 11)
  if (d.length <= 2) return d.length ? `(${d}` : ''
  if (d.length <= 6) return `(${d.slice(0, 2)}) ${d.slice(2)}`
  if (d.length <= 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`
  return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`
}

export function digitos(texto: string): string {
  return texto.replace(/\D/g, '')
}

// o CNPJ alfanumérico tem letras: conta letras e números; o dígito quem confere é o servidor
export function documentoValido(texto: string): boolean {
  const limpo = texto.replace(/[^0-9a-z]/gi, '')
  return !limpo || limpo.length === 11 || limpo.length === 14
}
