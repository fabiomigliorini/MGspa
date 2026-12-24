// O atendimento como a API manda (GET v1/atendimento/publico/atendimento/{token}): a vez na fila e
// o pedido do cliente, juntos. A situação, a vez e a linha do tempo vêm calculadas do servidor; a
// tela só escolhe o que mostrar.

export type SituacaoAtendimento = 'aberto' | 'fila' | 'chamado' | 'pronto' | 'atendido' | 'cancelado'
export type FilaAtendimento = 'preferencial' | 'rapido' | 'normal' | 'retirada'

// a senha que o cliente acompanha: a dele, ou a de retirada quando já veio buscar o pronto
export interface VezAtendimento {
  senha: string
  fila: FilaAtendimento
  descricao: string
  situacao: 'aguardando' | 'chamada' | 'pronta' | 'atendida' | 'cancelada'
  // quantas senhas estão antes desta agora; só enquanto aguarda
  frente: number | null
  emissao: string | null
  chamada: string | null
  pronto: string | null
  atendida: string | null
  origem: string | null
}

export interface ArquivoAtendimento {
  codatendimentoarquivo: number
  nome: string
  paginas: number
  fotos: number | null
  opcoes: string
  valor: number | null
  // o arquivo saiu do disco (7 dias depois de entregue ou cancelado): fica sem prévia
  apagado: boolean
}

export type PontoLinha
  = | { tipo: 'situacao', etapa: string, nome: string, icone: string, evento: string, descricao: string | null, hora: string }
    | { tipo: 'evento', evento: string, descricao: string, hora: string }
    | { tipo: 'falta', etapa: string, nome: string, icone: string }

export interface Atendimento {
  codatendimento: number
  codsetor: number
  // o nome do setor no endereço (/copias/setor/centro); nulo, vai pelo número
  slug: string | null
  setor: string
  unidade: string | null
  situacao: SituacaoAtendimento
  senha: string | null
  // a senha impressa, quando mudou depois (a normal que passou para a rápida)
  senhapapel: string | null
  fila: FilaAtendimento
  descricao: string
  nome: string | null
  paginas: number | null
  valor: number | null
  criacao: string
  chegada: string | null
  cancelada: string | null
  whatsapp: boolean
  observacoes: string | null
  arquivos: ArquivoAtendimento[]
  vez: VezAtendimento | null
  retirada: boolean
  origem: string | null
  mandararquivos: boolean
  linha: PontoLinha[] | null
  endereco: string | null
  numero: string | null
  cep: string | null
  cidade: string | null
  uf: string | null
}

// enquanto espera: o cancelar, o aviso de prazo e o da senha que mudou só valem aqui
export const ESPERANDO: SituacaoAtendimento[] = ['aberto', 'fila', 'chamado']

// o que ainda muda sozinho (o atendente adianta, chama, deixa pronto): a página continua consultando
export const ATUALIZANDO: SituacaoAtendimento[] = [...ESPERANDO, 'pronto']

// O cliente ainda não chegou e o próximo passo é dele: o pedido do celular, o pronto que ainda não
// tirou a senha de retirada e o adiantado (o atendente já está fazendo).
export function precisaChegar(a: Atendimento): boolean {
  return a.situacao === 'aberto'
    || (a.situacao === 'pronto' && !a.retirada)
    || (a.situacao === 'chamado' && !a.chegada)
}

// a mesma cor da fila que o totem usa, nas cores do tema
export const COR_DA_FILA: Record<FilaAtendimento, string> = {
  preferencial: 'text-secondary',
  rapido: 'text-info',
  normal: 'text-primary',
  retirada: 'text-warning'
}

// o servidor manda o nome do ícone do app antigo (Material Icons); aqui o desenho sai da etapa
const ICONE_DA_ETAPA: Record<string, string> = {
  foradaloja: 'i-lucide-smartphone',
  fila: 'i-lucide-ticket',
  atendimento: 'i-lucide-megaphone',
  pago: 'i-lucide-banknote',
  pronto: 'i-lucide-package',
  entregue: 'i-lucide-check-check',
  cancelado: 'i-lucide-ban'
}

export function iconeDaEtapa(etapa: string): string {
  return ICONE_DA_ETAPA[etapa] ?? 'i-lucide-circle'
}

// "24/12/2026" e "15:16", em separado, do 'YYYY-MM-DD HH:mm:ss' da API
export function dataEHora(texto: string | null | undefined): { data: string, hora: string } {
  const [data = '', hora = ''] = formataTimestamp(texto).split(' ')
  return { data, hora }
}
