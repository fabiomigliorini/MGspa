<script setup>
import MgInput from '@components/MgInput.vue'
import { computed, ref } from 'vue'
import { useQuasar } from 'quasar'
import {
  avisosHorario,
  faixaHorario,
  formataMinutos,
  intervalosHorario,
  minutosHorario,
} from 'src/utils/escala'

// Horário de um dia numa régua, como a do dia da escala: [['08:00', '12:00'], ['13:30', '17:54']]
// vira uma barra por trecho, com o intervalo escrito no espaço entre elas, e no fim o +, o total
// do dia e as ações (copiar, no horário padrão). Clicar na barra abre a entrada e a saída daquele
// trecho; o + abre um trecho novo. Embaixo, sempre ocupando o mesmo espaço, os avisos do dia; a
// barra, o intervalo ou o total que causa cada aviso fica amarelo.
// `faixa` ({ ini, fim }, em horas) deixa as réguas de vários dias (horário padrão) na mesma escala.

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  label: { type: String, default: '' },
  faixa: { type: Object, default: null },
  cabecalho: { type: Boolean, default: false },
  // Os avisos de jornada são do colaborador; o horário da loja não tem
  avisar: { type: Boolean, default: true },
})
const emit = defineEmits(['update:modelValue'])

const $q = useQuasar()

// Celular: a régua vai para a linha de baixo, na largura toda
const celular = computed(() => $q.screen.lt.sm)

const HORA = /^([01]\d|2[0-3]):[0-5]\d$/

const paraMinutos = (hhmm) => {
  const [h, m] = String(hhmm).split(':').map(Number)
  return h * 60 + m
}

const completo = ([ini, fim]) => HORA.test(ini || '') && HORA.test(fim || '')

const trechos = computed(() => props.modelValue.filter(completo))

const ordena = (lista) => [...lista].sort((a, b) => paraMinutos(a[0]) - paraMinutos(b[0]))

// Fim do trecho em minutos; o que vira a meia-noite passa de 1440
const fimMinutos = ([ini, fim]) => {
  const b = paraMinutos(fim)
  return b < paraMinutos(ini) ? b + 1440 : b
}

// --- trecho aberto no popup ---

// O índice do trecho, ou -1 para o novo
const aberto = ref(null)
const form = ref({ ini: '', fim: '' })

const trechoForm = computed(() => [form.value.ini, form.value.fim])

// O que a régua mostra: enquanto o popup está aberto, com o trecho que está sendo digitado, para a
// barra, o intervalo, o total e os avisos mudarem antes do OK (Cancelar volta ao que era). A
// ordem não muda durante a edição, para a barra aberta não trocar de lugar com outra.
const exibidos = computed(() => {
  if (aberto.value === null || !completo(trechoForm.value)) return trechos.value
  const lista = trechos.value.map((t) => [...t])
  if (aberto.value >= 0) lista[aberto.value] = trechoForm.value
  else lista.push(trechoForm.value)
  return lista
})

const ordenados = computed(() => ordena(exibidos.value))

// --- régua ---

// A faixa do horário padrão (a mesma nos seis dias), esticada se o trecho digitado sair dela
const escala = computed(() => {
  const propria = faixaHorario(exibidos.value)
  if (!props.faixa) return propria
  if (!exibidos.value.length) return props.faixa
  return {
    ini: Math.min(props.faixa.ini, propria.ini),
    fim: Math.max(props.faixa.fim, propria.fim),
  }
})

const horas = computed(() => {
  const lista = []
  for (let h = escala.value.ini; h < escala.value.fim; h++) lista.push(h)
  return lista
})

const largura = computed(() => (escala.value.fim - escala.value.ini) * 60)

const posicao = (minutos) => ((minutos - escala.value.ini * 60) / largura.value) * 100

