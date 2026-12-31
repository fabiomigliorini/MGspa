// situacao do dispositivo (tblpdv): ativo = autorizado; nasce inativo (TASK-46)
export const statusDispositivo = (pdv) =>
  pdv?.inativo
    ? { label: 'Inativo', icone: 'pause', cor: 'grey-6' }
    : { label: 'Ativo', icone: 'check', cor: 'green-7' }

// as funcoes do dispositivo (TASK-400), na ordem do PdvService::FUNCOES do servidor
export const FUNCOES = [
  { value: 'pdv', label: 'PDV' },
  { value: 'quiosque', label: 'Consulta de Preços' },
  { value: 'ponto', label: 'Bater o Ponto' },
  { value: 'totem', label: 'Senhas da Fila (PWA)' },
  { value: 'totempos', label: 'Senhas da Fila (POS)' },
  { value: 'patio', label: 'Pátio do Agro' },
]

export const funcoesDispositivo = (pdv) => FUNCOES.filter((f) => pdv?.[f.value])

export const nomesFuncoes = (pdv) =>
  funcoesDispositivo(pdv)
    .map((f) => f.label)
    .join(', ')

// o que abre no dispositivo que nao e' PDV (TASK-400): o cadastro dele, o login, o ponto e o totem,
// que conferem a funcao deles. O quiosque abre tambem a consulta de precos e o negocio
const ROTAS_DE_TODOS = ['/dispositivo', '/login', '/ponto', '/totem']
const ROTAS_DO_QUIOSQUE = ['/quiosque', '/offline/', '/negocio/']

export const rotaPermitida = (path, { vende, fazNegocio }) => {
  if (vende) return true
  const rotas = fazNegocio ? [...ROTAS_DE_TODOS, ...ROTAS_DO_QUIOSQUE] : ROTAS_DE_TODOS
  if (fazNegocio && path === '/') return true
  return !path.endsWith('/devolucao') && rotas.some((r) => path.startsWith(r))
}
