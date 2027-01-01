import { formataCodigo } from '@components/formatters'

// situacao do dispositivo ou do perfil dele: ativo = autorizado (TASK-46). So' entra o perfil ativo
// de um dispositivo ativo (TASK-401)
export const statusDispositivo = (d) =>
  d?.inativo
    ? { label: 'Inativo', icone: 'pause', cor: 'grey-6' }
    : { label: 'Ativo', icone: 'check', cor: 'green-7' }

// as funcoes do dispositivo (TASK-400), na ordem do DispositivoService::FUNCOES do servidor
export const FUNCOES = [
  { value: 'pdv', label: 'PDV' },
  { value: 'quiosque', label: 'Consulta de Preços' },
  { value: 'ponto', label: 'Bater o Ponto' },
  { value: 'totem', label: 'Senhas da Fila (PWA)' },
  { value: 'totempos', label: 'Senhas da Fila (POS)' },
  { value: 'patio', label: 'Pátio do Agro' },
]

export const funcoesDispositivo = (d) => FUNCOES.filter((f) => d?.[f.value])

export const nomesFuncoes = (d) =>
  funcoesDispositivo(d)
    .map((f) => f.label)
    .join(', ')

// o perfil do Chrome (TASK-401): onde so' ele aparece, o apelido ou, sem apelido, o codigo
export const nomePerfil = (p) => p.apelido || formataCodigo(p.coddispositivoperfil)

// 'linux chrome 143 · 192.168.1.20'
export const descricaoPerfil = (p) =>
  [[p.plataforma, p.navegador, p.versaonavegador].filter(Boolean).join(' '), p.ip]
    .filter(Boolean)
    .join(' · ')

// a sincronizacao mais recente entre os perfis ativos do dispositivo
export const ultimaSincronizacao = (perfis) =>
  perfis
    .map((p) => p.sincronizacaocompleta)
    .filter(Boolean)
    .sort()
    .pop()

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
