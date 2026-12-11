<script setup>
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { formataTimestamp } from '@components/formatters'
import { textoSemana } from 'src/utils/escala'
import DialogCiente from 'components/escala/DialogCiente.vue'

// Quem ainda não deu o ciente da escala. O gerente pode colher a assinatura no
// aparelho dele, com o colaborador ao lado.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // só as semanas que começam nestas datas (vazio = todas)
  semanas: { type: Array, default: () => [] },
  // só a unidade da aba aberta (vazio = todas)
  codunidadenegocio: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue', 'assinou'])

const sEscala = escalaStore()

const lista = ref(null)
const dialogCiente = ref(false)
const codescalaciente = ref(null)

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const carregar = async () => {
  const todos = (await sEscala.cientesPendentes()) || []
  lista.value = todos.filter(
    (c) =>
      (!props.semanas.length || props.semanas.includes(c.inicio)) &&
      (!props.codunidadenegocio || c.codunidadenegocio === props.codunidadenegocio),
  )
}

watch(
  () => props.modelValue,
  (v) => {
    if (!v) return
    lista.value = null
    carregar()
  },
)

const abrir = (c) => {
  codescalaciente.value = c.codescalaciente
  dialogCiente.value = true
}

const assinou = () => {
  emit('assinou')
  carregar()
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-item-label header class="text-h6">Ciente pendente</q-item-label>
      <q-separator inset />
      <div v-if="!lista" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>
      <div v-else-if="!lista.length" class="q-pa-md text-grey-7">Todos já deram o ciente.</div>
      <q-list v-else separator>
        <q-item
          v-for="c in lista"
          :key="c.codescalaciente"
          :clickable="c.podeassinar"
          @click="c.podeassinar && abrir(c)"
        >
          <q-item-section avatar>
            <q-icon name="pending_actions" color="orange-8" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ c.nome }}</q-item-label>
            <q-item-label caption>
              {{ c.unidade }} · semana de {{ textoSemana(c.inicio) }} · pedido em
              {{ formataTimestamp(c.criacao) }}
            </q-item-label>
          </q-item-section>
          <q-item-section side v-if="c.podeassinar">
            <q-icon name="draw" color="grey-7">
              <q-tooltip>Colher a assinatura neste aparelho</q-tooltip>
            </q-icon>
          </q-item-section>
        </q-item>
      </q-list>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <DialogCiente v-model="dialogCiente" :codescalaciente="codescalaciente" @assinou="assinou" />
</template>
