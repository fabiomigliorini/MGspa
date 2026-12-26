// Ponto (TASK-312, TASK-316): textos e contas que as telas do ponto repetem. O ponto
// segue o período do RH (tblperiodo), que vem da API: nada de 26 a 25 no código.

import { formataData, formataTimestamp } from '@components/formatters'
import { textoHorario } from 'src/utils/escala'

// 5:45 (h:mm); null vira travessão
export const formataHora = (minutos) => {
  if (minutos === null || minutos === undefined) return '—'
  const a = Math.abs(minutos)
  return `${minutos < 0 ? '-' : ''}${Math.floor(a / 60)}:${String(a % 60).padStart(2, '0')}`
}

// +9:05, -0:46, 0:00; null (dia em aberto) vira travessão
export const formataSaldo = (minutos) => {
  if (minutos === null || minutos === undefined) return '—'
  return `${minutos > 0 ? '+' : ''}${formataHora(minutos)}`
}

// Saldo positivo em verde, negativo em vermelho
export const corSaldo = (minutos) =>
  minutos > 0 ? 'text-green-8' : minutos < 0 ? 'text-negative' : ''

// 450 → '07:30'
export const hm = (minutos) =>
  `${String(Math.floor(minutos / 60)).padStart(2, '0')}:${String(minutos % 60).padStart(2, '0')}`

// '07:30' → 450
export const paraMinutos = (hhmm) => {
  const [h, m] = String(hhmm).split(':').map(Number)
  return h * 60 + m
}

// Os totalizadores do dia (TASK-336, TASK-339): banco, hora extra por percentual,
// falta, atraso, abono e desconsiderado somam o trabalhado menos a carga; adicional
// noturno, intervalo não feito, interjornada e DSR ficam à parte. A falta do dia e a
// conta atraso são as horas falta (TASK-375): o atraso de chegar é ocorrência, não conta
const NOMES_TOTALIZADOR = {
  banco: 'Banco de horas',
  falta: 'Horas falta (faltou o dia)',
  atraso: 'Horas falta',
  abono: 'Abono',
  desconsiderado: 'Desconsiderado',
  noturno: 'Adicional noturno',
  intervalo: 'Intervalo não feito',
  interjornada: 'Interjornada',
  dsr: 'DSR descontado',
}

export const nomeTotalizador = (t) =>
  t.totalizador === 'extra'
    ? `Hora extra ${t.percentual}%`
    : NOMES_TOTALIZADOR[t.totalizador] || t.totalizador

// os que levam sinal (o mesmo PontoApuracaoService::TOTALIZADORES_SINAL)
export const comSinal = (totalizador) => ['banco', 'desconsiderado'].includes(totalizador)

// quanto entra na conta do dia: o banco e o desconsiderado com o sinal, a extra soma,
// a falta, o atraso e o abono tiram
export const efeitoSaldo = (t) => {
  if (['banco', 'extra', 'desconsiderado'].includes(t.totalizador)) return t.minutos
  if (['falta', 'atraso', 'abono'].includes(t.totalizador)) return -t.minutos
  return 0
}

// '1:24' → 84; '-8:24' → -504; vazio → 0; inválido → null (a correção das contas, TASK-336)
export const lerHoras = (texto) => {
  const t = String(texto ?? '').trim()
  if (t === '') return 0
  const m = /^([+-]?)(\d{1,3}):([0-5]\d)$/.exec(t)
  if (!m) return null
  const v = Number(m[2]) * 60 + Number(m[3])
  return m[1] === '-' ? -v : v
}

// O período do RH (tblperiodo) como a tela mostra: "Período de 26/11 a 25/12"
export const textoPeriodo = (p) =>
  p ? `Período de ${formataData(p.inicio, 0)} a ${formataData(p.fim, 0)}` : ''

// "ponto aberto", "ponto fechado" ou "antes do ponto"
export const situacaoPonto = (p) => {
  if (!p) return ''
  if (!p.ponto) return 'antes do ponto'
  return p.fechado ? 'ponto fechado' : 'ponto aberto'
}

// Tipos do atestado (tblatestado.tipo); o mesmo mapa do PontoApuracaoService::TIPOS_ATESTADO
export const TIPOS_ATESTADO = [
  { value: 'atestado', label: 'Atestado médico', icone: 'medical_services' },
  { value: 'amamentacao', label: 'Amamentação', icone: 'child_friendly' },
  { value: 'filho', label: 'Consulta de filho', icone: 'child_care' },
  { value: 'vestibular', label: 'Vestibular', icone: 'school' },
  { value: 'abono', label: 'Abono', icone: 'event_available' },
]

export const tipoAtestado = (tipo) => TIPOS_ATESTADO.find((t) => t.value === tipo) || {}

// --- a batida ---

export const classeBatida = (b) => {
  if (b.tipo === 'D') return 'text-grey-5 text-strike'
  if (b.origem === 'I') return 'text-primary text-italic'
  return ''
}

// Entrada 1, Saída 1, Repetida, Desconsiderada
export const nomeBatida = (b) => {
  if (b.tipo === 'E') return `Entrada ${b.par}`
  if (b.tipo === 'S') return `Saída ${b.par}`
  return b.repetida ? 'Repetida' : 'Desconsiderada'
}

// De onde veio e quem mexeu: relógio e NSR, ou quem incluiu e por quê
export const textoBatida = (b) => {
  const partes = []
  if (b.min >= 1440) partes.push('Madrugada seguinte, conta neste dia')
  if (b.origem === 'I') {
    partes.push(`Incluída por ${b.usuariocriacao || '—'}: ${b.motivo}`)
  } else {
    partes.push(`${b.relogio} · NSR ${b.nsr}`)
  }
  if (b.repetida) partes.push('Repetida, fica de fora sozinha')
  else if (b.forcada === true) {
    partes.push(`Desconsiderada por ${b.usuariotratamento || '—'}: ${b.motivo}`)
  } else if (b.forcada === false) {
    partes.push(`Vale esta, escolhida por ${b.usuariotratamento || '—'}`)
  }
  if (b.tratamento) partes.push(formataTimestamp(b.tratamento))
  return partes.join(' · ')
}

// --- o dia ---

// O que a escala diz do dia: horário e unidade, folga, feriado, afastamento, atestado
export const textoDiaPonto = (d) => {
  const partes = []
  if (d.situacao === 'trabalho') {
    partes.push(textoHorario(d.escala?.horario) || 'Trabalho')
    if (d.escala?.unidade) partes.push(d.escala.unidade)
  } else if (d.descricao) {
    partes.push(d.descricao)
  }
  if (d.feriado && d.situacao !== 'feriado') partes.push(d.feriado)
  if (d.escala?.compensacao === 'P') partes.push('Paga')
  if (d.escala?.compensacao === 'F') partes.push('Folga')
  for (const a of d.atestados) {
    if (a.horainicio) partes.push(`${a.nome} ${a.horainicio}–${a.horafim}`)
    else if (d.situacao !== 'afastado') partes.push(a.nome)
  }
  if (d.diaria && d.situacao !== 'diaria') partes.push(`Diária no ${d.diaria.unidade}`)
  return partes.join(' · ')
}
