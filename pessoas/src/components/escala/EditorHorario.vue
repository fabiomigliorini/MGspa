<script setup>
import MgInput from '@components/MgInput.vue'
import { computed } from 'vue'
import { avisosHorario, formataMinutos, minutosHorario } from 'src/utils/escala'

// Horário de um dia numa linha de grade: [['08:00', '12:00'], ['13:30', '17:54']] vira
// Entrada 1 | Saída 1 | Total 1 | Entrada 2 | Saída 2 | Total 2 | + | Total dia | (ações) | ⚠.
// As colunas têm largura fixa, então as linhas de vários dias (horário padrão) ficam alinhadas
// e o cabeçalho (cabecalho) serve para todas. `colunas` é o número de trechos da grade: o dia
// com menos trechos mostra os que faltam vazios. Trecho com as duas horas apagadas some ao salvar.

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  label: { type: String, default: '' },
  colunas: { type: Number, default: 1 },
  cabecalho: { type: Boolean, default: false },
  autofocus: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

const HORA = /^([01]\d|2[0-3]):[0-5]\d$/

const hora = (v) => HORA.test(v || '')
const completo = ([ini, fim]) => hora(ini) && hora(fim)

// A regra devolve false, sem texto: o erro fica só na borda vermelha, sem a mensagem embaixo do
// campo (que aumentava a altura da linha) e sem o ícone (que cobria a hora)
const validaHora = (v) => !v || HORA.test(v)
const informe = (outra) => (v) => !!v || !outra

// Os trechos do dia, completados com vazios até o número de colunas da grade
const trechos = computed(() => {
  const n = Math.max(props.colunas, props.modelValue.length, 1)
  return Array.from({ length: n }, (_, i) => props.modelValue[i] || ['', ''])
})

const preenchidos = computed(() => trechos.value.filter(([ini, fim]) => ini || fim))

const horas = (t) => (completo(t) ? formataMinutos(minutosHorario([t])) : '')

const total = computed(() => {
  const minutos = minutosHorario(trechos.value.filter(completo))
  return minutos ? formataMinutos(minutos) : ''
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
    <div v-if="cabecalho" class="row items-end no-wrap text-caption text-grey-7 q-mb-xs">
      <div v-if="label" class="q-mr-sm" style="width: 72px; min-width: 72px" />
      <template v-for="(t, i) in trechos" :key="i">
        <div class="text-center" style="width: 66px; min-width: 66px">Entrada {{ i + 1 }}</div>
        <div class="text-center q-ml-xs" style="width: 66px; min-width: 66px">
          Saída {{ i + 1 }}
        </div>
        <div class="text-center q-ml-xs q-mr-sm" style="width: 60px; min-width: 60px">
          Total {{ i + 1 }}
        </div>
      </template>
      <div class="q-mr-sm" style="width: 32px; min-width: 32px" />
      <div class="text-center" style="width: 68px; min-width: 68px">Total dia</div>
      <div v-if="$slots.acoes" style="width: 32px; min-width: 32px" />
      <div style="width: 24px; min-width: 24px" />
    </div>

    <div class="row items-center no-wrap q-mb-sm">
      <div v-if="label" class="text-body2 q-mr-sm" style="width: 72px; min-width: 72px">
        {{ label }}
      </div>
      <template v-for="(trecho, i) in trechos" :key="i">
        <MgInput
          :model-value="trecho[0]"
          mask="##:##"
          input-class="text-center"
          hide-bottom-space
          no-error-icon
          style="width: 66px; min-width: 66px"
          :autofocus="autofocus && i === 0"
          :rules="[validaHora, informe(trecho[1])]"
          @update:model-value="altera(i, 0, $event)"
        />
        <MgInput
          :model-value="trecho[1]"
          mask="##:##"
          input-class="text-center"
          hide-bottom-space
          no-error-icon
          class="q-ml-xs"
          style="width: 66px; min-width: 66px"
          :rules="[validaHora, informe(trecho[0])]"
          @update:model-value="altera(i, 1, $event)"
        />
        <MgInput
          :model-value="horas(trecho)"
          input-class="text-center"
          disable
          class="q-ml-xs q-mr-sm"
          style="width: 60px; min-width: 60px"
        />
      </template>
      <div class="flex flex-center q-mr-sm" style="width: 32px; min-width: 32px">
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
      <MgInput
        :model-value="total"
        input-class="text-center"
        disable
        style="width: 68px; min-width: 68px"
      />
      <div v-if="$slots.acoes" class="flex flex-center" style="width: 32px; min-width: 32px">
        <slot name="acoes" />
      </div>
      <div class="flex flex-center" style="width: 24px; min-width: 24px">
        <q-icon v-if="avisos.length" name="warning" color="orange-8" size="20px">
          <q-tooltip>
            <div v-for="a in avisos" :key="a">{{ a }}</div>
          </q-tooltip>
        </q-icon>
      </div>
    </div>
  </div>
</template>
