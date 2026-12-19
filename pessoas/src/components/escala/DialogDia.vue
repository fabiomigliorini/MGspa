<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectUnidadeNegocio from '@components/MgSelectUnidadeNegocio.vue'
import MgSelectSetor from '@components/MgSelectSetor.vue'
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { escalaStore } from 'stores/escala'
import { pontoStore } from 'stores/ponto'
import { formataData, formataDiaSemana, formataTimestamp } from '@components/formatters'
import { agora, hoje, paraDate, somaDias } from '@components/utils/datas'
import { nomeCurto, textoHorario, textoRetrato, textoSemana } from 'src/utils/escala'
import {
  TIPOS_ATESTADO,
  classeBatida,
  corSaldo,
  formataHora,
  formataSaldo,
  nomeBatida,
  paraMinutos,
  textoBatida,
  tipoAtestado,
} from 'src/utils/ponto'
import EditorHorario from 'components/escala/EditorHorario.vue'
import ReguaPonto from 'components/ponto/ReguaPonto.vue'
import ReguaHoras from 'components/ponto/ReguaHoras.vue'

// O dia de um colaborador na escala (doc-10): o que está marcado, o que mudou,
// o ciente e, depois da data, se tirou a folga. Daqui se altera o dia e se
// troca a folga com um colega.
//
// Escala e ponto numa janela só (TASK-316): em cima, o ponto do dia (a régua, as
// contas e as batidas, uma por linha, com a origem); embaixo, o que falta decidir
// (atestado ou abono, DSR, batida ímpar, diária). Só o RH inclui e exclui batida.
// O colaborador vê a mesma janela, sem os botões e sem as perguntas.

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
const model = ref({})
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

const domingo = computed(() => det.value && paraDate(det.value.data).getDay() === 0)

const textoDoDia = computed(() => {
  const d = det.value?.dia
  if (!d) return 'Sem escala neste dia'
  if (d.tipo === 'F') return 'Folga'
  if (d.tipo === 'H') return 'Feriado'
  const fora =
    d.codunidadenegocio && d.codunidadenegocio !== det.value.codunidadenegocio
      ? ' · em outra unidade'
      : d.codsetor && d.codsetor !== det.value.codsetor
        ? ' · em outro setor'
        : ''
  return (textoHorario(d.horario) || 'Trabalho') + fora
})

const ultimaAntecedencia = computed(() => {
  const a = det.value?.alteracoes?.[0]
  return a && a.antecedencia !== null && a.antecedencia < 10 ? a.antecedencia : null
})

const podeTrocar = computed(
  () => det.value?.podeeditar && det.value?.dia?.tipo === 'F' && !domingo.value,
)

