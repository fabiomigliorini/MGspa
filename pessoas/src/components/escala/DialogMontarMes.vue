<script setup>
import { ref, watch } from 'vue'
import MgInputData from '@components/MgInputData.vue'
import { fimMes, hoje } from '@components/utils/datas'
import { escalaStore } from 'stores/escala'

// Montar o rascunho do mês de uma unidade (doc-10): da semana do dia escolhido
// até o fim do mês, a semana sem escala é montada e a em rascunho, montada de novo.
// A publicada e as anteriores ficam como estão.

const props = defineProps({
  unidade: { type: Object, default: null },
  ano: { type: Number, required: true },
  mes: { type: Number, required: true },
})
const emit = defineEmits(['montado'])
const dialog = defineModel({ type: Boolean, default: false })

const sEscala = escalaStore()

const inicio = ref(null)

// Hoje, se cai no mês aberto na tela; senão o dia 1º, que monta o mês inteiro.
const inicioPadrao = () => {
  const primeiro = `${props.ano}-${String(props.mes).padStart(2, '0')}-01`
  const h = hoje()
  return h >= primeiro && h <= fimMes(primeiro) ? h : primeiro
}

watch(dialog, (aberto) => {
  if (aberto) inicio.value = inicioPadrao()
})

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'

const montar = async () => {
  const ret = await sEscala.montarMes(
    props.unidade.codunidadenegocio,
    props.ano,
    props.mes,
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
