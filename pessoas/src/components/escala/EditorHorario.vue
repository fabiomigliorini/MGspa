<script setup>
import MgInput from '@components/MgInput.vue'
import { computed } from 'vue'
import { formataMinutos, minutosHorario } from 'src/utils/escala'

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

const completos = computed(() =>
  props.modelValue.filter(([ini, fim]) => HORA.test(ini || '') && HORA.test(fim || '')),
)

const total = computed(() => formataMinutos(minutosHorario(completos.value)))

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
    <div v-for="(trecho, i) in modelValue" :key="i" class="row q-col-gutter-sm items-start">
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
  </div>
</template>
