<script setup>
import MgInput from '@components/MgInput.vue'
import { computed } from 'vue'
import { avisosHorario, formataMinutos, intervalosHorario, minutosHorario } from 'src/utils/escala'

// Horário de um dia numa linha: [['08:00', '12:00'], ['13:30', '17:54']], cada trecho com a
// entrada e a saída lado a lado; o intervalo entre os trechos é o almoço. Embaixo, as horas de
// cada trecho, o intervalo e os avisos. Trecho com as duas horas apagadas some ao salvar.

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  label: { type: String, default: 'Horário' },
  autofocus: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

const HORA = /^([01]\d|2[0-3]):[0-5]\d$/

const hora = (v) => HORA.test(v || '')
const completo = ([ini, fim]) => hora(ini) && hora(fim)

const validaHora = (v) => !v || HORA.test(v) || 'Hora inválida'
const informe = (outra) => (v) => !!v || !outra || 'Informe a hora'

// Dia sem horário mostra um trecho vazio para digitar
const trechos = computed(() => (props.modelValue.length ? props.modelValue : [['', '']]))

const preenchidos = computed(() => trechos.value.filter(([ini, fim]) => ini || fim))

const total = computed(() => {
  const minutos = minutosHorario(trechos.value.filter(completo))
  return minutos ? formataMinutos(minutos) : ''
})

// "2h30 + 5h54 · intervalo de 2h", quando todos os trechos digitados estão completos
const resumo = computed(() => {
  const lista = preenchidos.value
  if (lista.length < 2 || !lista.every(completo)) return ''
  const horas = lista.map((t) => formataMinutos(minutosHorario([t]))).join(' + ')
  const intervalos = intervalosHorario(lista).map(formataMinutos)
  const texto = intervalos.length === 1 ? 'intervalo de' : 'intervalos de'
  return `${horas} · ${texto} ${intervalos.join(' e ')}`
})

// Os mesmos avisos da célula da escala
const avisos = computed(() =>
  preenchidos.value.every(completo) ? avisosHorario(preenchidos.value) : [],
)

const altera = (i, j, valor) => {
  const novo = trechos.value.map((t) => [...t])
  novo[i][j] = valor || ''
  emit('update:modelValue', novo)
}

const adiciona = () => {
  const ultimo = trechos.value[trechos.value.length - 1]
  emit('update:modelValue', [...trechos.value.map((t) => [...t]), [ultimo?.[1] || '', '']])
}
</script>

<template>
  <div>
    <div class="row items-center no-wrap">
      <div class="text-body2 q-mr-sm" style="width: 72px">{{ label }}</div>
      <div class="col row items-center">
        <div
          v-for="(trecho, i) in trechos"
          :key="i"
          class="row items-center no-wrap q-mr-md q-my-xs"
        >
          <MgInput
            :model-value="trecho[0]"
            placeholder="Entrada"
            mask="##:##"
            input-class="text-center"
            hide-bottom-space
            style="width: 76px"
            :autofocus="autofocus && i === 0"
            :rules="[validaHora, informe(trecho[1])]"
            @update:model-value="altera(i, 0, $event)"
          />
          <span class="q-mx-xs text-grey-6">–</span>
          <MgInput
            :model-value="trecho[1]"
            placeholder="Saída"
            mask="##:##"
            input-class="text-center"
            hide-bottom-space
            style="width: 76px"
            :rules="[validaHora, informe(trecho[0])]"
            @update:model-value="altera(i, 1, $event)"
          />
        </div>
      </div>
      <MgInput
        :model-value="total"
        input-class="text-center"
        disable
        class="q-mr-sm"
        style="width: 64px"
      />
      <slot name="acoes" />
      <q-btn
        flat
        dense
        round
        size="sm"
        color="primary"
        icon="add"
        tabindex="-1"
        @click="adiciona()"
      >
        <q-tooltip>Adicionar trecho</q-tooltip>
      </q-btn>
    </div>
    <div class="row no-wrap text-caption q-mb-xs">
      <div style="width: 80px" />
      <div class="col">
        <span class="text-grey-7">{{ resumo }}</span>
        <span v-for="a in avisos" :key="a" class="text-orange-8 q-ml-sm text-no-wrap">
          <q-icon name="warning" size="16px" />
          {{ a }}
        </span>
        &nbsp;
      </div>
    </div>
  </div>
</template>
