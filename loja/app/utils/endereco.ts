// O endereço da filial do setor, como a API manda junto do setor e do atendimento.
interface Endereco {
  endereco: string | null
  numero: string | null
  cep: string | null
  cidade: string | null
  uf: string | null
}

// "Rua das Nogueiras, 480 · Sinop/MT": o pedaço vazio some junto com o separador dele
export function formataEndereco(e: Endereco): string {
  const rua = [e.endereco, e.numero].filter(Boolean).join(', ')
  const cidade = [e.cidade, e.uf].filter(Boolean).join('/')
  return [rua, cidade].filter(Boolean).join(' · ')
}

// No iPhone, o Mapas da Apple (o app de mapa dele); nos outros, o Google Maps, que no Android
// abre o app. Sem a rua, não tem o que procurar.
export function linkDoMapa(e: Endereco): string | null {
  if (!e.endereco) return null
  const busca = encodeURIComponent([e.endereco, e.numero, e.cidade, e.cep].filter(Boolean).join(','))
  return /iPhone|iPad|iPod/.test(navigator.userAgent)
    ? `https://maps.apple.com/?q=${busca}`
    : `https://www.google.com/maps/search/?api=1&query=${busca}`
}
