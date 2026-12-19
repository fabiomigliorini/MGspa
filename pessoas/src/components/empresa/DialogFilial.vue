<script setup>
// Nova/editar filial, na tela Empresas (TASK-298): os campos do antigo FormFilial, menos a senha
// do certificado, que tem janela própria (DialogSenhaCertificado). Sem codfilial é nova, na
// empresa do codempresa.
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MgInputValor from '@components/MgInputValor.vue'
import SelectPessoa from '@components/MgSelectPessoa.vue'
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
const nova = computed(() => !props.filial?.codfilial)
const salvando = ref(false)
const model = ref({})

const opcoesSimNao = [
  { label: 'Sim', value: true },
  { label: 'Não', value: false },
]

const opcoesCrt = [
  { label: '1 - Simples Nacional', value: 1 },
  { label: '2 - Simples Nacional - Excesso', value: 2 },
  { label: '3 - Regime Normal', value: 3 },
]

watch(
  () => props.modelValue,
  (valor) => {
    if (!valor) return
    const f = props.filial || {}
    model.value = {
      filial: f.filial || '',
      codpessoa: f.codpessoa || null,
      crt: f.crt || null,
      nfeserie: f.nfeserie || null,
      nfseserie: f.nfseserie || null,
      emitenfe: f.emitenfe || false,
      emitenfse: f.emitenfse || false,
      dfe: f.dfe || false,
      tokennfce: f.tokennfce || '',
      idtokennfce: f.idtokennfce || '',
      tokenibpt: f.tokenibpt || '',
      empresadominio: f.empresadominio || null,
    }
  },
)

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  const m = model.value
  const payload = {
    filial: m.filial,
    codpessoa: m.codpessoa,
    crt: m.crt,
    nfeserie: m.nfeserie,
    emitenfe: m.emitenfe,
    nfseserie: m.nfseserie,
    emitenfse: m.emitenfse,
    dfe: m.dfe,
    nfcetoken: m.tokennfce,
    nfcetokenid: m.idtokennfce,
    tokenibpt: m.tokenibpt,
    empresadominio: m.empresadominio,
  }
  try {
    if (nova.value) {
      payload.codempresa = props.filial.codempresa
      await sEmpresa.criarFilial(payload)
    } else {
      await sEmpresa.atualizarFilial(props.filial.codfilial, payload)
    }
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: nova.value ? 'Filial criada' : 'Filial alterada',
    })
    aberto.value = false
    await sEmpresa.buscarTodasFiliais()
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao salvar filial'),
    })
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          <template v-if="nova">Nova Filial</template>
          <template v-else>Editar Filial</template>
        </q-item-label>

        <q-separator inset />

        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12 col-sm-8">
              <MgInput
                v-model="model.filial"
                label="Nome da Filial"
                autofocus
                :rules="[(val) => (val && val.length >= 3) || 'Mínimo de 3 letras']"
              />
            </div>
            <div class="col-12 col-sm-4">
              <MgInputValor
                v-model="model.empresadominio"
                :decimals="0"
                :grouping="false"
                label="Empresa Domínio"
              />
            </div>
            <div class="col-12">
              <SelectPessoa v-model="model.codpessoa" label="Pessoa" clearable />
            </div>
            <div class="col-12 col-sm-6">
              <MgSelect
                v-model="model.crt"
                :options="opcoesCrt"
                label="CRT"
                emit-value
                map-options
                clearable
              />
            </div>
            <div class="col-6 col-sm-3">
              <MgInputValor
                v-model="model.nfeserie"
                :decimals="0"
                :grouping="false"
                label="Série NF-e"
              />
            </div>
            <div class="col-6 col-sm-3">
              <MgInputValor
                v-model="model.nfseserie"
                :decimals="0"
                :grouping="false"
                label="Série NFS-e"
              />
            </div>
            <div class="col-12 col-sm-4">
              <MgSelect
                v-model="model.emitenfe"
                :options="opcoesSimNao"
                label="Emite NF-e"
                emit-value
                map-options
              />
            </div>
            <div class="col-12 col-sm-4">
              <MgSelect
                v-model="model.emitenfse"
                :options="opcoesSimNao"
                label="Emite NFS-e"
                emit-value
                map-options
              />
            </div>
            <div class="col-12 col-sm-4">
              <MgSelect
                v-model="model.dfe"
                :options="opcoesSimNao"
                label="DF-e"
                emit-value
                map-options
              />
            </div>
            <div class="col-12 col-sm-8">
              <!-- token e ID da NFC-e só valem para quem emite NF-e/NFC-e -->
              <MgInput v-model="model.tokennfce" label="Token NFC-e" :disable="!model.emitenfe" />
            </div>
            <div class="col-12 col-sm-4">
              <MgInput
                v-model="model.idtokennfce"
                label="ID Token NFC-e"
                :disable="!model.emitenfe"
              />
            </div>
            <div class="col-12">
              <MgInput v-model="model.tokenibpt" label="Token IBPT" />
            </div>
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
