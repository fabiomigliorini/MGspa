<script setup>
// Uma linha de um lado (razão ou extrato) na linha do tempo da conciliação (TASK-301): o texto e
// o caption, o valor, o ícone de marcar para conciliar (só na pendente) e o saldo corrente
// daquele lado. Clicar na linha abre o detalhe.
import { formataNumero } from '@components/formatters'

defineProps({
  titulo: { type: String, required: true },
  caption: { type: String, default: '' },
  valor: { type: Number, required: true },
  // null: a linha não entra no saldo (fora do período)
  saldo: { type: Number, default: null },
  mostrarSaldo: { type: Boolean, default: true },
  marcavel: { type: Boolean, default: false },
  marcado: { type: Boolean, default: false },
  cinza: { type: Boolean, default: false },
  // abre o detalhe por rota (o pagamento); sem rota, emite abrir
  to: { type: Object, default: null },
})
const emit = defineEmits(['marcar', 'abrir'])

const sinal = (v) => (v > 0 ? '+' : '') + formataNumero(v)
</script>

<template>
  <q-item
    clickable
    :to="to ?? undefined"
    class="rounded-borders q-px-sm"
    :class="{ 'bg-blue-1': marcado, 'text-grey-6': cinza }"
    style="min-height: 48px"
    @click="!to && emit('abrir')"
  >
    <q-item-section top style="min-width: 0">
      <q-item-label class="ellipsis">{{ titulo }}</q-item-label>
      <q-item-label v-if="caption" caption class="ellipsis">{{ caption }}</q-item-label>
    </q-item-section>
    <q-item-section side top class="q-pl-sm" style="width: 96px">
      <q-item-label
        class="text-weight-bold no-wrap"
        :class="cinza ? 'text-grey-6' : valor < 0 ? 'text-red-8' : 'text-green-8'"
      >
        {{ sinal(valor) }}
      </q-item-label>
    </q-item-section>
    <q-item-section side top class="q-pl-none" style="width: 32px">
      <q-btn
        v-if="marcavel"
        flat
        dense
        round
        size="sm"
        :color="marcado ? 'primary' : 'grey-6'"
        :icon="marcado ? 'check_circle' : 'add_link'"
        @click.stop.prevent="emit('marcar')"
      >
        <q-tooltip>{{ marcado ? 'Desmarcar' : 'Marcar para conciliar' }}</q-tooltip>
      </q-btn>
    </q-item-section>
    <q-item-section v-if="mostrarSaldo" side top class="q-pl-none" style="width: 96px">
      <q-item-label class="no-wrap" :class="saldo < 0 ? 'text-red-8' : 'text-grey-8'">
        {{ saldo === null ? '' : formataNumero(saldo) }}
      </q-item-label>
    </q-item-section>
  </q-item>
</template>
