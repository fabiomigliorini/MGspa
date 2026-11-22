<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, watch } from 'vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'

const props = defineProps({
  modelValue: {
    type: Boolean,
    required: true,
  },
  duplicata: {
    type: Object,
    default: null,
  },
  notaBloqueada: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'save', 'delete'])

const form = ref({
  fatura: '',
  vencimento: '',
  valor: null,
})

const loading = ref(false)

// Computed
const isEditMode = ref(false)

// Watch para preencher o formulário quando editar
watch(
  () => props.duplicata,
  (newVal) => {
    if (newVal) {
      isEditMode.value = true
      form.value = {
        fatura: newVal.fatura ?? '',
        vencimento: newVal.vencimento ?? '',
        valor: newVal.valor ?? null,
      }
    } else {
      isEditMode.value = false
      form.value = {
        fatura: '',
        vencimento: '',
        valor: null,
      }
    }
  },
)

// Methods
const close = () => {
  emit('update:modelValue', false)
}

const handleSave = () => {
  // Validação
  if (!form.value.fatura || !form.value.vencimento || !form.value.valor) {
    return
  }

  emit('save', {
    fatura: form.value.fatura,
    vencimento: form.value.vencimento,
    valor: form.value.valor,
    codnotafiscalduplicatas: props.duplicata?.codnotafiscalduplicatas,
  })
}

const handleDelete = () => {
  emit('delete', props.duplicata)
}

const resetForm = () => {
  form.value = {
    fatura: '',
    vencimento: '',
    valor: null,
  }
}

// Watch dialog close to reset form
watch(
  () => props.modelValue,
  (newVal) => {
    if (!newVal) {
      resetForm()
    }
  },
)
</script>

<template>
  <q-dialog :model-value="modelValue" @update:model-value="emit('update:modelValue', $event)">
    <q-card class="dialog-card">
      <q-item-label header class="text-h6"
        >{{ isEditMode ? 'Editar' : 'Nova' }} Duplicata</q-item-label
      >

      <q-separator inset />

      <q-form @submit.prevent="handleSave">
        <q-card-section class="q-pt-md q-pb-md">
          <div class="row q-col-gutter-md">
            <!-- Fatura -->
            <div class="col-12">
              <MgInput
                v-model="form.fatura"
                label="Número da Fatura *"
                outlined
                maxlength="50"
                placeholder="Ex: 001/01"
                :rules="[(val) => !!val || 'Campo obrigatório']"
                lazy-rules
                :disable="notaBloqueada"
                autofocus
              />
            </div>

            <!-- Vencimento -->
            <div class="col-12 col-sm-6">
              <MgInputData
                v-model="form.vencimento"
                type="date"
                label="Vencimento *"
                clearable
                :rules="[(val) => !!val || 'Campo obrigatório']"
                :readonly="notaBloqueada"
              />
            </div>

            <!-- Valor -->
            <div class="col-12 col-sm-6">
              <MgInputValor
                v-model="form.valor"
                label="Valor *"
                :min="0"
                prefix="R$"
                :rules="[
                  (val) => (val !== null && val !== undefined) || 'Campo obrigatório',
                  (val) => val > 0 || 'Valor deve ser maior que zero',
                ]"
                lazy-rules
                :readonly="notaBloqueada"
              />
            </div>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="q-pa-md">
          <q-btn
            v-if="isEditMode && !notaBloqueada"
            flat
            label="Excluir"
            color="negative"
            @click="handleDelete"
          />
          <q-space />
          <q-btn flat label="Cancelar" color="grey-8" @click="close" tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            color="primary"
            icon="save"
            type="submit"
            :loading="loading"
            :disable="notaBloqueada"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>

<style scoped>
.dialog-card {
  width: 600px;
  max-width: 95vw;
}
</style>
