<script setup>
// Entrar em contingência off-line da NFC-e, pelo botão no título da empresa (TASK-298). Grava
// na hora pelo endpoint dedicado, com a data e a justificativa; voltar ao normal é outro botão.
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { empresaStore } from 'src/stores/empresa'
import { agora } from '@components/utils/datas'
import { extrairErro } from 'src/utils/rhFormatters'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  empresa: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:modelValue'])

const $q = useQuasar()
const sEmpresa = empresaStore()

// Mínimo do xJust da SEFAZ, a mesma regra do EmpresaContingenciaRequest
const JUSTIFICATIVA_MINIMA = 15

const aberto = computed({
  get: () => props.modelValue,
  set: (valor) => emit('update:modelValue', valor),
})
const salvando = ref(false)
const model = ref({})

watch(
  () => props.modelValue,
  (valor) => {
    if (!valor) return
    // A justificativa do episódio anterior fica gravada e serve de rascunho
    model.value = {
      data: agora(),
      justificativa: props.empresa?.contingenciajustificativa || '',
    }
  },
)

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    await sEmpresa.entrarContingencia(
      props.empresa.codempresa,
      model.value.justificativa,
      model.value.data,
    )
    $q.notify({
      color: 'orange',
      textColor: 'white',
      icon: 'cloud_off',
      message: 'Empresa em contingência off-line',
    })
    aberto.value = false
    await sEmpresa.buscarEmpresas()
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao entrar em contingência'),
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
        <q-item-label header class="text-h6">Entrar em contingência</q-item-label>

        <q-separator inset />

        <q-card-section class="text-caption text-grey-7 q-pb-none">
          Toda NFC-e de {{ empresa.empresa }} passa a ser emitida off-line, sem passar pela SEFAZ, e
          o robô transmite depois (prazo legal de 24h).
        </q-card-section>

        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12 col-sm-6">
              <MgInputData
                v-model="model.data"
                type="timestamp"
                label="Início da contingência"
                :rules="[(val) => !!val || 'Informe a data']"
              />
            </div>
            <div class="col-12">
              <MgInput
                v-model="model.justificativa"
                label="Justificativa"
                type="textarea"
                rows="3"
                autofocus
                :rules="[
                  (val) =>
                    (val || '').length >= JUSTIFICATIVA_MINIMA ||
                    `Mínimo de ${JUSTIFICATIVA_MINIMA} letras (exigência da SEFAZ)`,
                ]"
              />
            </div>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Entrar em contingência"
            color="orange"
            type="submit"
            :loading="salvando"
            :disable="salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
