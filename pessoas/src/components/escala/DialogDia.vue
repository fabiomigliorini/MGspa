<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { escalaStore } from 'stores/escala'
import { pontoStore } from 'stores/ponto'
import { formataData, formataDiaSemana, formataTimestamp } from '@components/formatters'
import { agora, hoje, paraDate } from '@components/utils/datas'
import { minutosHorario, nomeCurto, textoHorario, textoSemana } from 'src/utils/escala'
import {
  TIPOS_ATESTADO,
  classeBatida,
  comSinal,
  corSaldo,
  formataHora,
  formataSaldo,
  nomeTotalizador,
  paraMinutos,
  textoBatida,
  tipoAtestado,
} from 'src/utils/ponto'
import DialogAlterarDia from 'components/escala/DialogAlterarDia.vue'
import DialogBatida from 'components/ponto/DialogBatida.vue'
import DialogContasDia from 'components/ponto/DialogContasDia.vue'
import ReguaPonto from 'components/ponto/ReguaPonto.vue'
import ReguaHoras from 'components/ponto/ReguaHoras.vue'

// O dia de um colaborador na escala (doc-10): o que está marcado, o que mudou,
// o ciente e, depois da data, se tirou a folga. Daqui se troca a folga com um colega.
//
// Escala e ponto numa janela só (TASK-316): em cima, o ponto do dia (a régua, as
// contas e as batidas, uma por linha, com a origem); embaixo, o que falta decidir
// (atestado ou abono, DSR, batida ímpar, diária). Só o RH inclui e exclui batida.
// O colaborador vê a mesma janela, sem os botões e sem as perguntas.
//
// Escala e batida lado a lado (TASK-336): uma tabela com uma linha por entrada e saída,
// a coluna Escala e a coluna Batida. As batidas entram sempre na ordem do horário, sem
// amarrar à linha. Cada alteração abre uma janelinha por cima desta e grava na hora: o
// trecho da escala, Trabalha/Folga/Feriado, o padrão, o lugar do dia, a batida (incluir,
// alterar a incluída, tirar da conta a do relógio) e as contas do dia (o RH divide o
// saldo entre banco, hora extra e desconto).

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codcolaborador: { type: Number, default: null },
  data: { type: String, default: null },
})
const emit = defineEmits(['update:modelValue', 'alterou'])

const $q = useQuasar()
const sEscala = escalaStore()
const sPonto = pontoStore()

const det = ref(null)
const modo = ref('ver')
const troca = ref({ codcolaboradortroca: null, motivo: '' })

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const carregar = async () => {
  det.value = await sEscala.detalheDia(props.codcolaborador, props.data)
  // sem o dia (o aviso já saiu), a janela fecha em vez de ficar carregando
  if (!det.value) emit('update:modelValue', false)
}

watch(
  () => props.modelValue,
  (v) => {
    if (!v) return
    det.value = null
    modo.value = 'ver'
    limparForm()
    carregar()
  },
)

const titulo = computed(() => {
  if (!det.value) return ''
  const d = det.value.data
  return `${nomeCurto(det.value.nome)} · ${formataDiaSemana(d, false)}, ${formataData(d, 0)}`
})

const publicada = computed(() => det.value?.semana?.status === 'P')

const textoSemanaEscala = computed(() => {
  if (!det.value?.semana) return 'Sem escala neste dia'
  return publicada.value ? 'Semana publicada' : 'Rascunho'
})

const domingo = computed(() => det.value && paraDate(det.value.data).getDay() === 0)

const textoDoDia = computed(() => {
  const d = det.value?.dia
  if (!d) return 'Sem escala neste dia'
  if (d.tipo === 'F') return 'Folga'
  if (d.tipo === 'H') return 'Feriado'
  const turnos = d.turnos || []
  const fora = turnos.some((t) => t.codunidadenegocio !== det.value.codunidadenegocio)
    ? ' · em outra unidade'
    : turnos.some((t) => t.codsetor !== det.value.codsetor)
      ? ' · em outro setor'
      : ''
  return (textoHorario(d.horario) || 'Trabalho') + fora
})

// alterado depois de publicado, com menos de 10 dias de antecedência
const ultimaAntecedencia = computed(() => {
  const d = det.value?.dia
  return d?.alterada && d.antecedencia !== null && d.antecedencia < 10 ? d.antecedencia : null
})

const podeTrocar = computed(
  () => det.value?.podeeditar && det.value?.dia?.tipo === 'F' && !domingo.value,
)

// Batidas do relógio (TASK-309) e do dispositivo (TASK-313) no dia
const textoRelogios = computed(() => {
  const r = det.value?.batidas?.relogios || []
  const d = det.value?.batidas?.dispositivos || []
  const partes = []
  if (r.length || !d.length) partes.push((r.length > 1 ? 'relógios ' : 'relógio ') + r.join(' e '))
  if (d.length) partes.push((d.length > 1 ? 'dispositivos ' : 'dispositivo ') + d.join(' e '))
  return partes.join(' e no ')
})

const folgaComBatida = computed(() => det.value?.dia?.tipo === 'F' && !!det.value?.batidas)

const batidaImpar = computed(
  () => det.value?.passou && (det.value?.batidas?.horas.length || 0) % 2 === 1,
)

// --- o ponto do dia (TASK-316) ---

// PontoVisaoService::dia: null antes do início do ponto
const ponto = computed(() => det.value?.ponto || null)
const pdia = computed(() => ponto.value?.dia || null)

const subtitulo = computed(() =>
  [det.value?.cargo, pdia.value?.escala?.unidade || det.value?.setor].filter(Boolean).join(' · '),
)

// minutos de agora: o dia que passou vem inteiro, o futuro sem nada
const agoraRegua = computed(() => {
  const d = det.value?.data
  if (!d) return 1440
  if (d < hoje()) return 1440
  if (d > hoje()) return -1
  return paraMinutos(agora().slice(11, 16))
})

const trechosRegua = computed(() => det.value?.dia?.horario || pdia.value?.escala?.horario || [])

const batidasRegua = computed(() => pdia.value?.batidas || det.value?.batidas?.horas || [])

