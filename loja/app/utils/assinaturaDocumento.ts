// O documento como a página de assinar recebe (GET v1/documento/publico/{token}): o texto, quem
// assina e a situação, do ponto de vista de quem abriu o link. O token é a senha dessa pessoa
// para esse documento.

export type SituacaoDocumento = 'pendente' | 'concluido' | 'cancelado'

export interface AssinaturaDocumento {
  // pessoa assina com o desenho e a selfie; a filial, com o certificado digital, depois de todos
  tipo: 'pessoa' | 'filial'
  nome: string
  voce: boolean
  assinado: string | null
}

export interface DocumentoPublico {
  titulo: string
  empresa: string
  codigo: string
  emitido: string | null
  // HTML do modelo, montado pelo servidor; nulo quando o documento é um PDF (original)
  texto: string | null
  original: boolean
  hash: string | null
  situacao: SituacaoDocumento
  cancelado: string | null
  motivocancelamento: string | null
  // quando quem abriu o link assinou
  assinado: string | null
  assinaturas: AssinaturaDocumento[]
}

// o desafio da selfie (POST .../selfie): o código vale 2 minutos, os gestos são sorteados
export interface DesafioSelfie {
  codigo: string
  gestos: string[]
}
