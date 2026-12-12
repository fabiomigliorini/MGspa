<script setup>
import { formataDiaSemana } from '@components/formatters'
import { textoHorario } from 'src/utils/escala'

// Os sete dias de uma semana como o colaborador vê, no Minha escala e na janela
// do ciente (doc-10). Cada dia vem do MeuPainelEscalaService::linha da API.

defineProps({
  dias: { type: Array, default: () => [] },
})

const classeDia = (d) => {
  if (d.afastamento) return 'bg-purple-1'
  if (d.tipo === 'F' || d.tipo === 'H') return 'bg-green-1'
  return ''
}
</script>

<template>
  <q-list separator>
    <q-item v-for="d in dias" :key="d.data" :class="classeDia(d)">
      <q-item-section avatar style="min-width: 48px">
        <div class="text-caption text-grey-7">{{ formataDiaSemana(d.data) }}</div>
        <div class="text-h6">{{ d.data.slice(8, 10) }}</div>
      </q-item-section>
      <q-item-section>
        <q-item-label v-if="d.afastamento" class="text-purple-8">
          {{ d.afastamento }}
        </q-item-label>
        <q-item-label v-else-if="d.tipo === 'F'" class="text-green-8 text-weight-medium">
          Folga
        </q-item-label>
        <q-item-label v-else-if="d.tipo === 'H'" class="text-green-8 text-weight-medium">
          Feriado
        </q-item-label>
        <q-item-label v-else-if="d.tipo === 'T'">{{
          textoHorario(d.horario) || 'Trabalha, sem horário'
        }}</q-item-label>
        <q-item-label v-else class="text-grey-6">Sem escala</q-item-label>
        <q-item-label caption v-if="d.motivo || (d.tipo === 'T' && d.onde)">
          {{ d.motivo || d.onde }}
        </q-item-label>
      </q-item-section>
      <q-item-section side v-if="d.mudou">
        <q-badge color="orange-8" label="mudou" />
      </q-item-section>
    </q-item>
  </q-list>
</template>
