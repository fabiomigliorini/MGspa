// Escala de folgas (doc-10): textos que as telas da escala repetem.
// Horário = lista de trechos [['08:00', '12:00'], ['13:30', '17:54']].

import { formataData, formataDiaSemana } from '@components/formatters'
import { paraDate, somaDias } from '@components/utils/datas'

export const NOMES_MES = [
  'Janeiro',
  'Fevereiro',
  'Março',
  'Abril',
  'Maio',
  'Junho',
  'Julho',
  'Agosto',
  'Setembro',
  'Outubro',
  'Novembro',
  'Dezembro',
]

export const DIAS_GRUPO = [
  { value: 1, label: 'Segunda' },
  { value: 2, label: 'Terça' },
  { value: 3, label: 'Quarta' },
  { value: 4, label: 'Quinta' },
  { value: 5, label: 'Sexta' },
  { value: 6, label: 'Sábado' },
]

const paraMinutos = (hhmm) => {
  const [h, m] = String(hhmm).split(':').map(Number)
  return h * 60 + m
}

// Minutos trabalhados nos trechos; trecho que vira a meia-noite conta até o dia seguinte.
export const minutosHorario = (horario) =>
  (horario || []).reduce((total, [ini, fim]) => {
    let m = paraMinutos(fim) - paraMinutos(ini)
    if (m < 0) m += 1440
    return total + m
  }, 0)

// 504 → "8h24"; 2520 → "42h"
export const formataMinutos = (minutos) => {
  const h = Math.floor(minutos / 60)
  const m = minutos % 60
  return m ? `${h}h${String(m).padStart(2, '0')}` : `${h}h`
}

// "08:00–12:00 e 13:30–17:54"
export const textoHorario = (horario) => {
  const trechos = (horario || []).map(([ini, fim]) => `${ini}–${fim}`)
  if (trechos.length <= 1) return trechos.join('')
  return trechos.slice(0, -1).join(', ') + ' e ' + trechos[trechos.length - 1]
}

// "08:00–17:54": da entrada à saída, para a célula da semana
export const textoHorarioCurto = (horario) => {
  if (!horario?.length) return ''
  return `${horario[0][0]}–${horario[horario.length - 1][1]}`
}

// "ter 15"
export const textoDia = (data) => `${formataDiaSemana(data)} ${formataData(data, 0).slice(0, 2)}`

// Segunda-feira da semana da data (a semana da escala vai de segunda a domingo)
export const segundaDaSemana = (data) => {
  const d = paraDate(data)
  if (!d) return null
  const dow = d.getDay() === 0 ? 7 : d.getDay()
  return somaDias(data, 1 - dow)
}

// "14 a 20/12"
export const textoSemana = (inicio) => {
  const fim = somaDias(inicio, 6)
  if (!fim) return ''
  const ini = formataData(inicio, 0)
  return inicio.slice(5, 7) === fim.slice(5, 7)
    ? `${ini.slice(0, 2)} a ${formataData(fim, 0)}`
    : `${ini} a ${formataData(fim, 0)}`
}

// Retrato do dia guardado na alteração: { tipo, horario, onde }
export const textoRetrato = (r) => {
  if (!r) return 'sem escala'
  if (r.tipo === 'F') return 'folga'
  if (r.tipo === 'H') return 'feriado'
  const onde = r.onde ? ` · ${r.onde}` : ''
  return (textoHorario(r.horario) || 'trabalho') + onde
}

export const nomeCurto = (nome) => (nome || '').split(' ')[0]
