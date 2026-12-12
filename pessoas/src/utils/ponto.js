// Ponto (TASK-312): textos e contas que as telas do ponto repetem.
// O mês do ponto vai do dia 26 do mês anterior ao dia 25: dezembro é 26/11 a 25/12.

import { formataTimestamp } from '@components/formatters'
import { formataMinutos, textoHorario } from 'src/utils/escala'

// +0h12, −1h30, 0h; null (dia em aberto) vira travessão
export const formataSaldo = (minutos) => {
  if (minutos === null || minutos === undefined) return '—'
  if (minutos === 0) return '0h'
  return `${minutos > 0 ? '+' : '−'}${formataMinutos(Math.abs(minutos))}`
}

// O mês do ponto em que cai a data: depois do dia 25 já é o mês seguinte
export const mesDoPonto = (data) => {
  let ano = Number(data.slice(0, 4))
  let mes = Number(data.slice(5, 7))
  if (Number(data.slice(8, 10)) > 25) {
    mes++
    if (mes > 12) {
      mes = 1
      ano++
    }
  }
  return { ano, mes }
}

// O mês n meses antes ou depois, com o mês em dois dígitos para o endereço
export const mesVizinho = (ano, mes, n) => {
  const total = Number(ano) * 12 + Number(mes) - 1 + n
  return { ano: String(Math.floor(total / 12)), mes: String((total % 12) + 1).padStart(2, '0') }
}

// O mês ({ ano, mes } do mesVizinho) termina antes do início do ponto, que vem da API
export const mesAntesDoPonto = ({ ano, mes }, inicioponto) =>
  !!inicioponto && `${ano}-${mes}-25` < inicioponto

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
