<script setup>
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { formataTimestamp } from '@components/formatters'
import { textoSemana } from 'src/utils/escala'

// Quem ainda não deu o ciente da escala, uma linha por pessoa com as semanas que
// faltam. Só para ver quem falta: o ciente só se assina no login do próprio
// colaborador, com a selfie (TASK-320).

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // só as semanas que começam nestas datas (vazio = todas)
  semanas: { type: Array, default: () => [] },
  // só a unidade da aba aberta (vazio = todas)
  codunidadenegocio: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue'])

const sEscala = escalaStore()

const lista = ref(null)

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

// uma linha por pessoa, em ordem de nome; cada uma com as semanas e as unidades
const pessoas = computed(() => {
  const mapa = new Map()
  for (const c of lista.value || []) {
    if (!mapa.has(c.codcolaborador)) {
      mapa.set(c.codcolaborador, { codcolaborador: c.codcolaborador, nome: c.nome, cientes: [] })
    }
    mapa.get(c.codcolaborador).cientes.push(c)
  }
  return [...mapa.values()]
    .map((p) => ({
      ...p,
      unidades: [...new Set(p.cientes.map((c) => c.unidade))].join(', '),
      semanas: [...new Set(p.cientes.map((c) => c.inicio))].sort().map(textoSemana),
      // o pedido mais antigo
      criacao: p.cientes.map((c) => c.criacao).sort()[0],
    }))
    .sort((a, b) => a.nome.localeCompare(b.nome))
})

const juntaSemanas = (semanas) =>
  semanas.length === 1
    ? `semana de ${semanas[0]}`
    : `semanas de ${semanas.slice(0, -1).join(', ')} e ${semanas[semanas.length - 1]}`
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw">
      <q-item-label header class="text-h6">Ciente pendente</q-item-label>
      <q-separator inset />
      <div v-if="!lista" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>
      <div v-else-if="!pessoas.length" class="q-pa-md text-grey-7">Todos já deram o ciente.</div>
      <q-list v-else separator class="col scroll">
        <q-item v-for="p in pessoas" :key="p.codcolaborador">
          <q-item-section avatar>
            <q-icon name="pending_actions" color="orange-8" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ p.nome }}</q-item-label>
            <q-item-label caption>
              {{ p.unidades }} · {{ juntaSemanas(p.semanas) }} · pedido em
              {{ formataTimestamp(p.criacao) }}
            </q-item-label>
          </q-item-section>
        </q-item>
      </q-list>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
