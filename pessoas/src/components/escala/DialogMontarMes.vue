<script setup>
import { ref, watch } from 'vue'
import MgInputData from '@components/MgInputData.vue'
import { hoje } from '@components/utils/datas'
import { escalaStore } from 'stores/escala'

// Montar o rascunho do mês (doc-10): da semana do dia escolhido até o fim do
// mês, só nas semanas sem escala. As semanas anteriores ficam como estão.

const props = defineProps({
  ano: { type: Number, required: true },
  mes: { type: Number, required: true },
})
const emit = defineEmits(['montado'])
const dialog = defineModel({ type: Boolean, default: false })

const sEscala = escalaStore()

const inicio = ref(null)

watch(dialog, (aberto) => {
  if (aberto) inicio.value = hoje()
})

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'

const montar = async () => {
  const ret = await sEscala.montarMes(props.ano, props.mes, inicio.value)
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
            Monta, nas unidades que você altera, as semanas do mês que ainda não têm escala: domingo
            de folga, a folga da semana pelo rodízio e o horário padrão de cada um.
          </div>
          <MgInputData
            v-model="inicio"
            type="date"
            label="Montar a partir de"
            hint="Da semana deste dia até o fim do mês; as anteriores ficam como estão"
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
