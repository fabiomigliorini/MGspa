<script setup>
import { ref, computed, onMounted } from 'vue'
import { useSelectCacheStore } from '@components/stores/selectCacheStore'
import MgSelect from '@components/MgSelect.vue'

// ===== Padrão LOCAL (ativos, ~110) =====
// O dispositivo é o computador; os perfis do Chrome dele são o MgSelectDispositivoPerfil (TASK-401).
// Carrega TUDO uma vez de v1/select/dispositivo, cacheia (lista + byId no store compartilhado)
// e filtra no FRONT ao digitar. clearable é opcional (default false).
const props = defineProps({
  modelValue: { type: [Number, String], default: null },
  label: { type: String, default: 'Dispositivo' },
  // restringe aos da filial
  codfilial: { type: [Number, String], default: null },
  clearable: { type: Boolean, default: false },
  inativos: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'select'])

const cache = useSelectCacheStore()
const ENTITY = 'dispositivo'
const ENDPOINT = 'v1/select/dispositivo'

const opcoes = ref([])
const carregando = ref(false)

const permitidos = computed(() => {
  const todos = cache.entities[props.inativos ? `${ENTITY}__inativos` : ENTITY]?.items || []
  if (!props.codfilial) return todos
  return todos.filter((p) => Number(p.codfilial) === Number(props.codfilial))
})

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
      ? permitidos.value.filter((p) =>
          [p.label, p.filial].some((c) => (c || '').toLowerCase().includes(needle)),
        )
      : permitidos.value
  })
}

function onUpdate(v) {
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
    use-input
    fill-input
    hide-selected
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
      <q-item><q-item-section class="text-grey-6">Nenhum dispositivo</q-item-section></q-item>
    </template>
    <template #option="scope">
      <q-item v-bind="scope.itemProps">
        <q-item-section>
          <q-item-label :class="scope.opt.inativo ? 'text-strike text-grey-6' : ''">
            {{ scope.opt.label }}
          </q-item-label>
          <q-item-label caption>
            {{ scope.opt.filial }}<template v-if="scope.opt.inativo"> · inativo</template>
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
