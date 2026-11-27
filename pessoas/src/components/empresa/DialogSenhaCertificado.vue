<script setup>
// Trocar a senha do certificado digital da filial, pelo botão no título do card (TASK-298). A
// senha nunca volta da API: aqui só se grava uma nova.
import MgInput from '@components/MgInput.vue'
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { empresaStore } from 'src/stores/empresa'
import { extrairErro } from 'src/utils/rhFormatters'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  filial: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:modelValue'])

const $q = useQuasar()
const sEmpresa = empresaStore()

const aberto = computed({
  get: () => props.modelValue,
  set: (valor) => emit('update:modelValue', valor),
})
const salvando = ref(false)
const senha = ref('')

watch(
  () => props.modelValue,
  (valor) => {
    if (valor) senha.value = ''
  },
)

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    // O PUT da filial exige o nome; o resto fica como está
    await sEmpresa.atualizarFilial(props.filial.codfilial, {
      filial: props.filial.filial,
      senhacertificado: senha.value,
    })
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: 'Senha do certificado alterada',
    })
    aberto.value = false
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao gravar a senha do certificado'),
    })
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">Senha do Certificado</q-item-label>

        <q-separator inset />

        <q-card-section class="text-caption text-grey-7 q-pb-none">
          Senha do certificado digital de {{ filial.filial }}. A senha gravada não aparece; aqui só
          se grava uma nova.
        </q-card-section>

        <q-card-section>
          <MgInput
            v-model="senha"
            label="Nova senha"
            type="password"
            autofocus
            :rules="[(val) => !!val || 'Informe a senha']"
          />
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
