<script setup>
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import { onMounted, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { escalaStore } from 'stores/escala'
import { formataData } from '@components/formatters'
import { diasEntre, hoje, lerDataBr } from '@components/utils/datas'

// Afastamentos do colaborador (doc-10): maternidade, INSS. Nos dias do afastamento
// a escala não põe trabalho nem conta folga devida. Férias continuam no card de
// férias, e o atestado vai no card de atestados (TASK-312).

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const $q = useQuasar()
const sEscala = escalaStore()

const afastamentos = ref([])
const dialog = ref(false)
const model = ref({})

const carregar = async () => {
  afastamentos.value = (await sEscala.afastamentos(props.codcolaborador)) || []
}

const novo = () => {
  model.value = { codafastamento: null, inicio: hoje(), fim: null, motivo: '', observacoes: '' }
  dialog.value = true
}

const editar = (af) => {
  model.value = {
    codafastamento: af.codafastamento,
    inicio: af.inicio?.substring(0, 10),
    fim: af.fim?.substring(0, 10),
    motivo: af.motivo,
    observacoes: af.observacoes,
  }
  dialog.value = true
}

const salvar = async () => {
  const ret = await sEscala.salvarAfastamento(model.value.codafastamento, {
    codcolaborador: props.codcolaborador,
    inicio: model.value.inicio,
    fim: model.value.fim,
    motivo: model.value.motivo,
    observacoes: model.value.observacoes,
  })
  if (ret) {
    dialog.value = false
    carregar()
  }
}

const excluir = (af) => {
  $q.dialog({
    title: 'Excluir afastamento',
    message: `Excluir o afastamento de ${formataData(af.inicio)} a ${formataData(af.fim)}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sEscala.excluirAfastamento(af.codafastamento)) carregar()
  })
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const validaFim = (v) => {
  const fim = lerDataBr(v)
  if (!fim || !model.value.inicio) return true
  return fim >= model.value.inicio || 'O fim vem antes do início'
}

defineExpose({ novo })

onMounted(carregar)
watch(() => props.codcolaborador, carregar)
</script>

<template>
  <q-item-label header class="row items-center no-wrap">
    Afastamentos
    <q-space />
    <q-btn flat dense round size="sm" color="primary" icon="add" @click="novo()">
      <q-tooltip>Novo afastamento</q-tooltip>
    </q-btn>
  </q-item-label>

  <q-list v-if="afastamentos.length">
    <q-item v-for="af in afastamentos" :key="af.codafastamento">
      <q-item-section avatar>
        <q-icon name="healing" color="grey-6" />
      </q-item-section>
      <q-item-section>
        <q-item-label>{{ af.motivo }}</q-item-label>
        <q-item-label caption>
          {{ formataData(af.inicio) }} a {{ formataData(af.fim) }} ·
          {{ diasEntre(af.inicio, af.fim) + 1 }} dias
          <template v-if="af.observacoes">· {{ af.observacoes }}</template>
        </q-item-label>
      </q-item-section>
      <q-item-section side>
        <div class="row no-wrap">
          <q-btn flat dense round size="sm" color="grey-7" icon="edit" @click="editar(af)">
            <q-tooltip>Alterar</q-tooltip>
          </q-btn>
          <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluir(af)">
            <q-tooltip>Excluir</q-tooltip>
          </q-btn>
        </div>
      </q-item-section>
    </q-item>
  </q-list>
  <div v-else class="q-px-md q-pb-sm text-caption text-grey-6">Nenhum afastamento</div>

  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ model.codafastamento ? 'Alterar afastamento' : 'Novo afastamento' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="model.motivo"
                label="Motivo"
                maxlength="50"
                hint="Maternidade, INSS… O atestado vai no card Atestados"
                autofocus
                :rules="[obrigatorio]"
              />
            </div>
            <div class="col-6">
              <MgInputData
                v-model="model.inicio"
                type="date"
                label="Início"
                :rules="[obrigatorio]"
              />
            </div>
            <div class="col-6">
              <MgInputData
                v-model="model.fim"
                type="date"
                label="Fim"
                :rules="[obrigatorio, validaFim]"
              />
            </div>
            <div class="col-12">
              <MgInput v-model="model.observacoes" label="Observações" type="textarea" autogrow />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
