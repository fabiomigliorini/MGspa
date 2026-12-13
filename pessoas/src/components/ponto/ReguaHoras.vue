<script setup>
import { computed, ref } from 'vue'

// As horas em cima da régua do dia (TASK-316), alinhadas com a ReguaPonto. Embaixo de
// cada hora, se vier, um número (quantos estão na loja); o 0 e o 1 em laranja.
// Régua estreita: a hora aparece de duas em duas, ou de três em três.

const props = defineProps({
  ini: { type: Number, default: 7 },
  fim: { type: Number, default: 19 },
  contagens: { type: Array, default: null },
})

const largura = ref(0)
const horas = computed(() => {
  const lista = []
  for (let h = props.ini; h < props.fim; h++) lista.push(h)
  return lista
})
const pxPorHora = computed(() => (largura.value ? largura.value / horas.value.length : 0))
const passo = computed(() => (pxPorHora.value ? Math.max(1, Math.ceil(30 / pxPorHora.value)) : 1))
const mostraHora = (h) => h % passo.value === 0

const estilo = (h) => ({
  left: `${((h - props.ini) / (props.fim - props.ini)) * 100}%`,
  width: `${100 / horas.value.length}%`,
  top: 0,
})

const mostraNumero = (h, n) =>
  n !== null &&
  n !== undefined &&
  (!pxPorHora.value || pxPorHora.value >= 18 || mostraHora(h) || n <= 1)
</script>

<template>
  <div class="relative-position" :style="{ height: contagens ? '34px' : '16px' }">
    <q-resize-observer @resize="(t) => (largura = t.width)" />
    <div
      v-for="(h, i) in horas"
      :key="h"
      class="absolute text-center text-caption"
      :style="estilo(h)"
    >
      <div class="text-grey-7" :class="mostraHora(h) ? '' : 'invisible'" style="line-height: 16px">
        {{ String(h).padStart(2, '0') }}h
      </div>
      <div
        v-if="contagens"
        class="text-weight-medium"
        :class="contagens[i] !== null && contagens[i] <= 1 ? 'text-orange-8' : ''"
      >
        {{ mostraNumero(h, contagens[i]) ? contagens[i] : '' }}
      </div>
    </div>
  </div>
</template>