const estiloFaixa = (a, b) => ({
  left: `${posicao(a)}%`,
  width: `${posicao(b) - posicao(a)}%`,
  top: '4px',
  height: '24px',
  lineHeight: '24px',
})

// Largura da régua na tela, para o texto da barra e as horas do cabeçalho caberem
const larguraRegua = ref(0)
const pxPorHora = computed(() => (larguraRegua.value / largura.value) * 60)
const px = (minutos) => (minutos / 60) * pxPorHora.value

// O texto da barra é o que cabe nela: o horário inteiro, só a entrada ou nada
const textoTrecho = (t) => {
  if (!larguraRegua.value) return `${t[0]}–${t[1]}`
  const w = px(fimMinutos(t) - paraMinutos(t[0]))
  if (w >= 86) return `${t[0]}–${t[1]}`
  if (w >= 40) return t[0]
  return ''
}

const estiloHora = (h) => ({ left: `${posicao(h * 60)}%`, width: `${100 / horas.value.length}%` })

// Régua estreita: a hora aparece de duas em duas, ou de três em três, para não encavalar
const passoHora = computed(() =>
  larguraRegua.value ? Math.max(1, Math.ceil(30 / pxPorHora.value)) : 1,
)

// Espaço entre um trecho e o seguinte, com o intervalo escrito se couber
const intervalos = computed(() =>
  ordenados.value.slice(1).flatMap((t, i) => {
    const anterior = ordenados.value[i]
    const a = fimMinutos(anterior)
    const b = paraMinutos(t[0])
    if (b <= a) return []
    const minutos = intervalosHorario([anterior, t])[0]
    return [{ i, a, b, minutos, texto: px(b - a) >= 28 ? formataMinutos(minutos) : '' }]
  }),
)

// --- avisos ---

// Os mesmos avisos da célula da escala
const avisos = computed(() => (props.avisar ? avisosHorario(ordenados.value) : []))

const trechoAmarelo = (t) =>
  avisos.value.includes('Mais de 5h30 sem intervalo') && minutosHorario([t]) > 330

const intervaloAmarelo = (iv) =>
  avisos.value.includes('Almoço menor que 1 h') ||
  (avisos.value.includes('Almoço maior que 2 h') && iv.minutos > 120)

const totalAmarelo = computed(() => avisos.value.includes('Mais de 10 h no dia'))

const total = computed(() => {
  const minutos = minutosHorario(exibidos.value)
  return minutos ? formataMinutos(minutos) : ''
})

// --- editar um trecho ---

const abrir = (i) => {
  const t = i >= 0 ? trechos.value[i] : ['', '']
  form.value = { ini: t[0], fim: t[1] }
  aberto.value = i
}

const mostra = (i, v) => {
  if (v) abrir(i)
  else if (aberto.value === i) aberto.value = null
}

const validaHora = (v) => HORA.test(v || '') || 'Hora inválida'

// O trecho não pode encavalar em outro do mesmo dia (entrada antes da saída do anterior)
const encavala = () => {
  const t = trechoForm.value
  if (!completo(t)) return null
  const a = paraMinutos(t[0])
  const b = fimMinutos(t)
  return trechos.value.find(
    (o, i) => i !== aberto.value && a < fimMinutos(o) && paraMinutos(o[0]) < b,
  )
}
const semEncavalar = () => {
  const o = encavala()
  return !o || `Encavala com ${o[0]}–${o[1]}`
}

// As horas do trecho digitado, no campo Total do popup; amarelo acima de 5h30, como a barra
const horasForm = computed(() =>
  completo(trechoForm.value) ? formataMinutos(minutosHorario([trechoForm.value])) : '',
)
const formAmarelo = computed(
  () => props.avisar && completo(trechoForm.value) && minutosHorario([trechoForm.value]) > 330,
)

// Os trechos ficam em ordem de entrada
const salvarTrecho = () => {
  emit('update:modelValue', ordena(exibidos.value))
  aberto.value = null
}

