<script setup>
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelectPessoa from '@components/MgSelectPessoa.vue'
import MgSelectUnidadeNegocio from '@components/MgSelectUnidadeNegocio.vue'
import MgSelectSetor from '@components/MgSelectSetor.vue'
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { escalaStore } from 'stores/escala'
import { formataNumero } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import EditorHorario from 'components/escala/EditorHorario.vue'

// Diária (doc-10): o diarista, ou o CLT que trabalha na folga, num dia e numa
// unidade. Lançar só agenda; executar diz quanto ele trabalhou (100%, meia
// diária) e gera o título a pagar. O recibo sai da executada.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // diária da semana/dia (diariaJson) ou null para lançar
  diaria: { type: Object, default: null },
  // valores iniciais da nova: { data, codunidadenegocio, codsetor }
  inicial: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:modelValue', 'alterou'])

const $q = useQuasar()
const sEscala = escalaStore()

const model = ref({})
const atual = ref(null)
const percentual = ref(100)

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const executada = computed(() => !!atual.value?.codtitulo)

// A diária só se executa no dia ou depois (o servidor recusa antes)
const futura = computed(() => String(atual.value?.data || '').slice(0, 10) > hoje())

watch(
  () => props.modelValue,
  (v) => {
    if (!v) return
    atual.value = props.diaria ? { ...props.diaria } : null
    const d = props.diaria || props.inicial
    model.value = {
      codpessoa: d.codpessoa ?? null,
      data: d.data ?? null,
      codunidadenegocio: d.codunidadenegocio ?? null,
      codsetor: d.codsetor ?? null,
      horario: (
        d.horario || [
          ['08:00', '12:00'],
          ['13:30', '17:54'],
        ]
      ).map((t) => [...t]),
      valor: d.valor ?? null,
      observacao: d.observacao ?? '',
    }
    percentual.value = Number(props.diaria?.percentual ?? 100)
  },
)

const opcoesPercentual = [
  { value: 100, label: 'Dia inteiro' },
  { value: 50, label: 'Meia diária' },
]

const salvar = async () => {
  const ret = await sEscala.salvarDiaria(atual.value?.coddiaria, {
    codpessoa: model.value.codpessoa,
    data: model.value.data,
    codunidadenegocio: model.value.codunidadenegocio,
    codsetor: model.value.codsetor,
    horario: model.value.horario,
    valor: model.value.valor || null,
    observacao: model.value.observacao || null,
  })
  if (ret) {
    emit('alterou')
    aberto.value = false
  }
}

const executar = async () => {
  const ret = await sEscala.executarDiaria(atual.value.coddiaria, percentual.value)
  if (ret) {
    atual.value = { ...atual.value, ...ret }
    emit('alterou')
  }
}

const desfazer = () => {
  $q.dialog({
    title: 'Desfazer a execução',
    message: 'O título a pagar da diária será estornado. Continuar?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Desfazer', color: 'red-5', flat: true },
  }).onOk(async () => {
    const ret = await sEscala.desfazerDiaria(atual.value.coddiaria)
    if (ret) {
      atual.value = { ...atual.value, ...ret }
      emit('alterou')
    }
  })
}

const excluir = () => {
  $q.dialog({
    title: 'Excluir diária',
    message: 'Excluir esta diária?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sEscala.excluirDiaria(atual.value.coddiaria)) {
      emit('alterou')
      aberto.value = false
    }
  })
}

const urlTitulo = computed(() =>
  atual.value?.codtitulo ? `${process.env.CONTAS_URL}/titulo/${atual.value.codtitulo}` : null,
)

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar()">
        <q-item-label header class="text-h6 row items-center no-wrap">
          {{ atual ? 'Diária' : 'Lançar diária' }}
          <q-space />
          <q-btn
            v-if="executada"
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="receipt_long"
            @click="sEscala.reciboDiaria(atual.coddiaria)"
          >
            <q-tooltip>Recibo</q-tooltip>
          </q-btn>
        </q-item-label>
        <q-separator inset />

        <div class="col scroll">
          <q-card-section>
            <div
              v-for="a in atual?.avisos || []"
              :key="a"
              class="row items-center no-wrap text-orange-8 q-mb-md"
            >
              <q-icon name="warning" size="20px" class="q-mr-sm" />
              {{ a }}
            </div>
            <div class="row q-col-gutter-md">
              <div class="col-12">
                <MgSelectPessoa
                  v-model="model.codpessoa"
                  label="Quem trabalha"
                  :readonly="executada"
                  autofocus
                  :rules="[obrigatorio]"
                />
              </div>
              <div class="col-6">
                <MgInputData
                  v-model="model.data"
                  type="date"
                  label="Dia"
                  :readonly="executada"
                  :rules="[obrigatorio]"
                />
              </div>
              <div class="col-6">
                <MgInputValor
                  v-model="model.valor"
                  label="Valor da diária"
                  prefix="R$"
                  :decimals="2"
                  hint="Vazio = o valor do cadastro do colaborador"
                />
              </div>
              <div class="col-6">
                <MgSelectUnidadeNegocio v-model="model.codunidadenegocio" :rules="[obrigatorio]" />
              </div>
              <div class="col-6">
                <MgSelectSetor v-model="model.codsetor" clearable />
              </div>
              <div class="col-12">
                <EditorHorario v-model="model.horario" cabecalho />
              </div>
              <div class="col-12">
                <MgInput v-model="model.observacao" label="Observação" maxlength="500" />
              </div>
            </div>
          </q-card-section>

          <template v-if="atual">
            <q-separator inset />
            <q-item-label header>Execução</q-item-label>
            <q-list v-if="executada">
              <q-item>
                <q-item-section avatar>
                  <q-icon name="task_alt" color="green-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    Executada a {{ formataNumero(atual.percentual, 0) }}% · R$
                    {{ formataNumero(atual.valorpagar) }}
                  </q-item-label>
                  <q-item-label caption>
                    <a :href="urlTitulo" target="_blank">Título a pagar</a>
                    <template v-if="atual.titulosaldo !== null && atual.titulosaldo !== undefined">
                      · {{ Number(atual.titulosaldo) === 0 ? 'pago' : 'em aberto' }}
                    </template>
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-btn flat dense no-caps label="Desfazer" color="red-5" @click="desfazer()" />
                </q-item-section>
              </q-item>
            </q-list>
            <div class="row items-center q-px-md q-pb-sm">
              <q-option-group
                v-model="percentual"
                :options="opcoesPercentual"
                type="radio"
                inline
              />
              <q-space />
              <span v-if="futura" class="text-caption text-grey-7">executa no dia ou depois</span>
              <q-btn
                flat
                no-caps
                color="primary"
                :label="executada ? 'Mudar o percentual' : 'Executar'"
                :disable="sEscala.salvando || futura"
                @click="executar()"
              />
            </div>
          </template>
        </div>

        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn
            v-if="atual && !executada"
            flat
            label="Excluir"
            color="grey-8"
            tabindex="-1"
            @click="excluir()"
          />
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
