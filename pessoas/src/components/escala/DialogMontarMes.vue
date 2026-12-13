<script setup>
import { computed, ref, watch } from 'vue'
import MgInputData from '@components/MgInputData.vue'
import { formataData } from '@components/formatters'
import { somaDias } from '@components/utils/datas'
import { escalaStore } from 'stores/escala'

// Montar o rascunho do mês de uma unidade (doc-10): da semana do dia escolhido
// até o último dia da tela, a semana sem escala é montada e a em rascunho, montada
// de novo. A publicada e as anteriores ficam como estão.

const props = defineProps({
  unidade: { type: Object, default: null },
  // o mês da escala é o período do RH (TASK-316)
  codperiodo: { type: Number, required: true },
  // segundas das semanas da tela (as que têm dia no período)
  semanas: { type: Array, default: () => [] },
})
const emit = defineEmits(['montado'])
const dialog = defineModel({ type: Boolean, default: false })

const sEscala = escalaStore()

const inicio = ref(null)

// A tela vai da segunda da primeira semana ao domingo da última, não do dia 1º ao
// fim do mês: o padrão é o primeiro dia da tela, que monta todas as semanas dela.
const ultimoDia = computed(() =>
  props.semanas.length ? somaDias(props.semanas[props.semanas.length - 1], 6) : null,
)

watch(dialog, (aberto) => {
  if (aberto) inicio.value = props.semanas[0] || null
})

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'

const montar = async () => {
  const ret = await sEscala.montarMes(
    props.unidade.codunidadenegocio,
    props.codperiodo,
    inicio.value,
  )
  if (!ret) return
  dialog.value = false
  emit('montado', ret)
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="montar()">
        <q-item-label header class="text-h6">Montar rascunho</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="text-body2 q-mb-md">
            Monta a escala de {{ unidade?.descricao }} pelo rodízio: domingo de folga, a folga da
            semana pela fila do grupo e o horário padrão de cada um.
          </div>
          <div v-if="unidade?.situacao.includes('R')" class="text-body2 text-orange-8 q-mb-md">
            As semanas em rascunho desse dia em diante são montadas de novo: o que foi mudado à mão
            nelas se perde. Semana publicada fica como está.
          </div>
          <MgInputData
            v-model="inicio"
            type="date"
            label="Montar a partir de"
            :hint="`Da semana deste dia até ${formataData(ultimoDia, 0)}; as anteriores ficam como estão`"
            autofocus
            :rules="[obrigatorio]"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Montar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