// folga, feriado e afastamento: a barra inteira com o motivo
const textoRegua = computed(() => {
  if (det.value?.afastamento) return det.value.afastamento
  const d = det.value?.dia
  if (!d) return 'Sem escala'
  if (d.tipo === 'F') return 'Folga'
  if (d.tipo === 'H') return 'Feriado'
  return null
})

const corRegua = computed(() => {
  if (det.value?.afastamento) return 'bg-purple-2 text-purple-10'
  if (det.value?.dia?.tipo === 'F') return 'bg-green-2 text-green-10'
  return 'bg-grey-5 text-grey-9'
})

// a régua vai das 7h às 19h e cresce para caber a escala e as batidas
const faixaRegua = computed(() => {
  const mins = [
    ...trechosRegua.value.flat().map(paraMinutos),
    ...batidasRegua.value.map((b) => (typeof b === 'string' ? paraMinutos(b) : b.min)),
  ]
  if (!mins.length) return { ini: 7, fim: 19 }
  return {
    ini: Math.min(7, Math.floor(Math.min(...mins) / 60)),
    fim: Math.min(24, Math.max(19, Math.ceil(Math.max(...mins) / 60))),
  }
})

const mostraContas = computed(() => !!pdia.value && !pdia.value.futuro)

// os totalizadores do dia, quantos tiver: os do saldo e os à parte
const totalizadoresSaldo = computed(() => (pdia.value?.totalizadores || []).filter((t) => t.saldo))
const totalizadoresParte = computed(() => (pdia.value?.totalizadores || []).filter((t) => !t.saldo))

const textoTotalizador = (t) =>
  comSinal(t.totalizador) ? formataSaldo(t.minutos) : formataHora(t.minutos)

const corTotalizador = (t) => {
  if (t.totalizador === 'banco') return corSaldo(t.minutos)
  if (t.totalizador === 'extra') return 'text-blue-8'
  if (t.totalizador === 'abono' || t.totalizador === 'desconsiderado') return 'text-grey-7'
  return 'text-negative'
}

// o RH corrige as contas do dia que têm conta (TASK-336)
const podeCorrigir = computed(() => !!ponto.value?.rh && !!pdia.value?.correcao)

const legendaContas = computed(() => {
  const d = pdia.value
  if (!d) return ''
  const c = d.correcao
  if (c?.mudou) return 'As batidas mudaram depois da correção do RH: corrija de novo'
  return c?.corrigida ? `Corrigido por ${c.usuario}` : ''
})

const corLegendaContas = computed(() =>
  pdia.value?.correcao?.mudou ? 'text-orange-8' : 'text-grey-7',
)

const textoSaldoDia = computed(() => {
  if (pdia.value?.falta) return 'falta'
  if (pdia.value?.impar) return '?'
  return formataSaldo(pdia.value?.saldo)
})

const corSaldoDia = computed(() => {
  if (pdia.value?.falta) return 'text-negative'
  if (pdia.value?.impar) return 'text-orange-8'
  return corSaldo(pdia.value?.saldo)
})

// --- escala × batida (TASK-336) ---

// quem altera a escala do dia: o gerente da unidade ou o RH, fora do afastamento
const podeEscala = computed(() => !!det.value?.podeeditar && !det.value?.afastamento)

// trecho novo: no dia de trabalho ou no dia sem escala
const podeIncluirTrecho = computed(
  () => podeEscala.value && (!det.value?.dia || det.value.dia.tipo === 'T'),
)

// só o RH mexe nas batidas, no dia que já chegou
const podeBatida = computed(() => !!ponto.value?.rh && !pdia.value?.futuro)

const podeAtestado = computed(() => !!ponto.value?.ajusta && !pdia.value?.futuro)

const mesmoHorario = (a, b) => JSON.stringify(a || []) === JSON.stringify(b || [])

const podeUsarPadrao = computed(
  () =>
    podeEscala.value &&
    !!det.value?.padrao?.length &&
    (det.value?.dia?.tipo !== 'T' || !mesmoHorario(det.value.dia.horario, det.value.padrao)),
)

// algum turno fora do setor do cadastro
const foraDoCadastro = computed(() =>
  (det.value?.dia?.turnos || []).some((t) => t.codsetor !== det.value.codsetor),
)

// onde: a unidade e o setor de cada turno; sem turno, os do cadastro
const textoLugares = computed(() =>
  (det.value?.lugares || []).map((l) => `${l.unidade} · ${l.setor}`).join(' / '),
)

const validas = computed(() => (pdia.value?.batidas || []).filter((b) => b.tipo !== 'D'))

const foraDaConta = computed(() => (pdia.value?.batidas || []).filter((b) => b.tipo === 'D'))

// batida com usuário e senha que falta conferir nas Ocorrências do Ponto: só o RH abre a tela
const pendente = (b) => !!ponto.value?.rh && !!b.aconferir
const aConferir = computed(() => (pdia.value?.batidas || []).filter(pendente))

// Entrada 1, Saída 1…: a escala do dia ao lado das batidas que valem, na ordem do horário
const linhas = computed(() => {
  const trabalha = det.value?.dia?.tipo === 'T'
  const trechos = trabalha ? det.value.dia.horario || [] : []
  // no dia de trabalho, cada horário diferente do padrão mostra o padrão embaixo
  const padrao = trabalha ? det.value.padrao || [] : []
  const n = Math.max(trechos.length, padrao.length, Math.ceil(validas.value.length / 2))
  const ret = []
  let falta = imparDoDia.value
  for (let i = 0; i < n; i++) {
    for (const [k, tipo] of [
      [0, 'E'],
      [1, 'S'],
    ]) {
      const batida = validas.value.find((b) => b.tipo === tipo && b.par === i + 1) || null
      ret.push({
        chave: `${tipo}${i + 1}`,
        nome: `${tipo === 'E' ? 'Entrada' : 'Saída'} ${i + 1}`,
        trecho: trechos[i] ? i : null,
        escala: trechos[i]?.[k] || null,
        padrao: padrao[i]?.[k] || null,
        difere: padrao.length > 0 && (trechos[i]?.[k] || null) !== (padrao[i]?.[k] || null),
        batida,
        // a batida ímpar: o ? na primeira linha sem batida
        falta: !batida && falta,
      })
      if (!batida) falta = false
    }
  }
  return ret
})

