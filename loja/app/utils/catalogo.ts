// O setor de cópias como a API manda (GET v1/atendimento/publico/setor/{setor}) e as contas
// que a tela faz em cima do catálogo de papéis. O preço do pedido é sempre do servidor
// (orçamento): aqui só o que aparece em cada escolha antes da conta.

export type Tamanho = 'A4' | 'A3'
export type TipoPapel = 'sulfite' | 'cartao' | 'foto'

export interface Kit {
  folhas: number
  preco: number | null
}

export interface Papel {
  papel: string
  descricao: string
  tamanho: Tamanho
  frenteverso: boolean
  foto: boolean
  temcor: boolean
  encadernacaofolhas: number | null
  encadernacao: Kit[]
  plastificacao: number | null
  preco: { pb?: number | null, cor?: number | null, unico?: number | null }
}

export interface SetorCopias {
  codsetor: number
  setor: string
  unidade: string
  latitude: number | null
  longitude: number | null
  endereco: string | null
  numero: string | null
  cep: string | null
  cidade: string | null
  uf: string | null
  raio: number
  rapidopaginas: number
  faixas: { B: number, C: number }
  tamanhomaximo: number
  plastificacaob: number
  presenca: string | null
  papeis: Papel[]
}

export const MEDIDAS: Record<Tamanho, string> = {
  A4: '21 × 29,7 cm',
  A3: '29,7 × 42 cm'
}

export const TIPOS: { tipo: TipoPapel, nome: string, icone: string }[] = [
  { tipo: 'sulfite', nome: 'Sulfite', icone: 'i-copias-sulfite' },
  { tipo: 'cartao', nome: 'Cartão', icone: 'i-copias-cartao' },
  { tipo: 'foto', nome: 'Fotográfico', icone: 'i-copias-fotografico' }
]

// o tipo sai do fim da chave: a4-foto, a3-cartao, a4
export function tipoDoPapel(chave: string): TipoPapel {
  if (chave.endsWith('-foto')) return 'foto'
  if (chave.endsWith('-cartao')) return 'cartao'
  return 'sulfite'
}

export function acharPapel(setor: SetorCopias, chave: string | null): Papel | undefined {
  return chave ? setor.papeis.find(p => p.papel === chave) : undefined
}

export function papelDe(setor: SetorCopias, tamanho: Tamanho | null, tipo: TipoPapel | null): Papel | undefined {
  if (!tamanho || !tipo) return undefined
  return setor.papeis.find(p => p.tamanho === tamanho && tipoDoPapel(p.papel) === tipo)
}

// os tamanhos na ordem do catálogo (hoje A4, A3)
export function tamanhosDoSetor(setor: SetorCopias): Tamanho[] {
  return [...new Set(setor.papeis.map(p => p.tamanho))]
}

// os tipos que existem no catálogo, sempre na ordem sulfite, cartão, fotográfico
export function tiposDoSetor(setor: SetorCopias): TipoPapel[] {
  const tem = new Set(setor.papeis.map(p => tipoDoPapel(p.papel)))
  return TIPOS.map(t => t.tipo).filter(t => tem.has(t))
}

// a encadernação e a plastificação são do tamanho: o catálogo manda as mesmas em todos os
// papéis dele
export function papelDoTamanho(setor: SetorCopias, tamanho: Tamanho | null): Papel | undefined {
  return tamanho ? setor.papeis.find(p => p.tamanho === tamanho) : undefined
}

// o menor preço do papel (o preto e branco, ou o único): é o "a partir de"
export function menorPreco(papel: Papel): number | null {
  const valores = [papel.preco.pb, papel.preco.unico].filter((v): v is number => typeof v === 'number')
  return valores.length ? Math.min(...valores) : null
}

// o kit é o primeiro que encaderna as folhas da cópia
export function kitDasFolhas(papel: Papel, folhas: number): Kit | undefined {
  return papel.encadernacao.find(k => k.folhas >= folhas)
}

export function folhasPorCopia(paginas: number, frenteverso: boolean | null): number {
  return frenteverso ? Math.ceil(paginas / 2) : paginas
}
