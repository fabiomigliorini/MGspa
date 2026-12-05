<script setup>
// Uma linha do extrato do banco na linha do tempo da conciliação (TASK-301): uma linha só, a
// hora, o histórico com o nome de quem pagou e o valor; o resto no tooltip.
import { computed } from 'vue'
import { formataNumero, formataTimestamp, formataCnpjCpf } from '@components/formatters'

const props = defineProps({
  l: { type: Object, required: true },
  // o dia em que a linha aparece: a data só sai quando é outra
  dia: { type: String, required: true },
  marcavel: { type: Boolean, default: false },
  marcado: { type: Boolean, default: false },
})
const emit = defineEmits(['alternar', 'voltar'])

const cinza = computed(() => !!(props.l.ignorado || props.l.antes))

// quando o dinheiro andou: no dia da linha do tempo, só a hora; noutro, dd/mm hh:mm
const hora = computed(() => {
  const m = props.l.movimento
  if (!m) return props.l.transacao === props.dia ? '' : ddmm(props.l.transacao)
  return m.slice(0, 10) === props.dia ? m.slice(11, 16) : `${ddmm(m)} ${m.slice(11, 16)}`
})
const ddmm = (d) => `${d.slice(8, 10)}/${d.slice(5, 7)}`

// no BB o complemento começa com "31/10 09:49 04470451000143 NOME": fica só o nome
const nome = computed(() =>
  (props.l.observacoes || '')
    .replace(/^\d{2}\/\d{2}(\s+\d{2}:\d{2})?\s*/, '')
    .replace(/^\d{11,14}\s*/, '')
    .trim(),
)
const titulo = computed(() => props.l.historico || props.l.observacoes || 'Sem histórico')
</script>

<template>
  <div
    class="row no-wrap items-center q-px-sm rounded-borders"
    :class="{ 'cursor-pointer': marcavel, 'bg-blue-2': marcado, 'text-grey-6': cinza }"
    style="min-height: 32px"
    @click="marcavel && emit('alternar')"
  >
    <div class="text-caption text-grey-6 no-wrap" style="min-width: 40px">{{ hora }}</div>
    <div class="col ellipsis">
      {{ titulo }}
      <span v-if="l.historico && nome" class="text-grey-7"> · {{ nome }}</span>
    </div>
    <template v-if="l.antes">
      <q-badge color="grey-5" label="antes do razão" class="q-ml-sm" />
    </template>
    <template v-else-if="l.ignorado">
      <q-badge color="grey-5" label="ignorada" class="q-ml-sm" />
      <q-btn flat dense round size="sm" color="grey-7" icon="undo" @click.stop="emit('voltar')">
        <q-tooltip>Voltar para as pendentes</q-tooltip>
      </q-btn>
    </template>
    <div
      class="text-right q-pl-sm no-wrap"
      :class="cinza ? '' : l.valor < 0 ? 'text-red-8' : 'text-blue-8'"
      style="min-width: 84px"
    >
      {{ formataNumero(l.valor) }}
    </div>
    <q-tooltip :delay="700" anchor="top middle" self="bottom middle">
      <div>{{ titulo }}</div>
      <div v-if="l.observacoes && l.historico">{{ l.observacoes }}</div>
      <div>
        dia do banco {{ l.transacao.split('-').reverse().join('/') }}
        <template v-if="l.numero"> · doc {{ l.numero }}</template>
        <template v-if="l.cpfcnpj"> · {{ formataCnpjCpf(l.cpfcnpj) }}</template>
      </div>
      <div v-if="l.ignorado">
        ignorada por {{ l.usuarioignorado }} em {{ formataTimestamp(l.ignorado) }}
      </div>
    </q-tooltip>
  </div>
</template>