// as horas da escala do dia de trabalho
const totalEscala = computed(() =>
  det.value?.dia?.tipo === 'T' ? minutosHorario(det.value.dia.horario || []) : 0,
)

// as horas entre as batidas: só os pares com entrada e saída
const totalBatida = computed(() => {
  let total = 0
  for (const e of validas.value.filter((b) => b.tipo === 'E')) {
    const s = validas.value.find((b) => b.tipo === 'S' && b.par === e.par)
    if (s) total += s.min - e.min
  }
  return total
})

// as janelinhas por cima desta: cada uma grava uma coisa só
const popBatida = ref({ aberto: false, batida: null })
const popContas = ref(false)
const popDia = ref({ aberto: false, acao: null })

// a batida abre os detalhes, com o que o RH faz com ela; sem batida, inclui
const abrirBatida = (batida = null) => {
  popBatida.value = { aberto: true, batida }
}

const abrirAlterar = (acao) => {
  popDia.value = { aberto: true, acao }
}

const gravouPopup = async () => {
  emit('alterou')
  await carregar()
}

// a origem da batida: incluída pelo RH, do dispositivo ou do relógio
const iconeBatida = (b) => {
  if (b.origem === 'I') return 'edit'
  if (b.origem === 'P') return 'smartphone'
  return 'fingerprint'
}

// batida ímpar no dia que passou: a linha do "?" diz o que falta
const textoFalta = computed(() => {
  const ultima = validas.value[validas.value.length - 1]
  return ultima?.tipo === 'E' ? 'Falta a saída' : 'Falta uma entrada ou uma saída'
})

// o atestado ou abono do dia; a batida e a escala se alteram nas janelinhas
const form = ref({})

const limparForm = () => {
  form.value = {
    motivo: null,
    tipo: 'atestado',
    emhoras: false,
    horainicio: null,
    horafim: null,
    arquivo: null,
  }
}

const voltar = () => {
  limparForm()
  modo.value = 'ver'
}

const feito = async (ret) => {
  if (!ret) return
  emit('alterou')
  await carregar()
  voltar()
}

// --- as ocorrências do dia e o DSR marcado no dia (TASK-375) ---

const ocorrencias = computed(() => pdia.value?.ocorrencias || [])

// falta de turno, chegou atrasado e saiu antes pesam; os limites da lei são aviso
const corOcorrencia = (o) => {
  if (o.ignorada) return 'text-grey-5'
  return o.aviso ? 'text-orange-8' : 'text-negative'
}

const textoOcorrencia = (o) => {
  if (o.ocorrencia === 'domingo') return o.detalhe || o.nome
  return o.detalhe ? `${o.nome} · ${o.detalhe}` : o.nome
}

// o RH ignora a ocorrência, ou ela volta a valer
const ignorarOcorrencia = async (o) => {
  if (await sPonto.ignorarOcorrencia(props.codcolaborador, props.data, o.ocorrencia, !o.ignorada)) {
    emit('alterou')
    carregar()
  }
}

// a marca do DSR no dia: o ponto marca na falta do dia e na de turno; o gerente desmarca,
// e o RH marca e desmarca em qualquer dia de trabalho, com o dia e o domingo abertos
// (TASK-381); fechado, só mostra
const mostraDsr = computed(() => {
  const d = pdia.value
  if (!d || !ponto.value) return false
  if (d.dsrsugerido || d.descontadsr || d.dsrdecisao !== null) return true
  return !!ponto.value.podedsr && (d.situacao === 'trabalho' || d.trabalhado > 0)
})

// "falta de turno qui 17/12, falta do dia sex 18/12"
const textoMarcados = (lista) =>
  lista
    .map((m) => {
      const dia = `${formataDiaSemana(m.data)} ${formataData(m.data, 0)}`
      if (m.motivo === 'falta') return `falta do dia ${dia}`
      if (m.motivo === 'turno') return `falta de turno ${dia}`
      return `marcado em ${dia}`
    })
    .join(', ')

const textoDsrDia = computed(() => {
  const d = pdia.value
  const partes = []
  if (d.dsrdecisao !== null) {
    partes.push(`${d.dsrdecisao ? 'Marcado' : 'Desmarcado'} por ${d.dsrusuario || '—'}`)
  } else if (d.dsrsugerido) {
    partes.push(`O ponto marcou pela ${d.falta ? 'falta do dia' : 'falta de turno'}`)
  } else {
    partes.push('Horas falta e atraso não descontam')
  }
  const s = ponto.value?.semana
  const outros = (s?.marcados || []).filter((m) => m.data !== props.data)
  if (!d.descontadsr && s?.dsr === 'desconta') {
    partes.push(
      outros.length ? `a semana desconta pela ${textoMarcados(outros)}` : 'a semana desconta',
    )
  }
  if (ponto.value?.dsrfechado) partes.push('o período do domingo está fechado')
  return partes.join(' · ')
})

const decidirDsr = async (desconta) => {
  if (await sPonto.dsr(props.codcolaborador, props.data, desconta)) {
    emit('alterou')
    carregar()
  }
}

const desfazerDsr = async () => {
  if (await sPonto.desfazerDsr(props.codcolaborador, props.data)) {
    emit('alterou')
    carregar()
  }
}

// no domingo, o DSR descontado da semana e o que descontou
const dsrDomingo = computed(() => {
  const s = ponto.value?.semana
  return s && props.data === s.fim && s.dsr === 'desconta' ? s : null
})

// --- o que falta decidir: batida ímpar e diária ---

const atrasoDoDia = computed(() =>
  !pdia.value?.falta && pdia.value?.atraso > 0 && !pdia.value?.tolerancia ? pdia.value.atraso : 0,
)

const imparDoDia = computed(() => !!pdia.value?.impar && !pdia.value?.futuro)

// diária de CLT com batida: as horas ficam com a diária ou entram no ponto
const textoDiaria = computed(() => {
  const p = pdia.value?.diaria?.ponto
  if (p === 'D') return 'As horas ficam com a diária, fora do ponto'
  if (p === 'P') return 'As horas entram no ponto'
  return 'As horas ficam com a diária ou entram no ponto?'
})

const decidirDiaria = async (p) => {
  if (await sPonto.diaria(pdia.value.diaria.coddiaria, p)) {
    emit('alterou')
    carregar()
  }
}

