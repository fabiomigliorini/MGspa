<script setup>
import { ref, computed, watch } from 'vue'
import { useSelectCacheStore } from '@components/stores/selectCacheStore'
import MgSelect from '@components/MgSelect.vue'

// Perfis do Chrome de um dispositivo (TASK-401), ao lado do MgSelectDispositivo: em branco = todos
// os perfis dele. Sem dispositivo escolhido fica desabilitado. Vêm também os inativos, porque o que
// eles fizeram continua nas listas. Quem usa limpa o perfil ao trocar o dispositivo.
const props = defineProps({
  modelValue: { type: [Number, String], default: null },
  coddispositivo: { type: [Number, String], default: null },
  label: { type: String, default: 'Perfil' },
})
const emit = defineEmits(['update:modelValue'])

const cache = useSelectCacheStore()

const opcoes = ref([])
const carregando = ref(false)

const hint = computed(() =>
  props.coddispositivo ? 'Em branco = todos' : 'Escolha antes o dispositivo',
)

async function carregar(coddispositivo) {
  opcoes.value = []
  if (!coddispositivo) return
  carregando.value = true
  try {
    const itens = await cache.loadList(
      `dispositivoPerfil${coddispositivo}`,
      `v1/select/dispositivo-perfil?coddispositivo=${coddispositivo}`,
    )
    // a resposta do dispositivo que já foi trocado não vale
    if (coddispositivo === props.coddispositivo) opcoes.value = itens
  } catch {
    // o axios já avisou o erro
  } finally {
    carregando.value = false
  }
}

watch(() => props.coddispositivo, carregar, { immediate: true })
</script>

<template>
  <MgSelect
    :model-value="modelValue"
    :options="opcoes"
    :label="label"
    :disable="!coddispositivo"
    :loading="carregando"
    :hint="hint"
    clearable
    emit-value
    map-options
    @update:model-value="emit('update:modelValue', $event)"
    v-bind="$attrs"
  >
    <template #no-option>
      <q-item><q-item-section class="text-grey-6">Nenhum perfil</q-item-section></q-item>
    </template>
    <template #option="scope">
      <q-item v-bind="scope.itemProps">
        <q-item-section>
          <q-item-label :class="scope.opt.inativo ? 'text-strike text-grey-6' : ''">
            {{ scope.opt.label }}
          </q-item-label>
          <q-item-label v-if="scope.opt.inativo" caption>inativo</q-item-label>
        </q-item-section>
      </q-item>
    </template>
  </MgSelect>
</template>