// Tirou/Não tirou é da folga de segunda a sábado; o domingo é fixo.
const podeConfirmar = computed(
  () =>
    det.value?.podeeditar && det.value?.dia?.tipo === 'F' && det.value?.passou && !domingo.value,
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

// batidas: as que valem e as desconsideradas, uma por linha
const iconeBatida = (b) => {
  if (b.origem === 'I') return 'edit'
  if (b.origem === 'P') return 'smartphone'
  return 'fingerprint'
}

// a do dispositivo (REP-P, TASK-313) diz "Dispositivo Dev Fabio" no lugar do relógio
const origemBatida = (b) =>
  `${nomeBatida(b)} · ${textoBatida(b.origem === 'P' ? { ...b, origem: 'O' } : b)}`

const validas = computed(() => (pdia.value?.batidas || []).filter((b) => b.tipo !== 'D'))

// batida ímpar no dia que passou: a linha do "?" diz o que falta
const textoFalta = computed(() => {
  const ultima = validas.value[validas.value.length - 1]
  return ultima?.tipo === 'E' ? 'Falta a saída' : 'Falta uma entrada ou uma saída'
})

// o RH inclui a batida que faltou, desconsidera a que não vale e exclui a incluída
const form = ref({})

const limparForm = () => {
  form.value = {
    hora: null,
    motivo: null,
    batida: null,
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

// Antes das 5h é a madrugada seguinte, que ainda conta neste dia
const batidaDaHora = (h) => (h < '05:00' ? `${somaDias(props.data, 1)} ${h}` : `${props.data} ${h}`)

const pedirBatida = () => {
  limparForm()
  modo.value = 'incluir'
}

const incluirBatida = async () => {
  feito(
    await sPonto.incluirBatida(
      props.codcolaborador,
      batidaDaHora(form.value.hora),
      form.value.motivo,
    ),
  )
}

const excluirBatida = (b) => {
  $q.dialog({
    title: 'Excluir batida',
    message: `Excluir a batida das ${b.hora}, incluída por ${b.usuariocriacao || '—'}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => feito(await sPonto.excluirBatida(b.codbatida)))
}

const pedirDesconsiderar = (b) => {
  limparForm()
  form.value.batida = b
  modo.value = 'desconsiderar'
}

const desconsiderar = async () => {
  feito(await sPonto.tratarBatida(form.value.batida.codbatida, true, form.value.motivo))
}

// entre as repetidas, vale esta; ou volta à escolha automática
const valeEsta = async (b) => feito(await sPonto.tratarBatida(b.codbatida, false))
const automatico = async (b) => feito(await sPonto.tratarBatida(b.codbatida, null))

// --- o que falta decidir: atestado ou abono, DSR, batida ímpar e diária ---

const atrasoDsr = computed(() => !!pdia.value && pdia.value.atraso > 120 && !pdia.value.tolerancia)

// a falta sem atestado nem abono
const faltaSemJustificativa = computed(() => !!pdia.value?.falta)

const atrasoDoDia = computed(() =>
  !pdia.value?.falta && pdia.value?.atraso > 0 && !pdia.value?.tolerancia ? pdia.value.atraso : 0,
)

const imparDoDia = computed(() => !!pdia.value?.impar && !pdia.value?.futuro)

// O DSR é da semana (do período do domingo): pergunta no dia da falta ou do atraso de mais de 2 h
const semanaDsr = computed(() => {
  const s = ponto.value?.semana
  if (!s?.dsr) return null
  return pdia.value?.falta || atrasoDsr.value ? s : null
})

const dsrDecidido = computed(() => ['desconta', 'mantem'].includes(semanaDsr.value?.dsr))

// o gerente ou o RH decide o DSR enquanto o período do domingo estiver aberto
const podeDsr = computed(() => !!det.value?.podeeditar && !ponto.value?.dsrfechado)

const textoFaltasSemana = (s) => {
  const partes = []
  if (s.faltas) partes.push(`${s.faltas} ${s.faltas === 1 ? 'falta' : 'faltas'}`)
  if (s.atrasos) {
    partes.push(`${s.atrasos} ${s.atrasos === 1 ? 'atraso' : 'atrasos'} de mais de 2 h`)
  }
  return `A semana tem ${partes.join(' e ')}`
}

const decidirDsr = async (desconta) => {
  if (await sPonto.dsr(props.codcolaborador, semanaDsr.value.inicio, desconta)) {
    emit('alterou')
    carregar()
  }
}

const desfazerDsr = async () => {
  if (await sPonto.desfazerDsr(props.codcolaborador, semanaDsr.value.inicio)) {
    emit('alterou')
    carregar()
  }
}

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
  () =>
    !!ponto.value &&
    ((ponto.value.ajusta &&
      (faltaSemJustificativa.value ||
        atrasoDoDia.value > 0 ||
        imparDoDia.value ||
        !!pdia.value?.diaria)) ||
      (!!det.value?.podeeditar && !!semanaDsr.value)),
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

const editar = () => {
  const d = det.value.dia
  model.value = {
    tipo: d?.tipo || 'T',
    horario: (d?.horario?.length ? d.horario : det.value.padrao || []).map((t) => [...t]),
    outroLugar:
      !!d &&
      ((d.codunidadenegocio && d.codunidadenegocio !== det.value.codunidadenegocio) ||
        (d.codsetor && d.codsetor !== det.value.codsetor)),
    codunidadenegocio: d?.codunidadenegocio || det.value.codunidadenegocio,
    codsetor: d?.codsetor || det.value.codsetor,
    motivo: '',
  }
  modo.value = 'editar'
}

const usarPadrao = () => {
  model.value.horario = (det.value.padrao || []).map((t) => [...t])
}

const salvar = async () => {
  const ret = await sEscala.salvarDia({
    codcolaborador: props.codcolaborador,
    data: props.data,
    tipo: model.value.tipo,
    horario: model.value.tipo === 'T' ? model.value.horario : null,
    codunidadenegocio: model.value.outroLugar ? model.value.codunidadenegocio : null,
    codsetor: model.value.outroLugar ? model.value.codsetor : null,
    motivo: model.value.motivo || null,
  })
  if (ret) {
    emit('alterou')
    await carregar()
    modo.value = 'ver'
  }
}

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

// --- tirou a folga? ---

const confirmar = async (confirmada) => {
  const ret =
    confirmada === null
      ? await sEscala.desconfirmar(det.value.dia.codescaladia)
      : await sEscala.confirmar(det.value.dia.codescaladia, confirmada)
  if (ret) {
    emit('alterou')
    carregar()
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
  if (await sPonto.compensacao(det.value.dia.codescaladia, c)) {
    emit('alterou')
    carregar()
  }
}

// Na folga: qual domingo ou feriado trabalhado ela compensa
const marcarCompensada = async (cod) => {
  if (await sPonto.compensada(det.value.dia.codescaladia, cod)) {
    emit('alterou')
    carregar()
  }
}

const textoDescanso = (o) =>
  `${o.descanso === 'o feriado' ? 'feriado' : 'domingo'} ${formataData(o.data, 0)}`

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const motivoPublicada = (v) =>
  !publicada.value || !!v || 'A semana já foi publicada: informe o motivo'
</script>

<template>
  <q-dialog v-model="aberto">
    <!-- título e botões fixos; só o meio rola, e a barra não come o canto do card -->
    <q-card
      flat
      class="column no-wrap"
      :style="`width: ${modo === 'editar' ? 600 : 400}px; max-width: 95vw`"
    >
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
          <div class="q-px-md q-pt-md" :class="mostraContas ? '' : 'q-pb-md'">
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

          <!-- AS CONTAS DO DIA -->
          <div v-if="mostraContas" class="row q-px-md q-py-sm text-center">
            <div class="col">
              <div class="text-caption text-grey-7">Trab.</div>
              <div>{{ formataHora(pdia.trabalhado) }}</div>
            </div>
            <div class="col">
              <div class="text-caption text-grey-7">Saldo</div>
              <div :class="corSaldoDia">{{ textoSaldoDia }}</div>
            </div>
            <div class="col">
              <div class="text-caption text-grey-7">Extra</div>
              <div :class="pdia.extra ? 'text-blue-8' : 'text-grey-5'">
                {{ pdia.extra ? formataHora(pdia.extra) : '—' }}
              </div>
            </div>
            <div class="col">
              <div class="text-caption text-grey-7">Atraso</div>
              <div :class="pdia.atraso ? 'text-negative' : 'text-grey-5'">
                {{ pdia.atraso ? formataHora(pdia.atraso) : '—' }}
              </div>
            </div>
          </div>
          <q-separator inset />

          <q-list>
            <q-item v-if="det.afastamento">
              <q-item-section avatar>
                <q-icon name="healing" color="purple-5" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ det.afastamento }}</q-item-label>
                <q-item-label caption>Afastado neste dia</q-item-label>
              </q-item-section>
            </q-item>

            <q-item>
              <q-item-section avatar>
                <q-icon name="schedule" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ textoDoDia }}</q-item-label>
                <q-item-label caption>
                  <template v-if="det.semana">
                    {{ publicada ? 'Semana publicada' : 'Rascunho' }} ·
                  </template>
                  <template v-if="det.padrao?.length">
                    o padrão é {{ textoHorario(det.padrao) }}
                  </template>
                  <template v-else>sem horário padrão</template>
                </q-item-label>
              </q-item-section>
            </q-item>

            <q-item v-if="folgaComBatida">
              <q-item-section avatar>
                <q-icon name="warning" color="orange-8" />
              </q-item-section>
              <q-item-section>
                <q-item-label>
                  Bateu ponto na folga: {{ det.batidas.horas.join(' · ') }}
                </q-item-label>
                <q-item-label caption>
                  No {{ textoRelogios }}
                  <template v-if="podeConfirmar && det.dia.confirmada === null">
                    · confirme se tirou a folga
                  </template>
                </q-item-label>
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
                  <template v-if="batidaImpar">· número ímpar, falta uma entrada ou saída</template>
                </q-item-label>
              </q-item-section>
            </q-item>

            <!-- AS BATIDAS: uma por linha, com a origem; o RH inclui e exclui (TASK-316) -->
            <template v-if="ponto">
              <q-item-label header class="row items-center no-wrap q-py-sm q-pr-sm">
                <span class="col">Batidas</span>
                <q-btn
                  v-if="ponto.rh && !pdia?.futuro"
                  flat
                  dense
                  round
                  size="sm"
                  color="primary"
                  icon="add"
                  :disable="sPonto.salvando"
                  @click="pedirBatida()"
                >
                  <q-tooltip>Incluir batida</q-tooltip>
                </q-btn>
              </q-item-label>
              <q-item v-if="!pdia?.batidas?.length">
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
              <q-item v-for="b in pdia?.batidas || []" :key="b.codbatida">
                <q-item-section avatar>
                  <q-icon :name="iconeBatida(b)" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label :class="classeBatida(b)">{{ b.hora }}</q-item-label>
                  <q-item-label caption>{{ origemBatida(b) }}</q-item-label>
                </q-item-section>
                <q-item-section v-if="ponto.rh" side>
                  <q-btn
                    v-if="b.origem === 'I'"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="close"
                    :disable="sPonto.salvando"
                    @click="excluirBatida(b)"
                  >
                    <q-tooltip>Excluir a batida incluída</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-else-if="b.repetida"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="check_circle"
                    :disable="sPonto.salvando"
                    @click="valeEsta(b)"
                  >
                    <q-tooltip>Vale esta, não a repetida</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-else-if="b.forcada !== null"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="undo"
                    :disable="sPonto.salvando"
                    @click="automatico(b)"
                  >
                    <q-tooltip>
                      {{ b.forcada ? 'Voltar a considerar' : 'Voltar à escolha automática' }}
                    </q-tooltip>
                  </q-btn>
                  <q-btn
                    v-else
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="close"
                    :disable="sPonto.salvando"
                    @click="pedirDesconsiderar(b)"
                  >
                    <q-tooltip>Desconsiderar a batida (a original fica guardada)</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
              <q-item v-if="imparDoDia">
                <q-item-section avatar>
                  <q-icon name="warning" color="orange-8" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-orange-8">?</q-item-label>
                  <q-item-label caption>{{ textoFalta }}</q-item-label>
                </q-item-section>
              </q-item>

              <!-- ATESTADOS E ABONOS DO DIA: o abono sai daqui; o resto, do cadastro da pessoa -->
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

              <template v-if="ponto.ajusta && (faltaSemJustificativa || atrasoDoDia)">
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="warning" color="orange-8" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label v-if="faltaSemJustificativa">
                      Falta sem justificativa
                    </q-item-label>
                    <q-item-label v-else>Atraso de {{ formataHora(atrasoDoDia) }}</q-item-label>
                    <q-item-label caption>
                      Desconta
                      {{ formataHora(faltaSemJustificativa ? pdia.carga : atrasoDoDia) }}
                      na folha. Com atestado ou abono, não desconta
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <div class="row justify-end q-px-md q-pb-sm q-gutter-sm">
                  <q-btn
                    flat
                    dense
                    no-caps
                    color="primary"
                    label="Lançar atestado ou abono"
                    :disable="sPonto.salvando"
                    @click="pedirAtestado()"
                  />
                </div>
              </template>

              <template v-if="semanaDsr && det.podeeditar">
                <q-item>
                  <q-item-section avatar>
                    <q-icon
                      :name="dsrDecidido ? 'event_busy' : 'warning'"
                      :color="dsrDecidido ? 'grey-6' : 'orange-8'"
                    />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label v-if="semanaDsr.dsr === 'desconta'">
                      DSR da semana de {{ textoSemana(semanaDsr.inicio) }} descontado
                    </q-item-label>
                    <q-item-label v-else-if="semanaDsr.dsr === 'mantem'">
                      DSR da semana de {{ textoSemana(semanaDsr.inicio) }} mantido
                    </q-item-label>
                    <q-item-label v-else>
                      Desconta o DSR da semana de {{ textoSemana(semanaDsr.inicio) }}?
                    </q-item-label>
                    <q-item-label caption>
                      {{ textoFaltasSemana(semanaDsr) }}
                      <template v-if="semanaDsr.mudou">
                        · decidido antes com outras faltas: decida de novo
                      </template>
                      <template v-if="semanaDsr.motivo"> · motivo: {{ semanaDsr.motivo }}</template>
                      <template v-if="ponto.dsrfechado">
                        · o período do domingo está fechado</template
                      >
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <div v-if="podeDsr" class="row justify-end q-px-md q-pb-sm q-gutter-sm">
                  <q-btn
                    v-if="dsrDecidido"
                    flat
                    dense
                    no-caps
                    label="Desfazer"
                    color="grey-7"
                    :disable="sPonto.salvando"
                    @click="desfazerDsr()"
                  />
                  <template v-else>
                    <q-btn
                      flat
                      dense
                      no-caps
                      label="Mantém"
                      color="primary"
                      :disable="sPonto.salvando"
                      @click="decidirDsr(false)"
                    />
                    <q-btn
                      flat
                      dense
                      no-caps
                      label="Desconta"
                      color="red-5"
                      :disable="sPonto.salvando"
                      @click="decidirDsr(true)"
                    />
                  </template>
                </div>
              </template>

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

            <q-item v-for="a in det.alteracoes" :key="a.codescalaalteracao">
              <q-item-section avatar>
                <q-icon :name="a.troca ? 'swap_horiz' : 'edit'" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ a.usuario }}, em {{ formataTimestamp(a.criacao) }}</q-item-label>
                <q-item-label caption>
                  {{ textoRetrato(a.antes) }} → {{ textoRetrato(a.depois) }}
                  <template v-if="a.troca">· troca com {{ nomeCurto(a.troca) }}</template>
                  <template v-if="a.motivo"> · motivo: {{ a.motivo }}</template>
                </q-item-label>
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
                  <q-item-label>É a folga a mais de um domingo ou feriado trabalhado?</q-item-label>
                  <q-item-label caption>Marcados como Folga nos 15 dias antes</q-item-label>
                </q-item-section>
              </q-item>
              <div class="row justify-end q-px-md q-pb-sm q-gutter-sm">
                <q-btn
                  v-for="o in comp.opcoes"
                  :key="o.codescaladia"
                  flat
                  dense
                  no-caps
                  color="primary"
                  :label="`Compensa o ${textoDescanso(o)}`"
                  :disable="sPonto.salvando"
                  @click="marcarCompensada(o.codescaladia)"
                />
              </div>
            </template>

            <q-item v-if="podeConfirmar">
              <q-item-section avatar>
                <q-icon
                  :name="
                    det.dia.confirmada === true
                      ? 'check_circle'
                      : det.dia.confirmada === false
                        ? 'cancel'
                        : 'help'
                  "
                  :color="
                    det.dia.confirmada === true
                      ? 'green-6'
                      : det.dia.confirmada === false
                        ? 'red-5'
                        : 'grey-6'
                  "
                />
              </q-item-section>
              <q-item-section>
                <q-item-label v-if="det.dia.confirmada === true">Tirou a folga</q-item-label>
                <q-item-label v-else-if="det.dia.confirmada === false"
                  >Não tirou a folga</q-item-label
                >
                <q-item-label v-else>Tirou a folga?</q-item-label>
                <q-item-label caption>
                  <template v-if="det.dia.confirmadapelorelogio">
                    Confirmado pelo relógio em {{ formataTimestamp(det.dia.confirmacao) }}, sem
                    batida no dia
                  </template>
                  <template v-else-if="det.dia.confirmacao">
                    Confirmado em {{ formataTimestamp(det.dia.confirmacao) }}
                  </template>
                  <template v-else>Sem confirmação, a folga conta como tirada</template>
                </q-item-label>
              </q-item-section>
            </q-item>
            <div v-if="podeConfirmar" class="row justify-end q-px-md q-pb-sm q-gutter-sm">
              <q-btn
                v-if="det.dia.confirmada !== null"
                flat
                dense
                no-caps
                label="Desfazer"
                color="grey-7"
                :disable="det.dia.confirmadapelorelogio"
                @click="confirmar(null)"
              >
                <q-tooltip v-if="det.dia.confirmadapelorelogio">
                  Sem batida no dia, o relógio confirma de novo. Se não tirou, marque Não tirou
                </q-tooltip>
              </q-btn>
              <q-btn
                v-if="det.dia.confirmada !== true"
                flat
                dense
                no-caps
                label="Tirou"
                color="green-7"
                @click="confirmar(true)"
              />
              <q-btn
                v-if="det.dia.confirmada !== false"
                flat
                dense
                no-caps
                label="Não tirou"
                color="red-5"
                @click="confirmar(false)"
              />
            </div>
          </q-list>
        </div>

        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Fechar" color="grey-8" v-close-popup />
          <q-btn v-if="podeTrocar" flat label="Trocar folga" @click="trocar()" />
          <q-btn
            v-if="det.podeeditar && !det.afastamento"
            flat
            label="Alterar o dia"
            @click="editar()"
          />
        </q-card-actions>
      </template>

      <!-- EDITAR -->
      <q-form v-else-if="modo === 'editar'" class="col column no-wrap" @submit.prevent="salvar()">
        <q-card-section class="col scroll">
          <q-option-group v-model="model.tipo" :options="opcoesTipo" type="radio" inline />
          <template v-if="model.tipo === 'T'">
            <EditorHorario v-model="model.horario" cabecalho class="q-mt-md" />
            <div class="row q-mb-sm">
              <q-btn
                flat
                dense
                no-caps
                size="sm"
                color="primary"
                label="Usar o horário padrão"
                tabindex="-1"
                @click="usarPadrao()"
              />
            </div>
            <q-toggle v-model="model.outroLugar" label="Trabalha em outra unidade ou setor" />
            <div v-if="model.outroLugar" class="row q-col-gutter-md q-mt-xs">
              <div class="col-12">
                <MgSelectUnidadeNegocio v-model="model.codunidadenegocio" :rules="[obrigatorio]" />
              </div>
              <div class="col-12">
                <MgSelectSetor v-model="model.codsetor" :rules="[obrigatorio]" />
              </div>
            </div>
          </template>
          <MgInput
            v-model="model.motivo"
            class="q-mt-md"
            label="Motivo"
            maxlength="500"
            :hint="publicada ? 'A semana já foi publicada: o colaborador vai dar ciente' : ''"
            :rules="[motivoPublicada]"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="modo = 'ver'" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>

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

      <!-- INCLUIR BATIDA (RH) -->
      <q-form
        v-else-if="modo === 'incluir'"
        class="col column no-wrap"
        @submit.prevent="incluirBatida()"
      >
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-4">
              <MgInput
                v-model="form.hora"
                label="Hora"
                mask="##:##"
                autofocus
                :rules="[obrigatorio, horaValida]"
              />
            </div>
            <div class="col-8">
              <MgInput
                v-model="form.motivo"
                label="Motivo"
                maxlength="150"
                :rules="[obrigatorio]"
              />
            </div>
            <div class="col-12 text-caption text-grey-7">
              Antes das 05:00 é a madrugada seguinte, que conta neste dia. O colaborador dá o ciente
              no espelho.
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="voltar()" />
          <q-btn
            flat
            label="Incluir"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>

      <!-- DESCONSIDERAR A BATIDA (RH): a original fica guardada -->
      <q-form
        v-else-if="modo === 'desconsiderar'"
        class="col column no-wrap"
        @submit.prevent="desconsiderar()"
      >
        <q-card-section class="col scroll">
          <div class="text-body2 q-mb-md">
            A batida das {{ form.batida?.hora }} fica guardada, mas sai da conta do dia.
          </div>
          <MgInput
            v-model="form.motivo"
            label="Por que não vale?"
            maxlength="150"
            autofocus
            :rules="[obrigatorio]"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="voltar()" />
          <q-btn
            flat
            label="Desconsiderar"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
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
    </q-card>
  </q-dialog>
</template>