const temDecisao = computed(
  () => !!ponto.value && ponto.value.ajusta && (imparDoDia.value || !!pdia.value?.diaria),
)

// atestado ou abono do dia, com a foto do documento
const comDocumento = computed(() => ['atestado', 'filho', 'vestibular'].includes(form.value.tipo))
const podeHoras = computed(() => form.value.tipo !== 'amamentacao')

const pedirAtestado = () => {
  limparForm()
  // o atraso se abona em horas; a falta, com o atestado do dia inteiro
  if (atrasoDoDia.value) {
    form.value.tipo = 'abono'
    form.value.emhoras = true
  }
  modo.value = 'atestado'
}

const salvarAtestado = async () => {
  const f = form.value
  const horas = podeHoras.value && f.emhoras
  const ret = await sPonto.salvarAtestado(
    null,
    {
      codcolaborador: props.codcolaborador,
      tipo: f.tipo,
      inicio: props.data,
      fim: props.data,
      horainicio: horas ? f.horainicio : null,
      horafim: horas ? f.horafim : null,
      motivo: f.motivo,
    },
    comDocumento.value ? f.arquivo : null,
  )
  feito(ret)
}

const excluirAbono = (a) => {
  $q.dialog({
    title: 'Excluir abono',
    message: a.horainicio
      ? `Excluir o abono das ${a.horainicio} às ${a.horafim}?`
      : 'Excluir o abono do dia?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => feito(await sPonto.excluirAtestado(a.codatestado)))
}

const horaValida = (v) => /^([01]\d|2[0-3]):[0-5]\d$/.test(v || '') || 'Hora inválida'
const depoisDoInicio = (v) =>
  !form.value.horainicio || (v || '') > form.value.horainicio || 'Antes do início'
const motivoAbono = (v) => form.value.tipo !== 'abono' || !!v || 'Diga o motivo do abono'

// --- alterar o dia ---

const opcoesTipo = [
  { value: 'T', label: 'Trabalha' },
  { value: 'F', label: 'Folga' },
  { value: 'H', label: 'Feriado' },
]

// --- trocar a folga ---

const opcoesColegas = computed(() =>
  (det.value?.colegas || []).map((c) => ({
    value: c.codcolaborador,
    label: c.nome,
    caption: c.folga ? `folga ${c.texto}` : 'sem folga de segunda a sábado',
    disable: !c.folga || c.folga === props.data,
  })),
)

const trocar = () => {
  troca.value = { codcolaboradortroca: null, motivo: '' }
  modo.value = 'trocar'
}

const salvarTroca = async () => {
  const ret = await sEscala.trocar({
    codcolaborador: props.codcolaborador,
    data: props.data,
    codcolaboradortroca: troca.value.codcolaboradortroca,
    motivo: troca.value.motivo,
  })
  if (ret) {
    emit('alterou')
    await carregar()
    modo.value = 'ver'
  }
}

// --- Paga ou Folga no domingo e no feriado trabalhados (TASK-312) ---

const comp = computed(() => det.value?.compensacao || {})

// Trabalhou no domingo ou feriado: escalado para trabalhar ou bateu ponto
const pedeCompensacao = computed(
  () =>
    !!det.value?.dia &&
    !!comp.value.descanso &&
    (det.value.dia.tipo === 'T' || !!det.value.batidas),
)

const textoCompensacao = computed(() => {
  const c = comp.value
  if (c.compensacao === 'P') {
    return c.descanso === 'o feriado' ? 'Paga em dobro' : 'Paga com 110%'
  }
  if (c.compensacao === 'F') return 'Folga a mais'
  return `Trabalhou ${c.descanso}: Paga ou Folga?`
})

const legendaCompensacao = computed(() => {
  const c = comp.value
  if (c.compensacao === 'F') {
    return c.compensadapor
      ? `Compensada na folga de ${formataData(c.compensadapor, 0)}`
      : `A folga a mais vem até ${formataData(c.prazo, 0)}`
  }
  if (c.compensacao === 'P') return 'Todas as horas do dia na folha, nada no banco'
  return 'O ponto espera a decisão para fechar o mês'
})

const marcarCompensacao = async (c) => {
  if (await sPonto.compensacao(det.value.dia.codpontodia, c)) {
    emit('alterou')
    carregar()
  }
}

// Na folga: qual domingo ou feriado trabalhado ela compensa
const marcarCompensada = async (cod) => {
  if (await sPonto.compensada(det.value.dia.codpontodia, cod)) {
    emit('alterou')
    carregar()
  }
}

const textoDescanso = (o) =>
  `${o.descanso === 'o feriado' ? 'feriado' : 'domingo'} ${formataData(o.data, 0)}`

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
</script>

<template>
  <q-dialog v-model="aberto">
    <!-- título e botões fixos; só o meio rola, e a barra não come o canto do card -->
    <q-card flat class="column no-wrap" style="width: 700px; max-width: 90vw">
      <q-item-label header class="text-h6 ellipsis" :class="subtitulo ? 'q-pb-none' : ''">
        {{ titulo }}
      </q-item-label>
      <div v-if="subtitulo" class="text-caption text-grey-7 q-px-md q-pb-sm ellipsis">
        {{ subtitulo }}
      </div>
      <q-separator inset />

      <div v-if="!det" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>

      <!-- VER -->
      <template v-else-if="modo === 'ver'">
        <div class="col scroll">
          <!-- A BARRA DO DIA: a mesma da linha da tela do dia e da do colaborador -->
          <div class="q-pa-md">
            <ReguaHoras :ini="faixaRegua.ini" :fim="faixaRegua.fim" />
            <ReguaPonto
              :trechos="trechosRegua"
              :batidas="batidasRegua"
              :ini="faixaRegua.ini"
              :fim="faixaRegua.fim"
              :agora="agoraRegua"
              :texto="textoRegua"
              :cor-texto="corRegua"
            />
          </div>

          <!-- DUAS COLUNAS: escala e batida à esquerda, o resto do dia à direita; no
               celular, uma embaixo da outra -->
          <div class="row">
            <q-list class="col-12 col-sm-7">
              <q-item v-if="det.afastamento">
                <q-item-section avatar>
                  <q-icon name="healing" color="purple-5" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ det.afastamento }}</q-item-label>
                  <q-item-label caption>Afastado neste dia</q-item-label>
                </q-item-section>
              </q-item>

              <!-- O DIA NA ESCALA: botões agrupados; tocar em outro abre a janelinha com o motivo -->
              <div v-if="podeEscala" class="q-px-sm q-pt-sm">
                <q-btn-toggle
                  :model-value="det.dia?.tipo || null"
                  :options="opcoesTipo"
                  no-caps
                  unelevated
                  color="grey-2"
                  text-color="grey-8"
                  toggle-color="primary"
                  @update:model-value="(v) => abrirAlterar({ tipo: 'dia', valor: v })"
                />
                <div class="text-caption text-grey-7 q-px-sm">{{ textoSemanaEscala }}</div>
              </div>
              <q-item v-else>
                <q-item-section avatar>
                  <q-icon name="schedule" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ textoDoDia }}</q-item-label>
                  <q-item-label caption>{{ textoSemanaEscala }}</q-item-label>
                </q-item-section>
              </q-item>

              <!-- ESCALA × BATIDA: uma linha por entrada e saída; as batidas sempre na ordem
                 do horário, sem amarrar à linha (TASK-336) -->
              <q-markup-table
                v-if="linhas.length || podeIncluirTrecho || podeBatida"
                flat
                class="q-mx-sm"
              >
                <thead>
                  <tr>
                    <th class="text-left text-grey-7"></th>
                    <th class="text-left text-grey-7">
                      Escala
                      <q-btn
                        v-if="podeIncluirTrecho"
                        flat
                        dense
                        round
                        size="sm"
                        color="primary"
                        icon="add"
                        @click="abrirAlterar({ tipo: 'trecho', indice: null })"
                      >
                        <q-tooltip>Incluir trecho na escala</q-tooltip>
                      </q-btn>
                      <q-btn
                        v-if="podeUsarPadrao"
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="settings_backup_restore"
                        @click="abrirAlterar({ tipo: 'padrao' })"
                      >
                        <q-tooltip>Usar o padrão: {{ textoHorario(det.padrao) }}</q-tooltip>
                      </q-btn>
                    </th>
                    <th class="text-left text-grey-7">
                      Batida
                      <q-btn
                        v-if="podeBatida"
                        flat
                        dense
                        round
                        size="sm"
                        color="primary"
                        icon="add"
                        :disable="sPonto.salvando"
                        @click="abrirBatida()"
                      >
                        <q-tooltip>Incluir batida</q-tooltip>
                      </q-btn>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="l in linhas" :key="l.chave">
                    <td class="text-grey-8">{{ l.nome }}</td>
                    <td>
                      <q-btn
                        v-if="l.escala && podeEscala"
                        flat
                        no-caps
                        padding="xs sm"
                        class="bg-grey-2"
                        :label="l.escala"
                        @click="abrirAlterar({ tipo: 'trecho', indice: l.trecho })"
                      />
                      <span v-else-if="l.escala">{{ l.escala }}</span>
                      <span v-else class="text-grey-5">—</span>
                      <div v-if="l.difere" class="text-caption text-grey-7">
                        {{ l.padrao ? `padrão ${l.padrao}` : 'fora do padrão' }}
                      </div>
                    </td>
                    <td>
                      <q-btn
                        v-if="l.batida"
                        flat
                        no-caps
                        padding="xs sm"
                        class="bg-grey-2"
                        @click="abrirBatida(l.batida)"
                      >
                        <span :class="classeBatida(l.batida)">{{ l.batida.hora }}</span>
                        <q-icon
                          v-if="pendente(l.batida)"
                          name="help"
                          size="xs"
                          color="orange-8"
                          class="q-ml-xs"
                        />
                        <q-icon
                          v-else
                          :name="iconeBatida(l.batida)"
                          size="xs"
                          color="grey-5"
                          class="q-ml-xs"
                        />
                      </q-btn>
                      <span v-else-if="l.falta" class="text-orange-8 text-weight-bold">?</span>
                      <span v-else class="text-grey-5">—</span>
                    </td>
                  </tr>
                  <!-- os totais: as horas da escala e as das batidas (só os pares completos) -->
                  <tr>
                    <td class="text-grey-8">Total</td>
                    <td>
                      <span v-if="totalEscala" class="q-px-sm text-weight-medium">
                        {{ formataHora(totalEscala) }}
                      </span>
                      <span v-else class="q-px-sm text-grey-5">—</span>
                    </td>
                    <td>
                      <span v-if="totalBatida" class="q-px-sm text-weight-medium">
                        {{ formataHora(totalBatida) }}
                      </span>
                      <span v-else class="q-px-sm text-grey-5">—</span>
                    </td>
                  </tr>
                </tbody>
              </q-markup-table>
              <q-item v-if="ponto && !validas.length">
                <q-item-section avatar>
                  <q-icon
                    :name="pdia?.falta ? 'warning' : 'fingerprint'"
                    :color="pdia?.falta ? 'red-5' : 'grey-6'"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label>Sem batida no dia</q-item-label>
                  <q-item-label caption>
                    {{
                      pdia?.futuro ? 'O dia ainda não chegou' : 'Nem no relógio nem no dispositivo'
                    }}
                  </q-item-label>
                </q-item-section>
              </q-item>

              <!-- a conferir: o link para as Ocorrências do Ponto, onde o RH compara as fotos -->
              <q-item v-if="aConferir.length" :to="{ name: 'pontoOcorrencias' }">
                <q-item-section avatar>
                  <q-icon name="help" color="orange-8" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ aConferir.map((b) => b.hora).join(' · ') }}</q-item-label>
                  <q-item-label caption>A conferir nas Ocorrências do Ponto</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey-6" />
                </q-item-section>
              </q-item>

              <!-- FORA DA CONTA: a repetida e a desconsiderada, riscadas; tocar abre os detalhes -->
              <q-item v-for="b in foraDaConta" :key="b.codbatida" clickable @click="abrirBatida(b)">
                <q-item-section avatar>
                  <q-icon name="remove_circle_outline" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label :class="classeBatida(b)">{{ b.hora }}</q-item-label>
                  <q-item-label caption>Fora da conta · {{ textoBatida(b) }}</q-item-label>
                </q-item-section>
              </q-item>

              <!-- antes do início do ponto: as batidas como o relógio mandou -->
              <q-item v-if="folgaComBatida && !ponto">
                <q-item-section avatar>
                  <q-icon name="warning" color="orange-8" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    Bateu ponto na folga: {{ det.batidas.horas.join(' · ') }}
                  </q-item-label>
                  <q-item-label caption> No {{ textoRelogios }} </q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-else-if="det.batidas && !ponto">
                <q-item-section avatar>
                  <q-icon
                    :name="batidaImpar ? 'warning' : 'fingerprint'"
                    :color="batidaImpar ? 'orange-8' : 'grey-6'"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ det.batidas.horas.join(' · ') }}</q-item-label>
                  <q-item-label caption>
                    Batidas no {{ textoRelogios }}
                    <template v-if="batidaImpar"
                      >· número ímpar, falta uma entrada ou saída</template
                    >
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
            <q-separator inset class="col-12 xs" />

            <q-list class="col-12 col-sm-5">
              <!-- AS CONTAS DO DIA: os totalizadores, quantos o dia tiver; o RH corrige (TASK-336) -->
              <template v-if="mostraContas">
                <q-item-label header class="row items-center no-wrap q-py-sm q-pr-sm">
                  <span class="col">Contas do dia</span>
                  <q-btn
                    v-if="podeCorrigir"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    @click="popContas = true"
                  >
                    <q-tooltip>Corrigir as contas do dia</q-tooltip>
                  </q-btn>
                </q-item-label>
                <div class="q-px-md q-pb-sm">
                  <div class="row justify-between q-py-xs">
                    <span>Trabalhado</span>
                    <span class="text-weight-medium">{{ formataHora(pdia.trabalhado) }}</span>
                  </div>
                  <div class="row justify-between q-py-xs">
                    <span>Carga</span>
                    <span class="text-weight-medium">{{ formataHora(pdia.carga) }}</span>
                  </div>
                  <div class="row justify-between q-py-xs">
                    <span>Saldo</span>
                    <span class="text-weight-medium" :class="corSaldoDia">{{ textoSaldoDia }}</span>
                  </div>
                  <template v-if="totalizadoresSaldo.length">
                    <div class="text-caption text-grey-6 q-pt-sm">O saldo vai para</div>
                    <div
                      v-for="t in totalizadoresSaldo"
                      :key="t.totalizador + t.percentual"
                      class="row justify-between q-py-xs"
                    >
                      <span>{{ nomeTotalizador(t) }}</span>
                      <span class="text-weight-medium" :class="corTotalizador(t)">
                        {{ textoTotalizador(t) }}
                      </span>
                    </div>
                  </template>
                  <template v-if="totalizadoresParte.length">
                    <div class="text-caption text-grey-6 q-pt-sm">À parte</div>
                    <div
                      v-for="t in totalizadoresParte"
                      :key="t.totalizador"
                      class="row justify-between q-py-xs"
                    >
                      <span>{{ nomeTotalizador(t) }}</span>
                      <span class="text-weight-medium">{{ formataHora(t.minutos) }}</span>
                    </div>
                  </template>
                  <template v-if="ocorrencias.length">
                    <div class="text-caption text-grey-6 q-pt-sm">Ocorrências</div>
                    <div
                      v-for="o in ocorrencias"
                      :key="o.ocorrencia"
                      class="row items-center no-wrap q-py-xs"
                    >
                      <div class="col">
                        <div :class="{ 'text-grey-5 text-strike': o.ignorada }">
                          {{ textoOcorrencia(o) }}
                        </div>
                        <div v-if="o.ignorada" class="text-caption text-grey-6">
                          Ignorada por {{ o.usuarioignorada || '—' }}
                        </div>
                      </div>
                      <span class="text-weight-medium" :class="corOcorrencia(o)">
                        {{ formataHora(o.minutos) }}
                      </span>
                      <q-btn
                        v-if="ponto.rh"
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        class="q-ml-xs"
                        :icon="o.ignorada ? 'undo' : 'block'"
                        :disable="sPonto.salvando"
                        @click="ignorarOcorrencia(o)"
                      >
                        <q-tooltip>{{ o.ignorada ? 'Voltar a valer' : 'Ignorar' }}</q-tooltip>
                      </q-btn>
                    </div>
                  </template>
                  <div v-if="legendaContas" class="text-caption q-pt-xs" :class="corLegendaContas">
                    {{ legendaContas }}
                  </div>
                </div>
              </template>

              <!-- O DSR MARCADO NO DIA: a semana desconta se algum dia estiver marcado (TASK-375) -->
              <q-item v-if="mostraDsr">
                <q-item-section avatar>
                  <q-icon name="event_busy" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ pdia.descontadsr ? 'Desconta o DSR da semana' : 'Não desconta o DSR' }}
                  </q-item-label>
                  <q-item-label caption>{{ textoDsrDia }}</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <div class="row items-center no-wrap">
                    <q-btn
                      v-if="pdia.dsrdecisao !== null && ponto.podedsr"
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="undo"
                      :disable="sPonto.salvando"
                      @click="desfazerDsr()"
                    >
                      <q-tooltip>Voltar ao que o ponto marcou</q-tooltip>
                    </q-btn>
                    <q-toggle
                      v-if="ponto.podedsr"
                      :model-value="pdia.descontadsr"
                      :disable="sPonto.salvando"
                      @update:model-value="(v) => decidirDsr(v)"
                    />
                  </div>
                </q-item-section>
              </q-item>

              <!-- NO DOMINGO, O DSR DESCONTADO DA SEMANA E O QUE DESCONTOU -->
              <q-item v-if="dsrDomingo">
                <q-item-section avatar>
                  <q-icon name="event_busy" color="negative" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>DSR descontado</q-item-label>
                  <q-item-label caption>
                    Semana de {{ textoSemana(dsrDomingo.inicio) }}
                    <template v-if="dsrDomingo.marcados.length">
                      · {{ textoMarcados(dsrDomingo.marcados) }}
                    </template>
                  </q-item-label>
                </q-item-section>
              </q-item>

              <!-- O LUGAR DO DIA -->
              <q-item
                v-if="det.lugar"
                :clickable="podeEscala"
                @click="podeEscala && abrirAlterar({ tipo: 'lugar' })"
              >
                <q-item-section avatar>
                  <q-icon name="store" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ textoLugares }}</q-item-label>
                  <q-item-label caption>
                    Unidade e setor do dia{{ foraDoCadastro ? ' · fora do cadastro' : '' }}
                  </q-item-label>
                </q-item-section>
              </q-item>

              <!-- ATESTADOS E ABONOS DO DIA: o abono sai daqui; o resto, do cadastro da pessoa -->
              <template v-if="ponto && (pdia?.atestados?.length || podeAtestado)">
                <q-item-label header class="row items-center no-wrap q-py-sm q-pr-sm">
                  <span class="col">Atestados e abonos</span>
                  <q-btn
                    v-if="podeAtestado"
                    flat
                    dense
                    round
                    size="sm"
                    color="primary"
                    icon="add"
                    :disable="sPonto.salvando"
                    @click="pedirAtestado()"
                  >
                    <q-tooltip>Lançar atestado ou abono</q-tooltip>
                  </q-btn>
                </q-item-label>
                <q-item v-if="!pdia?.atestados?.length">
                  <q-item-section avatar>
                    <q-icon name="healing" color="grey-5" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="text-grey-6">Nenhum no dia</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-for="a in pdia?.atestados || []" :key="'a' + a.codatestado">
                  <q-item-section avatar>
                    <q-icon :name="tipoAtestado(a.tipo).icone" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ a.nome }}</q-item-label>
                    <q-item-label caption>
                      {{ a.horainicio ? `${a.horainicio}–${a.horafim}` : 'Dia inteiro' }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section v-if="a.tipo === 'abono' && ponto.ajusta" side>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="close"
                      :disable="sPonto.salvando"
                      @click="excluirAbono(a)"
                    >
                      <q-tooltip>Excluir o abono</q-tooltip>
                    </q-btn>
                  </q-item-section>
                </q-item>
              </template>

              <!-- O QUE FALTA DECIDIR (gerente e RH) -->
              <template v-if="temDecisao">
                <q-item-label header class="q-py-sm">Decidir</q-item-label>

                <q-item v-if="ponto.ajusta && imparDoDia">
                  <q-item-section avatar>
                    <q-icon name="warning" color="orange-8" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>Batida ímpar: {{ textoFalta.toLowerCase() }}</q-item-label>
                    <q-item-label caption>
                      <template v-if="ponto.rh">
                        Inclua a batida que falta com o motivo, ou desconsidere a que sobrou. O
                        colaborador dá o ciente no espelho
                      </template>
                      <template v-else>
                        O RH inclui a batida que falta ou desconsidera a que sobrou
                      </template>
                    </q-item-label>
                  </q-item-section>
                </q-item>

                <!-- DIÁRIA DE CLT NO DIA -->
                <template v-if="ponto.ajusta && pdia?.diaria">
                  <q-item>
                    <q-item-section avatar>
                      <q-icon
                        name="payments"
                        :color="pdia.diaria.ponto || !pdia.batidas.length ? 'grey-6' : 'orange-8'"
                      />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>Diária no {{ pdia.diaria.unidade }}</q-item-label>
                      <q-item-label caption>{{ textoDiaria }}</q-item-label>
                    </q-item-section>
                  </q-item>
                  <div class="row justify-end q-px-md q-pb-sm q-gutter-sm">
                    <q-btn
                      v-if="pdia.diaria.ponto"
                      flat
                      dense
                      no-caps
                      label="Desfazer"
                      color="grey-7"
                      :disable="sPonto.salvando"
                      @click="decidirDiaria(null)"
                    />
                    <q-btn
                      v-if="pdia.diaria.ponto !== 'D'"
                      flat
                      dense
                      no-caps
                      label="Na diária"
                      color="primary"
                      :disable="sPonto.salvando"
                      @click="decidirDiaria('D')"
                    />
                    <q-btn
                      v-if="pdia.diaria.ponto !== 'P'"
                      flat
                      dense
                      no-caps
                      label="No ponto"
                      color="primary"
                      :disable="sPonto.salvando"
                      @click="decidirDiaria('P')"
                    />
                  </div>
                </template>
                <q-separator inset class="q-my-sm" />
              </template>

              <q-item v-if="det.dia?.motivo">
                <q-item-section avatar>
                  <q-icon name="notes" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ det.dia.motivo }}</q-item-label>
                  <q-item-label caption>Motivo</q-item-label>
                </q-item-section>
              </q-item>

              <q-item v-if="ultimaAntecedencia !== null">
                <q-item-section avatar>
                  <q-icon name="warning" color="orange-8" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    Alterado com {{ ultimaAntecedencia }}
                    {{ ultimaAntecedencia === 1 ? 'dia' : 'dias' }} de antecedência
                  </q-item-label>
                  <q-item-label caption>A convenção pede 10 dias</q-item-label>
                </q-item-section>
              </q-item>

              <q-item v-if="det.dia?.alterada">
                <q-item-section avatar>
                  <q-icon name="edit" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ det.dia.usuarioalteracao }}, em {{ formataTimestamp(det.dia.alteracao) }}
                  </q-item-label>
                  <q-item-label caption>Alterado depois da publicação</q-item-label>
                </q-item-section>
              </q-item>

              <q-item v-if="det.ciente">
                <q-item-section avatar>
                  <q-icon
                    :name="det.ciente.assinado ? 'draw' : 'pending_actions'"
                    :color="det.ciente.assinado ? 'grey-6' : 'orange-8'"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label v-if="det.ciente.assinado">
                    Assinado em {{ formataTimestamp(det.ciente.assinado) }}
                  </q-item-label>
                  <q-item-label v-else>Falta o ciente</q-item-label>
                  <q-item-label caption>Ciente de {{ nomeCurto(det.nome) }}</q-item-label>
                </q-item-section>
              </q-item>

              <!-- PAGA OU FOLGA (TASK-312) -->
              <q-item v-if="pedeCompensacao">
                <q-item-section avatar>
                  <q-icon
                    :name="comp.compensacao ? 'event_repeat' : 'warning'"
                    :color="comp.compensacao ? 'grey-6' : 'orange-8'"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ textoCompensacao }}</q-item-label>
                  <q-item-label caption>{{ legendaCompensacao }}</q-item-label>
                </q-item-section>
              </q-item>
              <div
                v-if="pedeCompensacao && det.podeeditar"
                class="row justify-end q-px-md q-pb-sm q-gutter-sm"
              >
                <q-btn
                  v-if="comp.compensacao"
                  flat
                  dense
                  no-caps
                  label="Desfazer"
                  color="grey-7"
                  :disable="sPonto.salvando"
                  @click="marcarCompensacao(null)"
                />
                <q-btn
                  v-if="comp.compensacao !== 'P'"
                  flat
                  dense
                  no-caps
                  label="Paga"
                  color="primary"
                  :disable="sPonto.salvando"
                  @click="marcarCompensacao('P')"
                />
                <q-btn
                  v-if="comp.compensacao !== 'F'"
                  flat
                  dense
                  no-caps
                  label="Folga"
                  color="primary"
                  :disable="sPonto.salvando"
                  @click="marcarCompensacao('F')"
                />
              </div>

              <!-- A FOLGA A MAIS: compensa o domingo ou feriado de dd/mm -->
              <q-item v-if="comp.compensa">
                <q-item-section avatar>
                  <q-icon name="event_repeat" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>Compensa o {{ textoDescanso(comp.compensa) }}</q-item-label>
                  <q-item-label caption>Folga a mais do domingo ou feriado trabalhado</q-item-label>
                </q-item-section>
                <q-item-section v-if="det.podeeditar" side>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="undo"
                    :disable="sPonto.salvando"
                    @click="marcarCompensada(null)"
                  >
                    <q-tooltip>Desfazer: esta folga não compensa</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
              <template v-else-if="comp.opcoes?.length && det.podeeditar">
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="event_repeat" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label
                      >É a folga a mais de um domingo ou feriado trabalhado?</q-item-label
                    >
                    <q-item-label caption>
                      Trabalhados no prazo da convenção, sem outra folga que compense
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <div class="row justify-end q-px-md q-pb-sm q-gutter-sm">
                  <q-btn
                    v-for="o in comp.opcoes"
                    :key="o.codpontodia"
                    flat
                    dense
                    no-caps
                    color="primary"
                    :label="`Compensa o ${textoDescanso(o)}`"
                    :disable="sPonto.salvando"
                    @click="marcarCompensada(o.codpontodia)"
                  />
                </div>
              </template>
            </q-list>
          </div>
        </div>

        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Fechar" color="grey-8" v-close-popup />
          <q-btn v-if="podeTrocar" flat label="Trocar folga" @click="trocar()" />
        </q-card-actions>
      </template>

      <!-- TROCAR -->
      <q-form
        v-else-if="modo === 'trocar'"
        class="col column no-wrap"
        @submit.prevent="salvarTroca()"
      >
        <q-card-section class="col scroll">
          <div class="text-body2 q-mb-md">
            {{ nomeCurto(det.nome) }} passa a folgar no dia do colega, e o colega folga neste dia.
            Os dois trabalham no horário padrão no dia em que folgavam.
          </div>
          <MgSelect
            v-model="troca.codcolaboradortroca"
            :options="opcoesColegas"
            label="Trocar com"
            emit-value
            map-options
            autofocus
            :rules="[obrigatorio]"
          >
            <template #option="scope">
              <q-item v-bind="scope.itemProps">
                <q-item-section>
                  <q-item-label>{{ scope.opt.label }}</q-item-label>
                  <q-item-label caption>{{ scope.opt.caption }}</q-item-label>
                </q-item-section>
              </q-item>
            </template>
          </MgSelect>
          <MgInput v-model="troca.motivo" label="Motivo" maxlength="500" :rules="[obrigatorio]" />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="modo = 'ver'" />
          <q-btn
            flat
            label="Trocar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>

      <!-- ATESTADO OU ABONO DO DIA -->
      <q-form
        v-else-if="modo === 'atestado'"
        class="col column no-wrap"
        @submit.prevent="salvarAtestado()"
      >
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgSelect
                v-model="form.tipo"
                :options="TIPOS_ATESTADO"
                label="Tipo"
                emit-value
                map-options
                autofocus
                :rules="[obrigatorio]"
              />
            </div>
            <div v-if="podeHoras" class="col-12">
              <q-toggle v-model="form.emhoras" label="Só algumas horas do dia" />
            </div>
            <template v-if="podeHoras && form.emhoras">
              <div class="col-6">
                <MgInput
                  v-model="form.horainicio"
                  label="Das"
                  mask="##:##"
                  :rules="[obrigatorio, horaValida]"
                />
              </div>
              <div class="col-6">
                <MgInput
                  v-model="form.horafim"
                  label="Às"
                  mask="##:##"
                  :rules="[obrigatorio, horaValida, depoisDoInicio]"
                />
              </div>
            </template>
            <div class="col-12">
              <MgInput
                v-model="form.motivo"
                label="Motivo"
                maxlength="150"
                :hint="form.tipo === 'abono' ? 'Obrigatório no abono' : ''"
                :rules="[motivoAbono]"
              />
            </div>
            <div v-if="comDocumento" class="col-12">
              <q-file
                v-model="form.arquivo"
                outlined
                label="Foto ou PDF do documento"
                accept="image/*,application/pdf"
                clearable
              >
                <template #prepend>
                  <q-icon name="attach_file" />
                </template>
              </q-file>
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="voltar()" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>

      <!-- AS JANELINHAS: cada uma grava uma coisa só, por cima desta (TASK-336) -->
      <DialogBatida
        v-model="popBatida.aberto"
        :codcolaborador="codcolaborador"
        :data="data"
        :batida="popBatida.batida"
        :pode="podeBatida"
        @gravou="gravouPopup()"
      />
      <DialogContasDia
        v-model="popContas"
        :codcolaborador="codcolaborador"
        :data="data"
        :dia="pdia"
        @gravou="gravouPopup()"
      />
      <DialogAlterarDia
        v-model="popDia.aberto"
        :det="det"
        :acao="popDia.acao"
        @gravou="gravouPopup()"
      />
    </q-card>
  </q-dialog>
</template>
