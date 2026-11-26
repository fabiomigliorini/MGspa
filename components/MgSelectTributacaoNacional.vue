<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useSelectCacheStore } from '@components/stores/selectCacheStore'
import MgSelect from '@components/MgSelect.vue'

// ===== Padrão LOCAL =====
// Código de tributação nacional da NFS-e (lista nacional de serviços, ~340 códigos).
// Carrega TUDO de v1/select/tributacao-nacional, cacheia e filtra no front pelo código
// (com ou sem pontos) e pela descrição.
// Com codnbs (cadastro do produto, TASK-292), só os códigos ligados ao NBS pela correlação
// oficial; trocou o NBS e o código não vale mais, limpa; sobrou um só, já escolhe.
const props = defineProps({
  modelValue: { type: [Number, String], default: null },
  codnbs: { type: [Number, String], default: null },
  label: { type: String, default: 'Código de Tributação Nacional' },
  clearable: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'select'])

const cache = useSelectCacheStore()
const ENDPOINT = 'v1/select/tributacao-nacional'

const opcoes = ref([])
const carregando = ref(false)

const chave = computed(() =>
  props.codnbs ? `tributacao-nacional-nbs-${props.codnbs}` : 'tributacao-nacional',
)
const todos = computed(() => cache.entities[chave.value]?.items || [])

async function carregar({ ajustarAoNbs = false } = {}) {
  carregando.value = true
  try {
    const url = props.codnbs ? `${ENDPOINT}?codnbs=${props.codnbs}` : ENDPOINT
    await cache.loadList(chave.value, url)
    opcoes.value = todos.value
    if (ajustarAoNbs && props.codnbs) {
      if (todos.value.length === 1 && props.modelValue !== todos.value[0].value) {
        onUpdate(todos.value[0].value)
      } else if (props.modelValue && !todos.value.find((o) => o.value === props.modelValue)) {
        onUpdate(null)
      }
    }
  } catch {
    opcoes.value = []
  } finally {
    carregando.value = false
  }
}

function filtrar(val, update) {
  update(() => {
    const needle = (val || '').toLowerCase()
    const digitos = needle.replace(/\D/g, '')
    opcoes.value = needle
      ? todos.value.filter(
          (v) =>
            (v.label || '').toLowerCase().includes(needle) ||
            (digitos.length > 0 && String(v.codigo || '').startsWith(digitos)),
        )
      : todos.value
  })
}

function onUpdate(v) {
  emit('update:modelValue', v)
  emit('select', todos.value.find((o) => o.value === v) || null)
}

watch(
  () => props.codnbs,
  () => carregar({ ajustarAoNbs: true }),
)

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
      <q-item><q-item-section class="text-grey-6">Nenhum registro</q-item-section></q-item>
    </template>
    <template #option="scope">
      <q-item v-bind="scope.itemProps">
        <q-item-section>
          <q-item-label lines="2">{{ scope.opt.label }}</q-item-label>
        </q-item-section>
      </q-item>
    </template>
    <template v-if="$slots.prepend" #prepend><slot name="prepend" /></template>
    <template v-if="$slots.before" #before><slot name="before" /></template>
    <template v-if="$slots.after" #after><slot name="after" /></template>
    <template v-if="$slots.hint" #hint><slot name="hint" /></template>
  </MgSelect>
</template>
