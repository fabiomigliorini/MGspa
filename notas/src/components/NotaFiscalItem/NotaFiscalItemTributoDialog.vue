<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, watch, computed } from 'vue'
import MgInputValor from '@components/MgInputValor.vue'

const props = defineProps({
  modelValue: {
    type: Boolean,
    required: true,
  },
  tributo: {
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
  codtributo: null,
  basereducaopercentual: 0,
  basereducao: 0,
  base: 0,
  aliquota: 0,
  valor: 0,
  cst: '',
  cclasstrib: '',
  geracredito: false,
  valorcredito: 0,
  beneficiocodigo: '',
  fundamentolegal: '',
})

const loading = ref(false)

// Computed
const isEditMode = computed(() => !!props.tributo)

// Watch para preencher o formulário quando editar
watch(
  () => props.tributo,
  (newVal) => {
    if (newVal) {
      form.value = {
        codtributo: newVal.codtributo ?? null,
        basereducaopercentual: newVal.basereducaopercentual ?? 0,
        basereducao: newVal.basereducao ?? 0,
        base: newVal.base ?? 0,
        aliquota: newVal.aliquota ?? 0,
        valor: newVal.valor ?? 0,
        cst: newVal.cst ?? '',
        cclasstrib: newVal.cclasstrib ?? '',
        geracredito: newVal.geracredito ?? false,
        valorcredito: newVal.valorcredito ?? 0,
        beneficiocodigo: newVal.beneficiocodigo ?? '',
        fundamentolegal: newVal.fundamentolegal ?? '',
      }
    } else {
      resetForm()
    }
  },
)

// Methods
const close = () => {
  emit('update:modelValue', false)
}

const handleSave = () => {
  // Validação básica
  if (!form.value.codtributo) {
    return
  }

  emit('save', {
    ...form.value,
    codnotafiscalitemtributo: props.tributo?.codnotafiscalitemtributo,
  })
}

const handleDelete = () => {
  emit('delete', props.tributo)
}

const resetForm = () => {
  form.value = {
    codtributo: null,
    basereducaopercentual: 0,
    basereducao: 0,
    base: 0,
    aliquota: 0,
    valor: 0,
    cst: '',
    cclasstrib: '',
    geracredito: false,
    valorcredito: 0,
    beneficiocodigo: '',
    fundamentolegal: '',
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
    <q-card flat class="column no-wrap" style="width: 800px; max-width: 95vw">
      <q-item-label header class="text-h6"
        >{{ isEditMode ? 'Editar' : 'Adicionar' }} Tributo</q-item-label
      >

      <q-separator inset />

      <q-form class="col column no-wrap" @submit.prevent="handleSave">
        <q-card-section class="col scroll q-pt-md q-pb-md">
          <div class="row q-col-gutter-md">
            <!-- Tributo -->
            <div class="col-12">
              <MgInputValor
                v-model="form.codtributo"
                :decimals="0"
                :grouping="false"
                label="Código Tributo *"
                hint="Código do tributo (codtributo)"
                :disable="notaBloqueada"
              />
            </div>

            <!-- CST e Classificação -->
            <div class="col-12 col-sm-6">
              <MgInput
                v-model="form.cst"
                label="CST"
                outlined
                maxlength="2"
                hint="Código de Situação Tributária"
                :disable="notaBloqueada"
              />
            </div>

            <div class="col-12 col-sm-6">
              <MgInput
                v-model="form.cclasstrib"
                label="Classificação Tributária"
                outlined
                maxlength="20"
                :disable="notaBloqueada"
              />
            </div>

            <!-- Redução de Base -->
            <div class="col-12">
              <q-separator class="q-my-md" />
              <div class="text-subtitle2 text-weight-medium q-mb-md">
                Redução de Base de Cálculo
              </div>
            </div>

            <div class="col-12 col-sm-6">
              <MgInputValor
                v-model="form.basereducaopercentual"
                label="% Redução da Base"
                :min="0"
                :max="100"
                suffix="%"
                :readonly="notaBloqueada"
              />
            </div>

            <div class="col-12 col-sm-6">
              <MgInputValor
                v-model="form.basereducao"
                label="Valor da Redução"
                :min="0"
                prefix="R$"
                :readonly="notaBloqueada"
              />
            </div>

            <!-- Base, Alíquota e Valor -->
            <div class="col-12">
              <q-separator class="q-my-md" />
              <div class="text-subtitle2 text-weight-medium q-mb-md">Cálculo do Tributo</div>
            </div>

            <div class="col-12 col-sm-4">
              <MgInputValor
                v-model="form.base"
                label="Base de Cálculo *"
                :min="0"
                prefix="R$"
                :rules="[(val) => (val !== null && val !== undefined) || 'Campo obrigatório']"
                lazy-rules
                :readonly="notaBloqueada"
              />
            </div>

            <div class="col-12 col-sm-4">
              <MgInputValor
                v-model="form.aliquota"
                label="Alíquota *"
                :min="0"
                :max="100"
                suffix="%"
                :rules="[(val) => (val !== null && val !== undefined) || 'Campo obrigatório']"
                lazy-rules
                :readonly="notaBloqueada"
              />
            </div>

            <div class="col-12 col-sm-4">
              <MgInputValor
                v-model="form.valor"
                label="Valor do Tributo *"
                :min="0"
                prefix="R$"
                :rules="[(val) => (val !== null && val !== undefined) || 'Campo obrigatório']"
                lazy-rules
                :readonly="notaBloqueada"
              />
            </div>

            <!-- Crédito -->
            <div class="col-12">
              <q-separator class="q-my-md" />
              <div class="text-subtitle2 text-weight-medium q-mb-md">Geração de Crédito</div>
            </div>

            <div class="col-12 col-sm-6">
              <div style="height: 56px; display: flex; align-items: center">
                <q-toggle
                  v-model="form.geracredito"
                  label="Gera Crédito Tributário"
                  color="primary"
                  :disable="notaBloqueada"
                />
              </div>
            </div>

            <div v-if="form.geracredito" class="col-12 col-sm-6">
              <MgInputValor
                v-model="form.valorcredito"
                label="Valor do Crédito"
                :min="0"
                prefix="R$"
                :readonly="notaBloqueada"
              />
            </div>

            <!-- Benefício e Fundamento Legal -->
            <div class="col-12">
              <q-separator class="q-my-md" />
              <div class="text-subtitle2 text-weight-medium q-mb-md">Benefícios Fiscais</div>
            </div>

            <div class="col-12 col-sm-6">
              <MgInput
                v-model="form.beneficiocodigo"
                label="Código do Benefício"
                outlined
                maxlength="10"
                hint="Código do benefício fiscal aplicado"
                :disable="notaBloqueada"
              />
            </div>

            <div class="col-12">
              <MgInput
                v-model="form.fundamentolegal"
                label="Fundamento Legal"
                outlined
                type="textarea"
                rows="2"
                maxlength="500"
                counter
                hint="Base legal para aplicação do tributo ou benefício (máx. 500 caracteres)"
                :disable="notaBloqueada"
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
