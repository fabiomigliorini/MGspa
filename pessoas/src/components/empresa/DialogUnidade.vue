<script setup>
// Nova/editar unidade de negócio, na tela Empresas (TASK-298). Sem codunidadenegocio é nova. A
// filial é a do card de onde a janela abriu; o campo só aparece para a unidade sem filial.
import MgInput from '@components/MgInput.vue'
import SelectFilial from '@components/MgSelectFilial.vue'
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { unidadeNegocioStore } from 'src/stores/unidadenegocio'
import { extrairErro } from 'src/utils/rhFormatters'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  unidade: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:modelValue'])

const $q = useQuasar()
const sUnidade = unidadeNegocioStore()

const aberto = computed({
  get: () => props.modelValue,
  set: (valor) => emit('update:modelValue', valor),
})
const nova = computed(() => !props.unidade?.codunidadenegocio)
const semFilial = computed(() => !props.unidade?.codfilial)
const model = ref({})

watch(
  () => props.modelValue,
  (valor) => {
    if (!valor) return
    model.value = {
      codunidadenegocio: props.unidade?.codunidadenegocio,
      descricao: props.unidade?.descricao || '',
      codfilial: props.unidade?.codfilial || null,
      abresabado: props.unidade?.abresabado ?? true,
    }
  },
)

const salvar = async () => {
  aberto.value = false
  try {
    if (nova.value) {
      await sUnidade.criar(model.value)
    } else {
      await sUnidade.atualizar(model.value.codunidadenegocio, model.value)
    }
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: nova.value ? 'Unidade criada' : 'Unidade alterada',
    })
    await sUnidade.getListagem()
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao salvar unidade'),
    })
  }
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          <template v-if="nova">Nova Unidade de Negócio</template>
          <template v-else>Editar Unidade de Negócio</template>
        </q-item-label>

        <q-separator inset />

        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="model.descricao"
                label="Descrição"
                autofocus
                :rules="[(val) => (val && val.length > 0) || 'Descrição obrigatória']"
              />
            </div>
            <div v-if="semFilial" class="col-12">
              <SelectFilial v-model="model.codfilial" label="Filial" clearable />
            </div>
            <div class="col-12">
              <!-- Escala de folgas (doc-10): unidade fechada no sábado folga sábado e domingo -->
              <q-toggle v-model="model.abresabado" label="Abre no sábado" />
            </div>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" color="primary" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
