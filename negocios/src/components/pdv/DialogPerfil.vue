<script setup>
import { ref, watch } from 'vue'
import MgInput from '@components/MgInput.vue'
import { formataCodigo } from '@components/formatters'
import { dispositivoStore } from 'stores/dispositivo'

// Editar o perfil do Chrome (TASK-401): só o apelido, que aparece junto com o do dispositivo onde o
// sistema diz de onde veio (Centro Caixa 06 · E). Vazio, aparece só o do dispositivo.
const props = defineProps({
  modelValue: Boolean,
  perfil: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue'])

const sDispositivo = dispositivoStore()

const apelido = ref(null)

watch(
  () => props.modelValue,
  (aberto) => {
    if (aberto) apelido.value = props.perfil.apelido
  },
  { immediate: true },
)

async function salvar() {
  if (await sDispositivo.alterarPerfil(props.perfil, apelido.value || null)) {
    emit('update:modelValue', false)
  }
}
</script>

<template>
  <q-dialog :model-value="modelValue" @update:model-value="emit('update:modelValue', $event)">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          Editar perfil {{ formataCodigo(perfil.coddispositivoperfil) }}
        </q-item-label>
        <q-separator inset />
        <q-card-section>
          <MgInput
            v-model="apelido"
            label="Apelido do perfil"
            maxlength="100"
            clearable
            autofocus
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            color="primary"
            :loading="sDispositivo.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
