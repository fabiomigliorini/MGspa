<script setup>
// Nova/editar empresa, na tela Empresas (TASK-298). Tudo grava só no Salvar. Entrar e sair da
// contingência da NFC-e são botões do título da empresa, não campos daqui. Empresa nova nasce
// Normal, e a contingência automática só aparece depois que ela existe.
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { empresaStore } from 'src/stores/empresa'
import { extrairErro } from 'src/utils/rhFormatters'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  empresa: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:modelValue'])

const $q = useQuasar()
const sEmpresa = empresaStore()

const aberto = computed({
  get: () => props.modelValue,
  set: (valor) => emit('update:modelValue', valor),
})
const nova = computed(() => !props.empresa?.codempresa)
const salvando = ref(false)
const model = ref({})

watch(
  () => props.modelValue,
  (valor) => {
    if (!valor) return
    const e = props.empresa || {}
    model.value = {
      empresa: e.empresa || '',
      contingenciaautomatica: e.contingenciaautomatica || false,
      contingenciatolerancia: e.contingenciatolerancia ?? null,
    }
  },
)

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    if (nova.value) {
      await sEmpresa.criarEmpresa({ empresa: model.value.empresa, modoemissaonfce: 1 })
    } else {
      await sEmpresa.atualizarEmpresa(props.empresa.codempresa, model.value)
    }
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: nova.value ? 'Empresa criada' : 'Empresa alterada',
    })
    aberto.value = false
    await sEmpresa.buscarEmpresas()
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao salvar empresa'),
    })
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 600px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          <template v-if="nova">Nova Empresa</template>
          <template v-else>Editar Empresa</template>
        </q-item-label>

        <q-separator inset />

        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="model.empresa"
                label="Nome da Empresa"
                autofocus
                :rules="[(val) => !!val || 'Campo obrigatório']"
              />
            </div>
            <template v-if="!nova">
              <div class="col-12">
                <q-toggle
                  v-model="model.contingenciaautomatica"
                  label="Contingência automática da NFC-e"
                />
                <div class="text-caption text-grey-7">
                  Entra em contingência após 10 comunicações seguidas com a SEFAZ acima da
                  tolerância (ou com erro), e volta ao normal após 20 dentro dela.
                </div>
              </div>
              <div class="col-12 col-sm-6">
                <MgInputValor
                  v-model="model.contingenciatolerancia"
                  :decimals="0"
                  label="Tolerância (segundos)"
                />
              </div>
            </template>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            color="primary"
            type="submit"
            :loading="salvando"
            :disable="salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