const excluirTrecho = () => {
  emit(
    'update:modelValue',
    trechos.value.filter((_, i) => i !== aberto.value),
  )
  aberto.value = null
}
</script>

<template>
  <div>
    <!-- Computador: as horas em cima, alinhadas com a régua -->
    <div v-if="cabecalho && !celular" class="row items-end no-wrap text-caption text-grey-7">
      <div v-if="label" class="q-mr-sm" style="width: 72px; min-width: 72px" />
      <div class="text-center" style="width: 56px; min-width: 56px">Total</div>
      <div class="col relative-position q-ml-sm" style="height: 20px">
        <div
          v-for="h in horas"
          :key="h"
          class="absolute text-center"
          :class="h % passoHora === 0 ? '' : 'invisible'"
          :style="{ ...estiloHora(h), top: 0 }"
        >
          {{ String(h % 24).padStart(2, '0') }}h
        </div>
      </div>
      <div class="q-ml-sm" style="width: 32px; min-width: 32px" />
      <div v-if="$slots.acoes" style="width: 32px; min-width: 32px" />
    </div>

    <!-- Computador: nome, total, régua e botões numa linha. Celular: nome, total e botões numa
    linha, e embaixo as horas (no primeiro dia) e a régua, na largura toda -->
    <div class="row items-center" :class="[celular ? '' : 'no-wrap', avisar ? '' : 'q-mb-sm']">
      <div v-if="label" class="text-body2 q-mr-sm" style="width: 72px; min-width: 72px">
        {{ label }}
      </div>
      <div
        class="text-center text-body2 rounded-borders"
        :class="totalAmarelo ? 'bg-yellow-4 text-grey-10' : 'text-grey-8'"
        style="width: 56px; min-width: 56px; line-height: 24px"
      >
        {{ total }}
      </div>
      <q-space v-if="celular" />

      <div
        v-if="cabecalho && celular"
        class="col-12 relative-position text-caption text-grey-7 q-mt-xs"
        style="order: 1; height: 20px"
      >
        <div
          v-for="h in horas"
          :key="h"
          class="absolute text-center"
          :class="h % passoHora === 0 ? '' : 'invisible'"
          :style="{ ...estiloHora(h), top: 0 }"
        >
          {{ String(h % 24).padStart(2, '0') }}h
        </div>
      </div>

      <div
        class="relative-position bg-grey-2 rounded-borders"
        :class="celular ? 'col-12 q-mt-xs' : 'col q-ml-sm'"
        :style="{ height: '32px', order: celular ? 2 : 0 }"
      >
        <q-resize-observer @resize="(t) => (larguraRegua = t.width)" />
        <div
          v-if="!exibidos.length"
          class="absolute-full flex flex-center text-caption text-grey-6"
        >
          Sem horário
        </div>
        <div
          v-for="iv in intervalos"
          :key="'i' + iv.i"
          class="absolute rounded-borders text-caption text-center ellipsis"
          :class="intervaloAmarelo(iv) ? 'bg-yellow-4 text-grey-10' : 'text-grey-7'"
          :style="estiloFaixa(iv.a, iv.b)"
        >
          {{ iv.texto }}
        </div>
        <div
          v-for="(t, i) in exibidos"
          :key="i"
          tabindex="0"
          class="absolute rounded-borders text-caption text-center ellipsis cursor-pointer"
          :class="trechoAmarelo(t) ? 'bg-yellow-6 text-grey-10' : 'bg-primary text-white'"
          :style="estiloFaixa(paraMinutos(t[0]), fimMinutos(t))"
        >
          {{ textoTrecho(t) }}
          <q-tooltip v-if="aberto !== i">
            {{ t[0] }}–{{ t[1] }} · {{ formataMinutos(minutosHorario([t])) }}
          </q-tooltip>
          <q-menu
            :model-value="aberto === i"
            no-refocus
            anchor="bottom middle"
            self="top middle"
            @update:model-value="mostra(i, $event)"
          >
            <q-form class="q-pa-md" style="width: 340px" @submit.prevent="salvarTrecho()">
              <div class="text-caption text-grey-7 q-mb-sm">Trecho {{ i + 1 }}</div>
              <div class="row q-col-gutter-sm">
                <div class="col-4">
                  <MgInput
                    v-model="form.ini"
                    label="Entrada"
                    mask="##:##"
                    input-class="text-center"
                    autofocus
                    :rules="[validaHora]"
                  />
                </div>
                <div class="col-4">
                  <MgInput
                    v-model="form.fim"
                    label="Saída"
                    mask="##:##"
                    input-class="text-center"
                    :rules="[validaHora, semEncavalar]"
                  />
                </div>
                <div class="col-4">
                  <MgInput
                    :model-value="horasForm"
                    label="Total"
                    input-class="text-center"
                    disable
                    :bg-color="formAmarelo ? 'yellow-4' : undefined"
                  />
                </div>
              </div>
              <div class="row items-center q-mt-sm">
                <q-btn flat label="Excluir" color="red-5" tabindex="-1" @click="excluirTrecho()" />
                <q-space />
                <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
                <q-btn flat label="OK" color="primary" type="submit" />
              </div>
            </q-form>
          </q-menu>
        </div>
      </div>

      <div class="flex flex-center q-ml-sm" style="width: 32px; min-width: 32px">
        <q-btn flat dense round size="sm" color="primary" icon="add" tabindex="-1">
          <q-tooltip v-if="aberto !== -1">Adicionar trecho</q-tooltip>
          <q-menu
            :model-value="aberto === -1"
            no-refocus
            anchor="bottom middle"
            self="top middle"
            @update:model-value="mostra(-1, $event)"
          >
            <q-form class="q-pa-md" style="width: 340px" @submit.prevent="salvarTrecho()">
              <div class="text-caption text-grey-7 q-mb-sm">Trecho novo</div>
              <div class="row q-col-gutter-sm">
                <div class="col-4">
                  <MgInput
                    v-model="form.ini"
                    label="Entrada"
                    mask="##:##"
                    input-class="text-center"
                    autofocus
                    :rules="[validaHora]"
                  />
                </div>
                <div class="col-4">
                  <MgInput
                    v-model="form.fim"
                    label="Saída"
                    mask="##:##"
                    input-class="text-center"
                    :rules="[validaHora, semEncavalar]"
                  />
                </div>
                <div class="col-4">
                  <MgInput
                    :model-value="horasForm"
                    label="Total"
                    input-class="text-center"
                    disable
                    :bg-color="formAmarelo ? 'yellow-4' : undefined"
                  />
                </div>
              </div>
              <div class="row justify-end q-mt-sm">
                <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
                <q-btn flat label="OK" color="primary" type="submit" />
              </div>
            </q-form>
          </q-menu>
        </q-btn>
      </div>
      <div v-if="$slots.acoes" class="flex flex-center" style="width: 32px; min-width: 32px">
        <slot name="acoes" />
      </div>
    </div>

    <!-- Avisos do dia: a linha existe sempre, para a altura não mudar (no celular, quebra se
    não couber) -->
    <div
      v-if="avisar"
      class="row items-center text-caption text-orange-9 q-mb-xs"
      :class="celular ? '' : 'no-wrap'"
      style="min-height: 22px"
    >
      <template v-if="!celular">
        <div v-if="label" class="q-mr-sm" style="width: 72px; min-width: 72px" />
        <div class="q-mr-sm" style="width: 56px; min-width: 56px" />
      </template>
      <template v-if="avisos.length">
        <q-icon name="warning" size="16px" class="q-mr-xs" />
        <span :class="celular ? '' : 'text-no-wrap'">{{ avisos.join(' · ') }}</span>
      </template>
    </div>
  </div>
</template>
