<script setup>
import { onMounted, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import { formataData } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import { pontoStore } from 'stores/ponto'
import { formataSaldo } from 'src/utils/ponto'

// Banco de horas do colaborador (TASK-312): o saldo do semestre de hoje e os
// lançamentos que não vêm do dia. Daqui o RH lança o saldo inicial, a partir do
// controle manual dele.

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const $q = useQuasar()
const sPonto = pontoStore()

const banco = ref(null)
const dialog = ref(false)
const model = ref({})

const carregar = async () => {
  banco.value = await sPonto.banco(props.codcolaborador)
}

const novo = () => {
  model.value = { data: hoje(), horas: null, motivo: null }
  dialog.value = true
}

// "12:30" ou "-3:15" → minutos com sinal
const paraMinutos = (texto) => {
  const m = /^(-?)(\d{1,3}):([0-5]\d)$/.exec((texto || '').trim())
  if (!m) return null
  const total = Number(m[2]) * 60 + Number(m[3])
  return m[1] ? -total : total
}

const salvar = async () => {
  const ret = await sPonto.lancarBanco(
    props.codcolaborador,
    model.value.data,
    paraMinutos(model.value.horas),
    model.value.motivo,
  )
  if (ret) {
    dialog.value = false
    carregar()
  }
}

const excluir = (l) => {
  $q.dialog({
    title: 'Excluir saldo inicial',
    message: `Excluir o saldo inicial de ${formataSaldo(l.minutos)} em ${formataData(l.data)}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sPonto.excluirBanco(l.codbancohoras)) carregar()
  })
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const horasValidas = (v) => {
  const m = paraMinutos(v)
  if (m === null) return 'Use horas:minutos, como 12:30 ou -3:15'
  return m !== 0 || 'O saldo não pode ser zero'
}

onMounted(carregar)
watch(() => props.codcolaborador, carregar)
</script>

<template>
  <q-item-label header class="row items-center no-wrap">
    Banco de horas
    <q-space />
    <q-btn flat dense round size="sm" color="primary" icon="add" @click="novo()">
      <q-tooltip>Lançar o saldo inicial</q-tooltip>
    </q-btn>
  </q-item-label>

  <q-list v-if="banco">
    <q-item>
      <q-item-section avatar>
        <q-icon name="savings" color="grey-6" />
      </q-item-section>
      <q-item-section>
        <q-item-label>{{ formataSaldo(banco.saldo) }}</q-item-label>
        <q-item-label caption>
          Saldo do semestre, de {{ formataData(banco.inicio, 0) }} até hoje
        </q-item-label>
      </q-item-section>
    </q-item>
    <q-item v-for="l in banco.lancamentos" :key="l.codbancohoras">
      <q-item-section avatar>
        <q-icon name="edit_note" color="grey-6" />
      </q-item-section>
      <q-item-section>
        <q-item-label>{{ formataSaldo(l.minutos) }} · {{ l.nome }}</q-item-label>
        <q-item-label caption>
          {{ formataData(l.data) }}
          <template v-if="l.usuario">· {{ l.usuario }}</template>
          <template v-if="l.motivo">· {{ l.motivo }}</template>
        </q-item-label>
      </q-item-section>
      <q-item-section v-if="l.tipo === 'I'" side>
        <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluir(l)">
          <q-tooltip>Excluir</q-tooltip>
        </q-btn>
      </q-item-section>
    </q-item>
  </q-list>

  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6">Saldo inicial do banco</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-6">
              <MgInputData
                v-model="model.data"
                type="date"
                label="Data"
                autofocus
                :rules="[obrigatorio]"
              />
            </div>
            <div class="col-6">
              <MgInput
                v-model="model.horas"
                label="Saldo"
                hint="12:30, ou -3:15 se deve horas"
                :rules="[horasValidas]"
              />
            </div>
            <div class="col-12">
              <MgInput
                v-model="model.motivo"
                label="Motivo"
                maxlength="150"
                hint="De onde veio: o controle manual do RH, o Secullum…"
                :rules="[obrigatorio]"
              />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Lançar"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
