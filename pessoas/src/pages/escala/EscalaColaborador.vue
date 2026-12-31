<script setup>
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import { computed, ref, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import MGLayout from 'layouts/MGLayout.vue'
import MgAvatarPessoa from '@components/midia/MgAvatarPessoa.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import { abrirPdf } from '@components/abrirPdf'
import { formataData, formataDiaSemana, formataTimestamp } from '@components/formatters'
import { agora, diasEntre, hoje, somaDias } from '@components/utils/datas'
import { api } from 'src/services/api'
import { pontoStore } from 'stores/ponto'
import { documentoStore, copiarMensagemAssinatura } from 'src/stores/documento'
import { segundaDaSemana } from 'src/utils/escala'
import {
  corSaldo,
  formataHora,
  formataSaldo,
  paraMinutos,
  situacaoPonto,
  textoPeriodo,
} from 'src/utils/ponto'
import ReguaHoras from 'components/ponto/ReguaHoras.vue'
import ReguaPonto from 'components/ponto/ReguaPonto.vue'
import DialogDia from 'components/escala/DialogDia.vue'
import DialogCiente from 'components/escala/DialogCiente.vue'
import DialogQrAssinatura from 'components/documento/DialogQrAssinatura.vue'

// A escala e o ponto do colaborador no período do RH (TASK-316, #29): uma tela só para o
// colaborador (Minha escala) e para o gerente e o RH. Muda o que cada um vê: as perguntas
// do dia (batida ímpar, DSR, Paga ou Folga) são do gerente e do RH, e o ajuste e o
// fechamento do banco, só do RH. Cada dia é uma linha com a régua; tocar abre a janela do dia.

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const sPonto = pontoStore()
const sDocumento = documentoStore()

// /minha-escala/{codperiodo}: o colaborador de quem está logado
const meu = computed(() => route.name === 'minhaEscala')
const codperiodo = computed(() => Number(route.params.codperiodo) || null)
const codMeu = ref(null)
const semColaborador = ref(false)
const codcolaborador = computed(() =>
  meu.value ? codMeu.value : Number(route.params.codcolaborador) || null,
)

const dados = ref(null)
const carregando = ref(false)

const rota = (cod) =>
  meu.value
    ? { name: 'minhaEscala', params: { codperiodo: cod } }
    : {
        name: 'escalaColaborador',
        params: { codcolaborador: codcolaborador.value, codperiodo: cod },
      }

const carregar = async () => {
  if (meu.value && !codMeu.value) {
    codMeu.value = await sPonto.meu()
    if (!codMeu.value) {
      semColaborador.value = true
      return
    }
  }
  if (!codcolaborador.value) return
  // sem o período no endereço, o de hoje
  if (!codperiodo.value) {
    const cod = await sPonto.periodoAtual()
    if (cod) router.replace(rota(cod))
    return
  }
  carregando.value = true
  const ret = await sPonto.carregarColaborador(codperiodo.value, codcolaborador.value)
  carregando.value = false
  if (ret) dados.value = ret
}

// Só mostra o que é deste endereço: ao trocar de período, o anterior some até chegar o novo
const ponto = computed(() => {
  const d = dados.value
  if (!d || d.periodo.codperiodo !== codperiodo.value) return null
  if (d.colaborador.codcolaborador !== codcolaborador.value) return null
  return d
})

const periodo = computed(() => ponto.value?.periodo)
const col = computed(() => ponto.value?.colaborador)
// o gerente ou o RH olhando: vê as perguntas do dia
const gestor = computed(() => !!ponto.value && (!ponto.value.proprio || ponto.value.rh))
const rh = computed(() => !!ponto.value?.rh)

const anterior = computed(() => (periodo.value?.anterior ? rota(periodo.value.anterior) : null))
const seguinte = computed(() => (periodo.value?.seguinte ? rota(periodo.value.seguinte) : null))

// O gerente e o RH voltam para o mês, na última unidade olhada
const voltar = computed(() => {
  const cu = Number(localStorage.getItem('escalaUnidade')) || null
  return cu && codperiodo.value
    ? { name: 'escalaMes', params: { codunidade: cu, codperiodo: codperiodo.value } }
    : { name: 'escala' }
})

// Cargo · setor · unidade; setor e unidade às vezes têm o mesmo nome ("Renascer")
const ondeTrabalha = computed(() => {
  const c = col.value || {}
  return [...new Set([c.cargo, c.setor, c.unidade].filter(Boolean))].join(' · ')
})

// o ponto dele fechado (por ele ou com o período) e a assinatura do espelho (TASK-379)
const fechamento = computed(() => ponto.value?.fechamento || null)
const subtituloPeriodo = computed(() => {
  const f = fechamento.value
  if (!f) return situacaoPonto(periodo.value)
  const c = ponto.value.ciente
  const partes = [`ponto fechado em ${formataData(f.fechado, 0)}`]
  if (c) partes.push(c.assinado ? 'espelho assinado' : 'espera a assinatura')
  return partes.join(' · ')
})

const comPonto = computed(() => !!periodo.value?.ponto && !!col.value?.bateponto)

const rescisaoNoPeriodo = computed(() => {
  const r = col.value?.rescisao?.substring(0, 10)
  return !!r && r >= periodo.value.inicio && r <= periodo.value.fim
})

const espelho = () =>
  abrirPdf(
    api,
    `v1/ponto/periodo/${codperiodo.value}/colaborador/${codcolaborador.value}/espelho`,
    {},
    { title: `Espelho de ponto · ${col.value.fantasia || col.value.pessoa}` },
  )

const relatorioRescisao = () =>
  abrirPdf(
    api,
    `v1/ponto/colaborador/${codcolaborador.value}/rescisao`,
    {},
    { title: `Ponto da rescisão · ${col.value.fantasia || col.value.pessoa}` },
  )

// --- fechar, reabrir e enviar para assinar (RH) ---

// Por que ainda não fecha; null quando fecha (o servidor confere de novo)
const naoFecha = computed(() => {
  if (periodo.value.fim >= diaHoje.value) {
    return `O ponto só fecha depois do dia ${formataData(periodo.value.fim, 0)}`
  }
  if (ponto.value.pendencias.length) return 'Falta resolver batida ímpar, Paga ou Folga ou diária'
  return null
})

const fecharPonto = () => {
  $q.dialog({
    title: 'Fechar o ponto',
    message: `Fechado, nada do ponto de ${col.value.pessoa} muda no período. O RH reabre para corrigir.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Fechar o ponto', color: 'primary', flat: true },
  }).onOk(async () => {
    if (await sPonto.fecharColaborador(codperiodo.value, codcolaborador.value)) carregar()
  })
}

const reabrirPonto = () => {
  $q.dialog({
    title: 'Reabrir o ponto',
    message:
      `Reabre o ponto de ${col.value.pessoa} no período. ` +
      'O espelho precisa ser enviado de novo para assinar.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Reabrir', color: 'primary', flat: true },
  }).onOk(async () => {
    if (await sPonto.reabrirColaborador(codperiodo.value, codcolaborador.value)) carregar()
  })
}

const podeEnviar = computed(() => {
  const r = col.value.rescisao?.substring(0, 10)
  return !!fechamento.value && !ponto.value.ciente && !(r && r < diaHoje.value)
})

const enviarParaAssinar = async () => {
  if (await sPonto.enviarCiente(codperiodo.value, codcolaborador.value)) carregar()
}

// --- hoje e agora ---

const diaHoje = ref(hoje())
const minutoAgora = ref(paraMinutos(agora().slice(11, 16)))

// A régua de cada dia: o que já passou pinta a falta; o futuro, só a escala
const agoraDoDia = (d) => {
  if (d.situacao === 'fora') return -1
  if (d.data < diaHoje.value) return 1440
  if (d.data === diaHoje.value) return minutoAgora.value
  return -1
}

// --- resumo: a escala ---

const textoDiaCurto = (data) => {
  const dia = formataDiaSemana(data)
  return `${dia.charAt(0).toUpperCase()}${dia.slice(1)} ${formataData(data, 0)}`
}

const diasAteFolga = computed(() => {
  const f = ponto.value?.escala.proximafolga
  if (!f) return null
  const n = diasEntre(diaHoje.value, f)
  if (n === 0) return 'hoje'
  if (n === 1) return 'amanhã'
  return `daqui a ${n} dias`
})

const cientesPendentes = computed(() => (ponto.value?.cientes || []).filter((c) => !c.assinado))

// --- resumo: o ponto até ontem ---

const ateOntem = computed(() =>
  (ponto.value?.dias || []).filter((d) => d.data < diaHoje.value && d.situacao !== 'fora'),
)

const soma = (campo) => ateOntem.value.reduce((t, d) => t + (Number(d[campo]) || 0), 0)

const resumoPonto = computed(() => {
  const extras = {}
  for (const d of ateOntem.value) {
    for (const [pct, min] of Object.entries(d.extras || {})) {
      extras[pct] = (extras[pct] || 0) + Number(min)
    }
  }
  return {
    trabalhado: soma('trabalhado'),
    carga: soma('carga'),
    abonado: soma('abonado'),
    extra: Object.values(extras).reduce((t, m) => t + m, 0),
    extras: Object.entries(extras)
      .filter(([, m]) => m > 0)
      .sort(([a], [b]) => Number(a) - Number(b)),
    // a falta do dia e a conta atraso são as horas falta (TASK-375)
    horasFalta: ateOntem.value.reduce((t, d) => t + d.faltahoras + d.atrasofolha, 0),
    diasFalta: ateOntem.value.filter((d) => d.falta).length,
    dsr: ponto.value?.totais.dsrhoras || 0,
  }
})

const banco = computed(() => ponto.value?.banco || null)

// os dias com batida ímpar, para o card do topo (TASK-379)
const diasImpares = computed(() =>
  (ponto.value?.dias || []).filter((d) => (d.pendencias || []).includes('impar')),
)

// --- as semanas, de segunda a domingo, com os dias do período ---

const semanas = computed(() => {
  const ret = []
  for (const d of ponto.value?.dias || []) {
    const inicio = segundaDaSemana(d.data)
    let s = ret[ret.length - 1]
    if (!s || s.inicio !== inicio) {
      s = {
        inicio,
        info: ponto.value.semanas.find((x) => x.inicio === inicio) || null,
        dias: [],
      }
      ret.push(s)
    }
    s.dias.push(d)
  }
  for (const s of ret) {
    const passados = s.dias.filter((d) => d.data < diaHoje.value && d.situacao !== 'fora')
    s.trabalhado = passados.reduce((t, d) => t + d.trabalhado, 0)
    s.saldo = passados.reduce((t, d) => t + d.saldo, 0)
    const fim = somaDias(s.inicio, 6)
    s.titulo = `Semana de ${formataData(s.inicio, 0)} a ${formataData(
      fim < periodo.value.fim ? fim : periodo.value.fim,
      0,
    )}`
    s.faltaCiente = cientesPendentes.value.some((c) => c.tipo === 'E' && c.data === s.inicio)
  }
  return ret
})

// A faixa da régua: 7h às 19h, crescendo para caber a escala e as batidas do período
const faixa = computed(() => {
  let ini = 7 * 60
  let fim = 19 * 60
  for (const d of ponto.value?.dias || []) {
    for (const [a, b] of d.escala?.horario || []) {
      ini = Math.min(ini, paraMinutos(a))
      const mb = paraMinutos(b)
      fim = Math.max(fim, mb > paraMinutos(a) ? mb : 1440)
    }
    for (const b of d.batidas || []) {
      if (b.tipo !== 'E' && b.tipo !== 'S') continue
      ini = Math.min(ini, b.min)
      fim = Math.max(fim, Math.min(b.min, 1440))
    }
  }
  return { ini: Math.floor(ini / 60), fim: Math.min(24, Math.ceil(fim / 60)) }
})

// --- o dia ---

const antesDoPonto = (d) => d.data < (periodo.value?.inicioponto || '')

// O horário da escala quando o dia é de trabalho; antes do ponto, o que a escala diz
const trechosDia = (d) => {
  if (d.situacao === 'trabalho' || d.situacao === 'fora') {
    return d.escala?.tipo === 'T' ? d.escala.horario || [] : []
  }
  return []
}

// A barra inteira com o motivo: folga, feriado, afastamento
const textoDia = (d) => {
  if (d.situacao === 'fora') {
    if (d.escala?.tipo === 'F') return 'Folga'
    if (d.escala?.tipo === 'H') return d.feriado || 'Feriado'
    if (d.escala?.tipo === 'T') return null
    // antes do ponto, o dia sem escala que tem batida mostra só as batidas
    if (antesDoPonto(d)) return d.batidas?.length ? null : 'Sem escala'
    return d.descricao
  }
  if (d.situacao === 'trabalho') return null
  return d.descricao
}

const corTextoDia = (d) => {
  if (d.situacao === 'afastado') return 'bg-purple-2 text-purple-10'
  if (['folga', 'feriado', 'domingo'].includes(d.situacao)) return 'bg-green-2 text-green-10'
  if (d.situacao === 'fora' && (d.escala?.tipo === 'F' || d.escala?.tipo === 'H')) {
    return 'bg-green-2 text-green-10'
  }
  return 'bg-grey-5 text-grey-9'
}

const PERGUNTAS = {
  impar: 'Batida ímpar',
  compensacao: 'Paga ou Folga?',
  diaria: 'Diária: horas na diária ou no ponto?',
}

// O que o ponto achou no dia, cada um com a cor que informa; as perguntas, só ao gestor
const ocorrencias = (d) => {
  const o = []
  if (antesDoPonto(d) || d.situacao === 'fora') return o
  if (gestor.value) {
    for (const p of d.pendencias || []) {
      o.push({ texto: PERGUNTAS[p] || p, cls: 'text-orange-8', alerta: true })
    }
  }
  if (d.falta) o.push({ texto: 'Faltou o dia', cls: 'text-negative' })
  // as ocorrências do dia que o RH não ignorou; os limites da lei são aviso (TASK-375)
  for (const oc of d.ocorrencias || []) {
    if (oc.ignorada) continue
    const nome = oc.ocorrencia === 'domingo' ? oc.detalhe || oc.nome : oc.nome
    o.push({
      texto:
        oc.ocorrencia === 'turno' ? `${nome} ${oc.detalhe}` : `${nome} ${formataHora(oc.minutos)}`,
      cls: oc.aviso ? 'text-orange-8' : 'text-negative',
    })
  }
  if (d.descontadsr) o.push({ texto: 'Desconta o DSR', cls: 'text-negative' })
  for (const a of d.atestados || []) {
    o.push({
      texto: a.horainicio ? `${a.nome} ${a.horainicio}–${a.horafim}` : `${a.nome}, abonado`,
      cls: 'text-purple-9',
    })
  }
  for (const [pct, min] of Object.entries(d.extras || {})) {
    if (min > 0) o.push({ texto: `Hora extra ${formataHora(min)} a ${pct}%`, cls: 'text-blue-8' })
  }
  if (d.indenizacao) {
    o.push({ texto: `Intervalo curto: ${formataHora(d.indenizacao)}`, cls: 'text-orange-9' })
  }
  if (d.interjornada) {
    o.push({
      texto: `Descanso menor que 11 h: ${formataHora(d.interjornada)}`,
      cls: 'text-orange-9',
    })
  }
  if (d.noturno) o.push({ texto: `Noturno ${formataHora(d.noturno)}`, cls: 'text-grey-8' })
  if (d.escala?.compensacao === 'P') o.push({ texto: 'Paga', cls: 'text-grey-8' })
  if (d.escala?.compensacao === 'F') o.push({ texto: 'Folga a mais', cls: 'text-grey-8' })
  for (const b of d.batidas || []) {
    // a batida com usuário e senha que falta conferir: só o RH abre as ocorrências
    if (rh.value && b.aconferir) {
      o.push({
        texto: `Batida ${b.hora} a conferir`,
        cls: 'text-orange-8',
        alerta: true,
        to: { name: 'pontoOcorrencias' },
      })
    }
    if (b.origem === 'I') {
      o.push({ texto: `Incluída ${b.hora}: ${b.motivo}`, cls: 'text-grey-8' })
    } else if (b.forcada === true) {
      o.push({ texto: `Desconsiderada ${b.hora}: ${b.motivo}`, cls: 'text-grey-8' })
    }
  }
  if (d.diaria && d.situacao !== 'diaria') {
    o.push({ texto: `Diária no ${d.diaria.unidade}`, cls: 'text-grey-8' })
  }
  if (d.feriado && d.situacao === 'trabalho') o.push({ texto: d.feriado, cls: 'text-grey-8' })
  for (const v of d.avisos || []) {
    o.push({ texto: v.texto, cls: v.alerta ? 'text-orange-8' : 'text-grey-8', alerta: v.alerta })
  }
  return o
}

// À direita: as horas trabalhadas e o saldo; nada no futuro e antes do ponto
const trabDia = (d) => {
  if (antesDoPonto(d) || d.situacao === 'fora' || d.futuro) return ''
  if (d.trabalhado) return formataHora(d.trabalhado)
  if (d.abonado) return formataHora(d.abonado)
  return d.falta ? '0:00' : ''
}

const saldoDia = (d) => {
  if (antesDoPonto(d) || d.situacao === 'fora' || d.futuro || d.hoje) return { texto: '' }
  if (d.falta) return { texto: 'falta', cls: 'text-negative' }
  const pcts = Object.entries(d.extras || {}).filter(([, m]) => m > 0)
  if (pcts.length && !d.banco) {
    return { texto: pcts.map(([p]) => `${p}%`).join(' '), cls: 'text-blue-8' }
  }
  if (d.saldo) return { texto: formataSaldo(d.saldo), cls: corSaldo(d.saldo) }
  return { texto: '' }
}

// --- a janela do dia ---

const dialogDia = ref(false)
const dataAberta = ref(null)
const abrirDia = (data) => {
  dataAberta.value = data
  dialogDia.value = true
}

// --- cientes ---

const dialogCiente = ref(false)
const codescalaciente = ref(null)
const qrEspelho = ref(null)

// O espelho é um documento: link de verdade, para abrir em nova aba. O RH vai para o documento; o
// próprio assina pelo mesmo link do QR code (TASK-341)
const linkCiente = (c) => {
  if (c.tipo === 'E') return {}
  if (!ponto.value.proprio) return { to: { name: 'documento', params: { coddocumento: c.cod } } }
  return c.link ? { href: c.link, target: '_blank' } : {}
}

// O que não é link: a janela do ciente da escala e o PDF do espelho que o próprio já assinou
const abrirCiente = (c) => {
  if (c.tipo === 'E') {
    codescalaciente.value = c.cod
    dialogCiente.value = true
  } else if (ponto.value.proprio && !c.link) {
    sDocumento.baixarMeuPdf({ coddocumento: c.cod, titulo: c.descricao })
  }
}

// fechou o QR code: a pessoa pode ter acabado de assinar
const fechouQr = (cod) => {
  if (!cod) carregar()
}

const copiarMensagem = (c) => copiarMensagemAssinatura(col.value.pessoa, c.descricao, c.link)

// O aviso do topo abre o primeiro que falta: a janela da escala traz todos os da escala
const primeiroCiente = computed(
  () => cientesPendentes.value.find((c) => c.tipo === 'E') || cientesPendentes.value[0],
)

// --- banco de horas: o extrato do período ---

// O banco vai até hoje, ou até o fim do período que já passou
const ateBanco = computed(() =>
  periodo.value && periodo.value.fim < diaHoje.value ? periodo.value.fim : diaHoje.value,
)

const extrato = computed(() => {
  const b = banco.value
  if (!b) return []
  return (b.extrato || []).map((l) => ({
    ...l,
    ajuste: l.tipo !== 'dia',
    titulo: `${formataDiaSemana(l.data)} ${formataData(l.data, 0)}`,
  }))
})

const NOMES_FECHAMENTO = {
  P: 'pagos na folha',
  D: 'descontados na folha',
  S: 'passados ao banco seguinte',
  R: 'acertados na rescisão',
}

const textoBanco = computed(() => {
  const b = banco.value
  if (!b) return ''
  const partes = [`aberto desde ${formataData(b.abertodesde, 0)}`]
  if (b.fechamento) {
    const f = b.fechamento
    partes.push(
      `último fechamento em ${formataData(f.data, 0)}, ${formataHora(Math.abs(f.minutos))} ${
        NOMES_FECHAMENTO[f.tipo] || f.nome
      }`,
    )
  }
  return partes.join(' · ')
})

const desfazerFechamento = () => {
  const f = banco.value.fechamento
  $q.dialog({
    title: 'Desfazer o fechamento do banco',
    message: `Desfaz o fechamento de ${formataData(f.data)}: o saldo volta para o banco.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Desfazer', flat: true },
  }).onOk(async () => {
    if (await sPonto.desfazerBanco(f.codbancohoras)) carregar()
  })
}

const excluirLancamento = (l) => {
  $q.dialog({
    title: 'Excluir lançamento',
    message: `Excluir ${l.nome.toLowerCase()} de ${formataSaldo(l.minutos)} em ${formataData(l.data)}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sPonto.excluirBanco(l.codbancohoras)) carregar()
  })
}

// O saldo numa data do extrato; fora dele, não se sabe aqui (o servidor calcula)
const saldoEm = (data) => {
  const b = banco.value
  if (!b || !data) return null
  const ini = somaDias(periodo.value.inicioponto, -1)
  if (data < ini || data > ateBanco.value) return null
  return extrato.value
    .filter((l) => l.data <= data)
    .reduce((t, l) => t + l.minutos, b.saldoanterior)
}

// "1:30" → 90
const lerHoras = (texto) => {
  const m = /^(\d{1,3}):([0-5]\d)$/.exec((texto || '').trim())
  return m ? Number(m[1]) * 60 + Number(m[2]) : null
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const horasValidas = (v) => {
  const m = lerHoras(v)
  if (m === null) return 'Use horas:minutos, como 1:30'
  return m > 0 || 'As horas não podem ser zero'
}

// lançar ajuste (RH): soma ou diminui, com o motivo; ou o saldo inicial, de antes do sistema
const dialogAjuste = ref(false)
const ajuste = ref({})

const novoAjuste = () => {
  ajuste.value = {
    sinal: 1,
    inicial: false,
    data: ateBanco.value,
    horas: null,
    motivo: null,
  }
  dialogAjuste.value = true
}

const minutosAjuste = computed(() => {
  const m = lerHoras(ajuste.value.horas)
  return m === null ? null : m * ajuste.value.sinal
})

const textoAjuste = computed(() => {
  if (!banco.value || minutosAjuste.value === null) return ''
  return (
    `O banco vai de ${formataSaldo(banco.value.saldo)} para ` +
    `${formataSaldo(banco.value.saldo + minutosAjuste.value)}. ` +
    'O colaborador vê o ajuste e o motivo no extrato.'
  )
})

const lancarAjuste = async () => {
  const a = ajuste.value
  const ret = await sPonto.lancarBanco(
    codcolaborador.value,
    a.data,
    a.inicial ? 'I' : 'A',
    minutosAjuste.value,
    a.motivo,
  )
  if (ret) {
    dialogAjuste.value = false
    carregar()
  }
}

// fechar o banco (RH): no fim de um período fechado ou na rescisão
const dialogFechar = ref(false)
const fechar = ref({})

const novoFechamento = () => {
  const r = col.value.rescisao?.substring(0, 10)
  let data = periodo.value.fechado ? periodo.value.fim : somaDias(periodo.value.inicio, -1)
  if (r && r >= periodo.value.inicio && r <= periodo.value.fim) data = r
  fechar.value = { data, negativo: null }
  dialogFechar.value = true
}

const rescisaoFechar = computed(
  () => !!fechar.value.data && fechar.value.data === col.value?.rescisao?.substring(0, 10),
)
const saldoFechar = computed(() => saldoEm(fechar.value.data))
const percentualExtra = computed(() => ponto.value?.convencao.percentualextra || 60)

const opcoesFechar = computed(() => {
  const s = saldoFechar.value
  const negativo = s !== null && s < 0
  const positivo = s !== null && s >= 0
  return [
    {
      label: `Pagar na folha com ${percentualExtra.value}%`,
      value: null,
      disable: negativo,
    },
    {
      label: 'Descontar na folha (só saldo negativo)',
      value: 'D',
      disable: positivo,
    },
    {
      label: 'Passar para o próximo banco (só saldo negativo)',
      value: 'S',
      disable: positivo,
    },
  ]
})

const textoFechar = computed(() => {
  const s = saldoFechar.value
  if (rescisaoFechar.value) {
    return 'Na rescisão a sobra é paga e o saldo negativo não se desconta'
  }
  if (s === null) return 'O saldo sai na data, na hora de fechar'
  if (s >= 0) return `vai para a folha com ${percentualExtra.value}% e o banco zera`
  if (fechar.value.negativo === 'D') return 'desconta na folha e o banco zera'
  if (fechar.value.negativo === 'S') return 'passa para o próximo banco'
  return 'desconta na folha ou passa para o próximo banco?'
})

watch(saldoFechar, (s) => {
  if (s !== null && s >= 0) fechar.value.negativo = null
})

const fecharBanco = async () => {
  const ret = await sPonto.fecharBanco(
    codcolaborador.value,
    fechar.value.data,
    rescisaoFechar.value ? null : fechar.value.negativo,
  )
  if (ret) {
    dialogFechar.value = false
    carregar()
  }
}

watch(() => route.fullPath, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout :back-button="!meu">
    <template #tituloPagina>
      <span class="q-pl-sm">{{ meu ? 'Minha escala' : 'Ponto e Escala' }}</span>
    </template>

    <template #botaoVoltar>
      <MgBotaoVoltar :para="voltar" />
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 760px; margin: auto">
          <MgEmptyState v-if="semColaborador" icon="person_off">
            Você não tem cadastro de colaborador.
          </MgEmptyState>

          <div v-else-if="!ponto && carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <template v-else-if="ponto">
            <!-- CABEÇALHO -->
            <div class="row items-center no-wrap q-mb-sm">
              <MgAvatarPessoa
                :codpessoa="col.codpessoa"
                :size="$q.screen.lt.sm ? '72px' : '96px'"
              />
              <div class="col q-ml-md overflow-hidden">
                <div class="text-h5 ellipsis">
                  <router-link
                    v-if="gestor"
                    :to="{ name: 'pessoaView', params: { id: col.codpessoa } }"
                    class="text-primary"
                    style="text-decoration: none"
                  >
                    {{ col.pessoa }}
                  </router-link>
                  <template v-else>{{ col.pessoa }}</template>
                </div>
                <div class="text-caption text-grey-7 ellipsis">{{ ondeTrabalha }}</div>
              </div>
            </div>

            <!-- o período do RH: as setas trocam de período; a impressora tira o espelho -->
            <div class="row items-center no-wrap q-mb-md">
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="chevron_left"
                :to="anterior"
                :disable="!anterior"
              >
                <q-tooltip>Período anterior</q-tooltip>
              </q-btn>
              <div class="col text-center text-subtitle1 ellipsis">
                {{ textoPeriodo(periodo) }}
                <span class="text-caption text-grey-7">· {{ subtituloPeriodo }}</span>
              </div>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="chevron_right"
                :to="seguinte"
                :disable="!seguinte"
              >
                <q-tooltip>Período seguinte</q-tooltip>
              </q-btn>
              <q-btn
                v-if="rh && rescisaoNoPeriodo"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="receipt_long"
                class="q-ml-sm"
                @click="relatorioRescisao()"
              >
                <q-tooltip>Relatório da rescisão, para o contador</q-tooltip>
              </q-btn>
              <template v-if="rh && comPonto">
                <q-btn
                  v-if="podeEnviar"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="send"
                  class="q-ml-sm"
                  :disable="sPonto.salvando"
                  @click="enviarParaAssinar()"
                >
                  <q-tooltip>Enviar para assinar</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="fechamento"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="lock_open"
                  class="q-ml-sm"
                  :disable="sPonto.salvando || !!periodo.fechado"
                  @click="reabrirPonto()"
                >
                  <q-tooltip>
                    {{ periodo.fechado ? 'Reabra antes o ponto do período' : 'Reabrir o ponto' }}
                  </q-tooltip>
                </q-btn>
                <q-btn
                  v-else
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="lock"
                  class="q-ml-sm"
                  :disable="sPonto.salvando || !!naoFecha"
                  @click="fecharPonto()"
                >
                  <q-tooltip>{{ naoFecha || 'Fechar o ponto' }}</q-tooltip>
                </q-btn>
              </template>
              <q-btn
                v-if="comPonto"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="print"
                class="q-ml-sm"
                @click="espelho()"
              >
                <q-tooltip>Espelho de ponto</q-tooltip>
              </q-btn>
            </div>

            <!-- AVISO DE CIENTE: só para o próprio -->
            <q-card
              v-if="ponto.proprio && cientesPendentes.length"
              flat
              class="bg-orange-1 q-mb-md"
            >
              <q-item>
                <q-item-section avatar>
                  <q-icon name="notifications_active" color="orange-8" size="32px" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-weight-medium">
                    {{
                      cientesPendentes.length === 1
                        ? 'Você tem 1 ciente para assinar'
                        : `Você tem ${cientesPendentes.length} cientes para assinar`
                    }}
                  </q-item-label>
                  <q-item-label caption>Confira e assine tudo de uma vez</q-item-label>
                </q-item-section>
              </q-item>
              <div class="row justify-end q-px-md q-pb-md">
                <q-btn
                  unelevated
                  no-caps
                  color="orange-8"
                  icon="draw"
                  label="Conferir e assinar"
                  v-bind="linkCiente(primeiroCiente)"
                  @click="abrirCiente(primeiroCiente)"
                />
              </div>
            </q-card>

            <!-- ESCALA -->
            <div class="row q-col-gutter-md q-mb-md">
              <div class="col-6 col-sm-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Próxima folga</div>
                  <div class="text-h6 text-green-7">
                    {{ ponto.escala.proximafolga ? textoDiaCurto(ponto.escala.proximafolga) : '—' }}
                  </div>
                  <div class="text-caption text-grey-7">{{ diasAteFolga || 'não publicada' }}</div>
                </q-card>
              </div>
              <div class="col-6 col-sm-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Folgas no período</div>
                  <div class="text-h6">
                    {{ ponto.escala.folgastiradas }} de {{ ponto.escala.folgas }}
                  </div>
                  <div class="text-caption text-grey-7">com os domingos</div>
                </q-card>
              </div>
              <div class="col-12 col-sm-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Ciente</div>
                  <div
                    class="text-h6"
                    :class="cientesPendentes.length ? 'text-orange-8' : 'text-green-7'"
                  >
                    {{ cientesPendentes.length ? `Falta ${cientesPendentes.length}` : 'Em dia' }}
                  </div>
                  <div class="text-caption text-grey-7">
                    {{ cientesPendentes.length ? 'assinar' : 'tudo assinado' }}
                  </div>
                </q-card>
              </div>
            </div>

            <!-- PONTO: o período até ontem -->
            <div v-if="comPonto" class="row q-col-gutter-md q-mb-md">
              <div v-if="gestor" class="col-12 col-sm">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Batida ímpar</div>
                  <div class="text-h6" :class="diasImpares.length ? 'text-orange-8' : ''">
                    {{ diasImpares.length }}
                  </div>
                  <div class="text-caption text-grey-7 q-px-sm">
                    {{ diasImpares.map((d) => formataData(d.data, 0)).join(', ') || 'nenhuma' }}
                  </div>
                </q-card>
              </div>
              <div class="col-6 col-sm">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Trabalhadas</div>
                  <div class="text-h6">{{ formataHora(resumoPonto.trabalhado) }}</div>
                  <div class="text-caption text-grey-7">
                    de {{ formataHora(resumoPonto.carga) }} na escala
                  </div>
                  <div v-if="resumoPonto.abonado" class="text-caption text-grey-7">
                    {{ formataHora(resumoPonto.abonado) }} abonadas
                  </div>
                </q-card>
              </div>
              <div class="col-6 col-sm">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Banco de horas</div>
                  <template v-if="banco">
                    <div class="text-h6" :class="corSaldo(banco.saldo)">
                      {{ formataSaldo(banco.saldo) }}
                    </div>
                    <div class="text-caption text-grey-7">
                      {{ formataSaldo(banco.estemes) }} este mês
                    </div>
                    <div v-if="banco.mespassado !== null" class="text-caption text-grey-7">
                      {{ formataSaldo(banco.mespassado) }} mês passado
                    </div>
                  </template>
                  <template v-else>
                    <div class="text-h6 text-grey-5">—</div>
                    <div class="text-caption text-grey-7">
                      {{ col.bancohoras ? 'ainda sem saldo' : 'sem acordo de banco' }}
                    </div>
                  </template>
                </q-card>
              </div>
              <div class="col-6 col-sm">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Hora extra</div>
                  <div class="text-h6" :class="resumoPonto.extra ? 'text-blue-8' : ''">
                    {{ formataHora(resumoPonto.extra) }}
                  </div>
                  <div
                    v-for="[pct, min] in resumoPonto.extras"
                    :key="pct"
                    class="text-caption text-grey-7"
                  >
                    {{ formataHora(min) }} {{ pct }}%
                  </div>
                </q-card>
              </div>
              <div class="col-6 col-sm">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Horas falta</div>
                  <div class="text-h6" :class="resumoPonto.horasFalta ? 'text-negative' : ''">
                    {{ formataHora(resumoPonto.horasFalta) }}
                  </div>
                  <div v-if="resumoPonto.diasFalta" class="text-caption text-grey-7">
                    {{ resumoPonto.diasFalta }}
                    {{ resumoPonto.diasFalta === 1 ? 'dia faltado' : 'dias faltados' }}
                  </div>
                  <div v-if="resumoPonto.dsr" class="text-caption text-grey-7">
                    desconta {{ formataHora(resumoPonto.dsr) }} DSR
                  </div>
                </q-card>
              </div>
            </div>

            <!-- BANCO DE HORAS ao lado dos CIENTES -->
            <div v-if="banco || ponto.cientes.length" class="row q-col-gutter-md q-mb-md">
              <div v-if="banco" class="col-12 col-sm-6">
                <q-card bordered flat class="full-height">
                  <q-item-label header class="row items-center no-wrap q-pr-sm">
                    <div class="col">
                      Banco de horas
                      <div class="text-caption text-grey-6">{{ textoBanco }}</div>
                    </div>
                    <template v-if="rh">
                      <q-btn
                        v-if="banco.fechamento"
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="lock_open"
                        @click="desfazerFechamento()"
                      >
                        <q-tooltip>
                          Desfazer o fechamento de {{ formataData(banco.fechamento.data, 0) }}
                        </q-tooltip>
                      </q-btn>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="lock"
                        @click="novoFechamento()"
                      >
                        <q-tooltip>Fechar o banco</q-tooltip>
                      </q-btn>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="primary"
                        icon="add"
                        @click="novoAjuste()"
                      >
                        <q-tooltip>Lançar ajuste</q-tooltip>
                      </q-btn>
                    </template>
                  </q-item-label>
                  <div class="q-px-md q-pb-md">
                    <div v-if="banco.aviso" class="text-caption text-orange-8 q-pb-xs">
                      <q-icon name="warning" size="14px" /> {{ banco.aviso }}
                    </div>
                    <div class="row justify-between q-py-xs text-grey-8">
                      <span>Saldo em {{ formataData(somaDias(periodo.inicioponto, -1), 0) }}</span>
                      <span>{{ formataSaldo(banco.saldoanterior) }}</span>
                    </div>
                    <q-separator class="q-my-xs" />
                    <div
                      v-for="(l, k) in extrato"
                      :key="k"
                      class="row no-wrap items-center justify-between q-py-xs"
                      :class="l.ajuste ? '' : 'cursor-pointer'"
                      @click="l.ajuste ? null : abrirDia(l.data)"
                    >
                      <span class="ellipsis" :class="l.ajuste ? 'text-primary' : ''">
                        {{ l.titulo }}
                        <template v-if="l.ajuste"> · {{ l.motivo || l.nome }}</template>
                        <q-tooltip v-if="l.ajuste">
                          {{ l.nome }}<template v-if="l.usuario"> · {{ l.usuario }}</template>
                          <template v-if="l.motivo"> · {{ l.motivo }}</template>
                        </q-tooltip>
                      </span>
                      <span class="row no-wrap items-center q-ml-md">
                        <span :class="corSaldo(l.minutos)">{{ formataSaldo(l.minutos) }}</span>
                        <q-btn
                          v-if="rh && (l.tipo === 'A' || l.tipo === 'I')"
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="delete"
                          class="q-ml-xs"
                          @click.stop="excluirLancamento(l)"
                        >
                          <q-tooltip>Excluir</q-tooltip>
                        </q-btn>
                      </span>
                    </div>
                    <div v-if="!extrato.length" class="text-grey-6 q-py-xs">
                      Nenhum dia mexeu no banco neste período
                    </div>
                    <q-separator class="q-my-xs" />
                    <div class="row justify-between q-py-xs text-weight-medium">
                      <span>
                        {{
                          ateBanco === diaHoje
                            ? 'Saldo hoje'
                            : `Saldo em ${formataData(ateBanco, 0)}`
                        }}
                      </span>
                      <span :class="corSaldo(banco.saldo)">{{ formataSaldo(banco.saldo) }}</span>
                    </div>
                  </div>
                </q-card>
              </div>

              <div class="col-12 col-sm-6">
                <q-card bordered flat class="full-height">
                  <q-item-label header>{{
                    ponto.proprio ? 'Meus cientes' : 'Cientes'
                  }}</q-item-label>
                  <q-list separator>
                    <q-item
                      v-for="c in ponto.cientes"
                      :key="c.tipo + c.cod"
                      clickable
                      v-bind="linkCiente(c)"
                      @click="abrirCiente(c)"
                    >
                      <q-item-section avatar>
                        <q-icon
                          :name="c.assinado ? 'check' : 'schedule'"
                          :color="c.assinado ? 'green-6' : 'orange-8'"
                        />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label class="ellipsis-2-lines">{{ c.descricao }}</q-item-label>
                        <q-item-label caption>
                          <template v-if="c.assinado">
                            Assinado em {{ formataTimestamp(c.assinado) }}
                          </template>
                          <template v-else>Falta assinar</template>
                        </q-item-label>
                      </q-item-section>
                      <q-item-section v-if="c.link && !ponto.proprio" side>
                        <div class="row items-center no-wrap">
                          <q-btn
                            flat
                            dense
                            round
                            size="sm"
                            color="grey-7"
                            icon="content_copy"
                            @click.stop.prevent="copiarMensagem(c)"
                          >
                            <q-tooltip>Copiar a mensagem para o WhatsApp</q-tooltip>
                          </q-btn>
                          <q-btn
                            flat
                            dense
                            round
                            size="sm"
                            color="grey-7"
                            icon="qr_code_2"
                            @click.stop.prevent="qrEspelho = c.cod"
                          >
                            <q-tooltip>Mostrar o QR code</q-tooltip>
                          </q-btn>
                        </div>
                      </q-item-section>
                    </q-item>
                    <q-item v-if="!ponto.cientes.length">
                      <q-item-section class="text-grey-7">Nenhum ciente pedido</q-item-section>
                    </q-item>
                  </q-list>
                </q-card>
              </div>
            </div>

            <!-- SEMANAS: um card por semana; cada dia é uma linha com a régua -->
            <q-card v-for="s in semanas" :key="s.inicio" bordered flat class="q-mb-md">
              <q-item-label header class="row items-center no-wrap">
                <span class="ellipsis">{{ s.titulo }}</span>
                <q-space />
                <q-badge
                  v-if="ponto.escala.mudou?.[s.inicio]"
                  color="orange-8"
                  :label="`mudou em ${formataData(ponto.escala.mudou[s.inicio], 0)}`"
                  class="q-mr-sm"
                />
                <q-badge
                  v-if="s.faltaCiente"
                  outline
                  color="orange-8"
                  label="falta assinar"
                  class="q-mr-sm"
                />
                <q-badge
                  v-if="s.info?.dsr === 'desconta'"
                  color="red-5"
                  label="DSR descontado"
                  class="q-mr-sm"
                />
                <span v-if="s.trabalhado || s.saldo" class="text-caption text-grey-8 text-no-wrap">
                  {{ formataHora(s.trabalhado) }}
                  <span :class="corSaldo(s.saldo)">{{ s.saldo ? formataSaldo(s.saldo) : '' }}</span>
                </span>
              </q-item-label>

              <!-- as horas, alinhadas com a régua -->
              <div class="row no-wrap items-end q-px-md">
                <div class="col-auto" style="width: 52px"></div>
                <div class="col">
                  <ReguaHoras :ini="faixa.ini" :fim="faixa.fim" />
                </div>
                <div class="col-auto" style="width: 64px"></div>
              </div>

              <template v-for="(d, i) in s.dias" :key="d.data">
                <q-separator v-if="i" />
                <div
                  class="row no-wrap items-center q-px-md q-py-xs cursor-pointer"
                  :class="d.data === diaHoje ? 'bg-blue-1' : ''"
                  @click="abrirDia(d.data)"
                >
                  <div class="col-auto" style="width: 52px">
                    <div class="text-caption text-grey-7">
                      {{ formataDiaSemana(d.data).charAt(0).toUpperCase()
                      }}{{ formataDiaSemana(d.data).slice(1) }}
                    </div>
                    <div class="text-h6" style="line-height: 1.1">{{ d.data.slice(8, 10) }}</div>
                  </div>
                  <div class="col overflow-hidden">
                    <ReguaPonto
                      :trechos="trechosDia(d)"
                      :batidas="d.batidas"
                      :ini="faixa.ini"
                      :fim="faixa.fim"
                      :agora="agoraDoDia(d)"
                      :texto="textoDia(d)"
                      :cor-texto="corTextoDia(d)"
                    />
                    <div v-if="ocorrencias(d).length" class="text-caption ellipsis">
                      <template v-for="(o, k) in ocorrencias(d)" :key="k">
                        <span v-if="k" class="text-grey-6"> · </span>
                        <router-link v-if="o.to" :to="o.to" :class="o.cls" @click.stop>
                          <q-icon v-if="o.alerta" name="warning" color="orange-8" size="13px" />
                          {{ o.texto }}
                        </router-link>
                        <span v-else :class="o.cls">
                          <q-icon v-if="o.alerta" name="warning" color="orange-8" size="13px" />
                          {{ o.texto }}
                        </span>
                      </template>
                    </div>
                  </div>
                  <div class="col-auto text-right" style="width: 64px">
                    <div>{{ trabDia(d) }}</div>
                    <div class="text-caption" :class="saldoDia(d).cls">
                      {{ saldoDia(d).texto }}
                    </div>
                  </div>
                </div>
              </template>
            </q-card>

            <div class="text-caption text-grey-7 q-mb-md">
              <span class="bg-blue-2 text-blue-10 q-px-xs">escala</span>
              <span class="bg-blue-8 text-white q-px-xs q-ml-xs">batida</span>
              <span class="bg-green-6 text-white q-px-xs q-ml-xs">passou da escala</span>
              <span class="bg-red-5 text-white q-px-xs q-ml-xs">atraso ou falta</span>
              <span class="bg-orange-4 q-px-xs q-ml-xs">falta a saída</span>
              <span class="q-ml-sm"><span class="text-italic">12:00</span> digitada à mão</span>
              <span class="q-ml-sm">
                <span
                  class="bg-grey-10 q-mr-xs"
                  style="display: inline-block; width: 2px; height: 10px"
                ></span
                >agora
              </span>
              <br />
              À direita de cada dia, as horas trabalhadas e o saldo; no título da semana, os da
              semana. Toque no dia para abrir a janela do dia.
            </div>
          </template>
        </div>

        <!-- LANÇAR AJUSTE (RH) -->
        <q-dialog v-model="dialogAjuste">
          <q-card flat style="width: 400px; max-width: 95vw">
            <q-form @submit.prevent="lancarAjuste()">
              <q-item-label header class="text-h6">Lançar ajuste no banco</q-item-label>
              <q-card-section class="q-pt-none">
                <div class="row q-col-gutter-md">
                  <div class="col-12">
                    <q-option-group
                      v-model="ajuste.sinal"
                      inline
                      :options="[
                        { label: 'Somar ao banco', value: 1 },
                        { label: 'Diminuir do banco', value: -1 },
                      ]"
                    />
                  </div>
                  <div class="col-6">
                    <MgInputData
                      v-model="ajuste.data"
                      type="date"
                      label="Data"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-6">
                    <MgInput
                      v-model="ajuste.horas"
                      label="Horas"
                      autofocus
                      input-class="text-right"
                      hint="1:30"
                      :rules="[horasValidas]"
                    />
                  </div>
                  <div class="col-12">
                    <MgInput
                      v-model="ajuste.motivo"
                      label="Motivo"
                      autogrow
                      maxlength="150"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-12">
                    <q-checkbox
                      v-model="ajuste.inicial"
                      label="É o saldo inicial, trazido do controle de antes"
                    />
                  </div>
                  <div v-if="textoAjuste" class="col-12 text-caption text-grey-7">
                    {{ textoAjuste }}
                  </div>
                </div>
              </q-card-section>
              <q-card-actions align="right">
                <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
                <q-btn
                  flat
                  label="Lançar"
                  color="primary"
                  type="submit"
                  :loading="sPonto.salvando"
                  :disable="sPonto.salvando"
                />
              </q-card-actions>
            </q-form>
          </q-card>
        </q-dialog>

        <!-- FECHAR O BANCO (RH) -->
        <q-dialog v-model="dialogFechar">
          <q-card flat style="width: 400px; max-width: 95vw">
            <q-form @submit.prevent="fecharBanco()">
              <q-item-label header class="text-h6">Fechar o banco</q-item-label>
              <q-card-section class="q-pt-none">
                <div class="row q-col-gutter-md">
                  <div class="col-12">
                    <MgInputData
                      v-model="fechar.data"
                      type="date"
                      label="Fechar até"
                      autofocus
                      hint="Fim de um período fechado, ou o dia da rescisão; o banco seguinte começa no dia depois"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-12">
                    <q-card bordered flat class="q-py-sm text-center">
                      <div class="text-caption text-grey-7">
                        Saldo em {{ formataData(fechar.data, 0) }}
                      </div>
                      <div class="text-h6" :class="corSaldo(saldoFechar)">
                        {{ formataSaldo(saldoFechar) }}
                      </div>
                      <div class="text-caption text-grey-7 q-px-sm">{{ textoFechar }}</div>
                    </q-card>
                  </div>
                  <div v-if="!rescisaoFechar" class="col-12">
                    <q-option-group v-model="fechar.negativo" :options="opcoesFechar" />
                  </div>
                </div>
              </q-card-section>
              <q-card-actions align="right">
                <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
                <q-btn
                  flat
                  label="Fechar"
                  color="primary"
                  type="submit"
                  :loading="sPonto.salvando"
                  :disable="sPonto.salvando"
                />
              </q-card-actions>
            </q-form>
          </q-card>
        </q-dialog>

        <DialogDia
          v-model="dialogDia"
          :codcolaborador="codcolaborador"
          :data="dataAberta"
          @alterou="carregar"
        />
        <DialogCiente
          v-model="dialogCiente"
          :codescalaciente="codescalaciente"
          @assinou="carregar"
        />
        <DialogQrAssinatura v-model="qrEspelho" @update:model-value="fechouQr" />
      </q-page>
    </template>
  </MGLayout>
</template>
