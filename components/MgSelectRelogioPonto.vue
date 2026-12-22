<script setup>
import { ref, computed, onMounted } from 'vue'
import { useSelectCacheStore } from '@components/stores/selectCacheStore'
import MgSelect from '@components/MgSelect.vue'

// ===== Padrão LOCAL (entidade < 100 registros) =====
// Os relógios de ponto que recebem colaborador (TASK-359): os da rede, sem o lido por
// arquivo. Carrega TUDO uma vez de v1/select/relogio-ponto, cacheia (lista + byId no
// store compartilhado) e filtra no FRONT ao digitar. clearable é opcional (default false).
// Com `multiple`, o v-model é a lista de códigos e as escolhidas aparecem em chips.
const props = defineProps({
  modelValue: { type: [Number, String, Array], default: null },
  label: { type: String, default: 'Relógio de Ponto' },
  clearable: { type: Boolean, default: false },
  inativos: { type: Boolean, default: false },
  multiple: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'select'])

const cache = useSelectCacheStore()
const ENTITY = 'relogioPonto'
const ENDPOINT = 'v1/select/relogio-ponto'

// O store cacheia inativos num bucket separado (`{ent}__inativos`) — ler sempre
// `entities[ENTITY]` devolveria lista vazia quando a prop inativos esta ligada.
const chaveCache = computed(() => (props.inativos ? `${ENTITY}__inativos` : ENTITY))

const opcoes = ref([])
const carregando = ref(false)

const permitidos = computed(() => cache.entities[chaveCache.value]?.items || [])

async function carregar() {
  carregando.value = true
  try {
    await cache.loadList(ENTITY, ENDPOINT, { inativos: props.inativos })
    opcoes.value = permitidos.value
  } catch {
    opcoes.value = []
  } finally {
    carregando.value = false
  }
}

function filtrar(val, update) {
  update(() => {
    const needle = (val || '').toLowerCase()
    opcoes.value = needle
      ? permitidos.value.filter((v) => (v.label || '').toLowerCase().includes(needle))
      : permitidos.value
  })
}

function onUpdate(v) {
  if (props.multiple) {
    emit('update:modelValue', Array.isArray(v) ? v : [])
    return
  }
  emit('update:modelValue', v)
  emit('select', (opcoes.value || []).find((o) => o.value === v) || null)
}

onMounted(() => carregar())
</script>

<template>
  <MgSelect
    :model-value="modelValue"
    :options="opcoes"
    :label="label"
    :multiple="multiple"
    :use-chips="multiple"
    use-input
    :fill-input="!multiple"
    :hide-selected="!multiple"
    input-debounce="100"
    outlined
    :clearable="clearable"
    :loading="carregando"
    emit-value
    map-options
    @filter="filtrar"
    @update:model-value="onUpdate"
    v-bind="$attrs"
  >
    <template #no-option>
      <q-item><q-item-section class="text-grey-6">Nenhum registro</q-item-section></q-item>
    </template>
    <template #option="scope">
      <q-item v-bind="scope.itemProps" :class="multiple && scope.selected ? 'bg-blue-1' : ''">
        <q-item-section>
          <q-item-label :class="scope.opt.inativo ? 'text-strike text-grey-6' : ''">
            {{ scope.opt.label }}
          </q-item-label>
        </q-item-section>
      </q-item>
    </template>
    <template v-if="$slots.prepend" #prepend><slot name="prepend" /></template>
    <template v-if="$slots.before" #before><slot name="before" /></template>
    <template v-if="$slots.after" #after><slot name="after" /></template>
    <template v-if="$slots.hint" #hint><slot name="hint" /></template>
  </MgSelect>
</template>
