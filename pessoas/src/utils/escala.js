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

// Dias de folga de um grupo de rodízio: "Quarta, quinta e sábado"
export const textoDiasGrupo = (dias) => {
  const nomes = (dias || []).map(
    (d) => DIAS_GRUPO.find((x) => x.value === d)?.label.toLowerCase() ?? d,
  )
  if (nomes.length <= 1) return nomes.join('').replace(/^./, (c) => c.toUpperCase())
  const texto = nomes.slice(0, -1).join(', ') + ' e ' + nomes[nomes.length - 1]
  return texto.charAt(0).toUpperCase() + texto.slice(1)
}

const noDia = (d) => {
  const nome = DIAS_GRUPO.find((x) => x.value === Number(d))?.label.toLowerCase() ?? d
  return `${Number(d) === 6 ? 'no' : 'na'} ${nome}`
}

const juntaComE = (lista) =>
  lista.length <= 1 ? lista.join('') : `${lista.slice(0, -1).join(', ')} e ${lista.at(-1)}`

// "seg" … "sáb", pelo dia da semana (1 segunda … 6 sábado)
export const siglaDiaSemana = (d) =>
  DIAS_GRUPO.find((x) => x.value === Number(d))
    ?.label.slice(0, 3)
    .toLowerCase() ?? ''

// Quantos do grupo vêm em cada dia ({3: 5, 6: 1}): "5 na quarta e 1 no sábado"; com o verbo,
// "vem 1 no sábado" ou "vêm 5 na quarta e 1 no sábado"
export const textoVem = (vem, comVerbo = false) => {
  const partes = Object.entries(vem || {})
    .filter(([, qtd]) => qtd)
    .sort(([a], [b]) => Number(a) - Number(b))
  const texto = juntaComE(partes.map(([d, qtd]) => `${qtd} ${noDia(d)}`))
  if (!texto || !comVerbo) return texto
  return `${partes.length === 1 && Number(partes[0][1]) === 1 ? 'vem' : 'vêm'} ${texto}`
}

// Dias com número em que vêm poucos (até metade de quem reveza): neles, quem vem é a notícia
// ("veio sáb", "vem no sábado"); no dia em que folgam poucos, a folga já aparece
export const diasDeVinda = (vem, pessoas) =>
  Object.entries(vem || {})
    .filter(([, qtd]) => qtd * 2 <= pessoas)
    .map(([d]) => Number(d))
    .sort((a, b) => a - b)

// Dias em que a pessoa vem ([3, 6]): "na quarta e no sábado"
export const textoNosDias = (dias) => juntaComE([...(dias || [])].sort((a, b) => a - b).map(noDia))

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

// Minutos de intervalo entre cada trecho e o seguinte: [150] para 07:36–11:00 e 13:30–18:30.
// Intervalo que vira a meia-noite conta até o dia seguinte, como o trecho.
export const intervalosHorario = (horario) =>
  (horario || []).slice(1).map(([ini], i) => {
    let m = paraMinutos(ini) - paraMinutos(horario[i][1])
    if (m < 0) m += 1440
    return m
  })

// "Segunda a sexta", "Segunda e terça", "Sábado"
const nomeDias = (dias) => {
  if (dias.length === 1) return dias[0]
  const ultimo = dias[dias.length - 1].toLowerCase()
  return dias.length === 2 ? `${dias[0]} e ${ultimo}` : `${dias[0]} a ${ultimo}`
}

// Horário padrão ({ 1: [...], …, 6: [...] }) com os dias seguidos de mesmo horário juntos:
// [{ nome: 'Segunda a sexta', dias: [...], horario: [...] }, { nome: 'Sábado', … }]
export const gruposHorario = (dias) => {
  const ret = []
  DIAS_GRUPO.forEach((d) => {
    const trechos = dias?.[d.value] || []
    const anterior = ret[ret.length - 1]
    if (anterior && JSON.stringify(anterior.horario) === JSON.stringify(trechos)) {
      anterior.dias.push(d.label)
    } else {
      ret.push({ dias: [d.label], horario: trechos })
    }
  })
  return ret.map((g) => ({ ...g, nome: nomeDias(g.dias) }))
}

// "Segunda a sexta 07:30–10:00 e 12:00–17:54 · Sábado sem horário"
export const textoHorarioPadrao = (dias) =>
  gruposHorario(dias)
    .map((g) => `${g.nome} ${g.horario.length ? textoHorario(g.horario) : 'sem horário'}`)
    .join(' · ')

// Horas cheias onde cabem os trechos, para a régua: 07:30–17:54 → { ini: 7, fim: 18 }. Trecho
// que vira a meia-noite estica o fim para depois das 24h. Sem trecho, das 7h às 19h.
export const faixaHorario = (horario) => {
  const pontos = (horario || []).flatMap(([ini, fim]) => {
    const a = paraMinutos(ini)
    let b = paraMinutos(fim)
    if (b < a) b += 1440
    return [a, b]
  })
  if (!pontos.length) return { ini: 7, fim: 19 }
  const ini = Math.floor(Math.min(...pontos) / 60)
  const fim = Math.ceil(Math.max(...pontos) / 60)
  return { ini, fim: Math.max(fim, ini + 1) }
}

// Avisos da CLT no horário de um dia, que não bloqueiam. É a regra do EscalaService::avisosDia da
// API, que põe o ⚠ na célula da escala: mudou lá, muda aqui.
export const avisosHorario = (horario) => {
  const avisos = []
  if (!horario?.length) return avisos
  const total = minutosHorario(horario)
  if (total > 600) avisos.push('Mais de 10 h no dia')
  if (horario.some((t) => minutosHorario([t]) > 330)) avisos.push('Mais de 5h30 sem intervalo')
  if (total > 360) {
    const maior = Math.max(0, ...intervalosHorario(horario))
    if (maior < 60) avisos.push('Almoço menor que 1 h')
    else if (maior > 120) avisos.push('Almoço maior que 2 h')
  }
  return avisos
}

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

// "08:00–17:54": da entrada à saída, para a célula da semana; o dia de trabalho sem horário
// gravado (quem não tem horário padrão) diz "sem horário", em vez da célula em branco
export const textoHorarioCurto = (horario) => {
  if (!horario?.length) return 'sem horário'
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
