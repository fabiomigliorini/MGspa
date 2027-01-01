<script setup>
import { ref, watch } from 'vue'
import MgSelectDispositivo from '@components/MgSelectDispositivo.vue'
import { dispositivoStore } from 'stores/dispositivo'
import { nomePerfil } from 'src/utils/dispositivo'

// Mover o perfil do Chrome liberado no dispositivo errado (TASK-401), só o Administrador. O que ele
// já fez vai junto, e a partir da próxima sincronização ele usa a configuração do outro dispositivo.
const props = defineProps({
  modelValue: Boolean,
  perfil: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue'])

const sDispositivo = dispositivoStore()

const coddispositivo = ref(null)

const outroDispositivo = (val) => {
  if (!val) return 'Obrigatório'
  return val !== props.perfil.coddispositivo || 'O perfil já é deste dispositivo'
}

watch(
  () => props.modelValue,
  (aberto) => {
    if (aberto) coddispositivo.value = null
  },
  { immediate: true },
)

async function salvar() {
  if (await sDispositivo.moverPerfil(props.perfil, coddispositivo.value)) {
    emit('update:modelValue', false)
  }
}
</script>

<template>
  <q-dialog :model-value="modelValue" @update:model-value="emit('update:modelValue', $event)">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">Mover perfil {{ nomePerfil(perfil) }}</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgSelectDispositivo
                v-model="coddispositivo"
                label="Para o dispositivo"
                inativos
                autofocus
                :rules="[outroDispositivo]"
                hide-bottom-space
              />
            </div>
            <div class="col-12 text-caption text-grey-7">
              Os negócios, pagamentos e ocorrências deste perfil vão junto.
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Mover"
            type="submit"
            color="primary"
            :loading="sDispositivo.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
