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

// Intervalo antes do trecho i, quando a saída do anterior e a entrada dele estão digitadas
const intervaloAntes = (i) => {
  const anterior = props.modelValue[i - 1]
  const trecho = props.modelValue[i]
  if (!hora(anterior?.[1]) || !hora(trecho[0])) return ''
  return formataMinutos(intervalosHorario([anterior, trecho])[0])
}

// Os mesmos avisos da célula da escala, quando todos os trechos estão digitados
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
      <div class="text-caption text-grey-7 q-mr-sm">{{ total }}</div>
      <q-btn flat dense round size="sm" color="primary" icon="add" @click="adiciona()">
        <q-tooltip>Adicionar trecho</q-tooltip>
      </q-btn>
    </div>
    <div v-if="!modelValue.length" class="text-caption text-grey-6 q-mb-sm">Sem horário</div>
    <template v-for="(trecho, i) in modelValue" :key="i">
      <div v-if="i > 0 && intervaloAntes(i)" class="text-caption text-grey-7 q-mb-sm">
        Intervalo de {{ intervaloAntes(i) }}
      </div>
      <div class="row q-col-gutter-sm items-start">
        <div class="col">
          <MgInput
            :model-value="trecho[0]"
            label="Entrada"
            mask="##:##"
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
            :rules="[obrigatorio, validaHora]"
            @update:model-value="altera(i, 1, $event)"
          />
        </div>
        <div class="col-2 q-pt-lg text-caption text-grey-7">{{ horasTrecho(trecho) }}</div>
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
    </template>
    <div v-for="a in avisos" :key="a" class="row items-center no-wrap text-orange-8 q-mb-sm">
      <q-icon name="warning" size="20px" class="q-mr-sm" />
      {{ a }}
    </div>
  </div>
</template>
