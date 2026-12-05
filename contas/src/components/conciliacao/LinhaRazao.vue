<script setup>
// Um lançamento do razão na linha do tempo da conciliação (TASK-301): uma linha só, a hora, o
// texto e o valor; o detalhe no tooltip.
import { computed } from 'vue'
import { formataNumero, formataTimestamp } from '@components/formatters'

const props = defineProps({
  l: { type: Object, required: true },
  // o dia em que a linha aparece: a data só sai quando é outra
  dia: { type: String, required: true },
  marcavel: { type: Boolean, default: false },
  marcado: { type: Boolean, default: false },
})
const emit = defineEmits(['alternar'])

const hora = computed(() => {
  const t = props.l.transacao
  return t.slice(0, 10) === props.dia
    ? t.slice(11, 16)
    : `${t.slice(8, 10)}/${t.slice(5, 7)} ${t.slice(11, 16)}`
})
</script>

<template>
  <div
    class="row no-wrap items-center q-px-sm rounded-borders"
    :class="{ 'cursor-pointer': marcavel, 'bg-blue-2': marcado }"
    style="min-height: 32px"
    @click="marcavel && emit('alternar')"
  >
    <div class="text-caption text-grey-6 no-wrap" style="min-width: 40px">{{ hora }}</div>
    <div class="col ellipsis">
      {{ l.texto }}
      <span v-if="l.detalhe" class="text-grey-7"> · {{ l.detalhe }}</span>
    </div>
    <q-badge v-if="l.estado === 'P'" color="amber-8" label="a confirmar" class="q-ml-sm" />
    <div
      class="text-right q-pl-sm no-wrap"
      :class="l.valor < 0 ? 'text-red-8' : 'text-blue-8'"
      style="min-width: 84px"
    >
      {{ formataNumero(l.valor) }}
    </div>
    <q-btn
      v-if="l.codpagamento"
      flat
      dense
      round
      size="sm"
      color="grey-5"
      icon="open_in_new"
      :to="{ name: 'pagamento-detalhe', params: { id: l.codpagamento } }"
      @click.stop
    >
      <q-tooltip>Abrir o pagamento</q-tooltip>
    </q-btn>
    <div v-else style="width: 28px" />
    <q-tooltip :delay="700" anchor="top middle" self="bottom middle">
      <div>{{ l.texto }}</div>
      <div>
        {{ formataTimestamp(l.transacao) }}
        <template v-if="l.detalhe"> · {{ l.detalhe }}</template>
      </div>
    </q-tooltip>
  </div>
</template>
