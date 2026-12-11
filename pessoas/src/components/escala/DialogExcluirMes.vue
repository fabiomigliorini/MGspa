<script setup>
import { computed, ref, watch } from 'vue'
import MgInputData from '@components/MgInputData.vue'
import { formataData } from '@components/formatters'
import { hoje, somaDias, paraDate } from '@components/utils/datas'
import { escalaStore } from 'stores/escala'

// Apagar o rascunho do mês de uma unidade (doc-10): da primeira semana da tela até
// a semana do dia escolhido, a semana em rascunho é apagada com os dias dela. A
// publicada e as seguintes ficam como estão.

const props = defineProps({
  unidade: { type: Object, default: null },
  ano: { type: Number, required: true },
  mes: { type: Number, required: true },
  // segundas das semanas da tela (as com o sábado no mês)
  semanas: { type: Array, default: () => [] },
})
const emit = defineEmits(['excluido'])
const dialog = defineModel({ type: Boolean, default: false })

const sEscala = escalaStore()

const ate = ref(null)

watch(dialog, (aberto) => {
  if (aberto) ate.value = hoje()
})

// o rascunho é da semana inteira: apaga até o domingo da semana do dia escolhido,
// no máximo o último dia da tela
const ultimoDia = computed(() =>
  props.semanas.length ? somaDias(props.semanas[props.semanas.length - 1], 6) : null,
)
const domingo = computed(() => {
  const d = paraDate(ate.value)
  if (!d) return null
  const dom = somaDias(ate.value, d.getDay() === 0 ? 0 : 7 - d.getDay())
  return ultimoDia.value && dom > ultimoDia.value ? ultimoDia.value : dom
})

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'

const excluir = async () => {
  const ret = await sEscala.excluirMes(
    props.unidade.codunidadenegocio,
    props.ano,
    props.mes,
    ate.value,
  )
  if (!ret) return
  dialog.value = false
  emit('excluido', ret)
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="excluir()">
        <q-item-label header class="text-h6">Apagar rascunho</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="text-body2 q-mb-md">
            Apaga as semanas em rascunho de {{ unidade?.descricao }} até a semana do dia escolhido,
            com tudo o que foi mudado à mão nelas. Semana publicada fica como está.
          </div>
          <MgInputData
            v-model="ate"
            type="date"
            label="Até o dia"
            :hint="
              domingo
                ? `De ${formataData(semanas[0], 0)} até ${formataData(domingo, 0)}; as seguintes ficam como estão`
                : ''
            "
            autofocus
            :rules="[obrigatorio]"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Apagar"
            color="red-5"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
