<script setup>
import MgInput from '@components/MgInput.vue'
import { computed } from 'vue'
import { avisosHorario, formataMinutos, intervalosHorario, minutosHorario } from 'src/utils/escala'

// Trechos do horário: [['08:00', '12:00'], ['13:30', '17:54']]. Cada linha é
// entrada e saída; o intervalo entre as linhas é o almoço.

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  label: { type: String, default: 'Horário' },
  autofocus: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

const HORA = /^([01]\d|2[0-3]):[0-5]\d$/

const validaHora = (v) => !v || HORA.test(v) || 'Hora inválida'
const obrigatorio = (v) => !!v || 'Informe a hora'

const hora = (v) => HORA.test(v || '')
const completo = ([ini, fim]) => hora(ini) && hora(fim)

const completos = computed(() => props.modelValue.filter(completo))

const total = computed(() => formataMinutos(minutosHorario(completos.value)))

// Horas do trecho, quando entrada e saída estão digitadas
const horasTrecho = (trecho) => (completo(trecho) ? formataMinutos(minutosHorario([trecho])) : '')

// Intervalo depois do trecho i, embaixo da saída dele, quando a saída e a entrada do seguinte
// estão digitadas
const intervaloDepois = (i) => {
  const trecho = props.modelValue[i]
  const seguinte = props.modelValue[i + 1]
  if (!hora(trecho[1]) || !hora(seguinte?.[0])) return undefined
  return `Intervalo ${formataMinutos(intervalosHorario([trecho, seguinte])[0])}`
}

// Os mesmos avisos da célula da escala, quando todos os trechos estão digitados. Ficam ao lado
// do total, na linha que já existe, para a janela não mudar de tamanho enquanto se digita.
const avisos = computed(() =>
  props.modelValue.every(completo) ? avisosHorario(props.modelValue) : [],
)

const altera = (i, j, valor) => {
  const novo = props.modelValue.map((t) => [...t])
  novo[i][j] = valor
  emit('update:modelValue', novo)
}

const adiciona = () => {
  const ultimo = props.modelValue[props.modelValue.length - 1]
  emit('update:modelValue', [...props.modelValue.map((t) => [...t]), [ultimo?.[1] || '', '']])
}

const remove = (i) => {
  emit(
    'update:modelValue',
    props.modelValue.filter((_, k) => k !== i),
  )
}
</script>

<template>
  <div>
    <div class="row items-center q-mb-sm">
      <div class="text-caption text-grey-7">{{ label }}</div>
      <q-space />
      <slot name="acoes" />
      <q-btn flat dense round size="sm" color="primary" icon="add" @click="adiciona()">
        <q-tooltip>Adicionar trecho</q-tooltip>
      </q-btn>
    </div>
    <div v-if="!modelValue.length" class="text-caption text-grey-6 q-mb-sm">Sem horário</div>
    <div v-for="(trecho, i) in modelValue" :key="i" class="row q-col-gutter-sm items-start no-wrap">
      <div class="col">
        <MgInput
          :model-value="trecho[0]"
          label="Entrada"
          mask="##:##"
          input-class="text-center"
          :autofocus="autofocus && i === 0"
          :rules="[obrigatorio, validaHora]"
          @update:model-value="altera(i, 0, $event)"
        />
      </div>
      <div class="col">
        <MgInput
          :model-value="trecho[1]"
          label="Saída"
          mask="##:##"
          input-class="text-center"
          :hint="intervaloDepois(i)"
          :rules="[obrigatorio, validaHora]"
          @update:model-value="altera(i, 1, $event)"
        />
      </div>
      <div class="col-3">
        <MgInput
          :model-value="horasTrecho(trecho)"
          label="Horas"
          input-class="text-center"
          disable
        />
      </div>
      <div class="col-auto q-pt-md">
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="close"
          tabindex="-1"
          @click="remove(i)"
        >
          <q-tooltip>Remover trecho</q-tooltip>
        </q-btn>
      </div>
    </div>
    <div v-if="modelValue.length" class="row q-col-gutter-sm items-center no-wrap">
      <div class="col text-orange-8">
        <div v-for="a in avisos" :key="a" class="row items-center no-wrap">
          <q-icon name="warning" size="20px" class="q-mr-sm" />
          {{ a }}
        </div>
      </div>
      <div class="col-3">
        <MgInput :model-value="total" label="Total" input-class="text-center" disable />
      </div>
      <div class="col-auto">
        <q-btn flat dense round size="sm" icon="close" class="invisible" disable tabindex="-1" />
      </div>
    </div>
  </div>
</template>
