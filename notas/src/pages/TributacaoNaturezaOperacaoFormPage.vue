<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { formataTimestamp } from '@components/formatters'
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import {
  useTributacaoNaturezaOperacaoStore,
  TIPO_PRODUTO_OPTIONS,
} from '../stores/tributacaoNaturezaOperacaoStore'
import MgSelectEstado from '@components/MgSelectEstado.vue'
import MgSelectTributacao from '@components/MgSelectTributacao.vue'
import SelectCfop from '@components/MgSelectCfop.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import { goBack } from '@components/goBack'

const router = useRouter()
const route = useRoute()
const $q = useQuasar()
const tributacaoStore = useTributacaoNaturezaOperacaoStore()

const loading = ref(false)
const codnaturezaoperacao = computed(() => route.params.codnaturezaoperacao)
const isEditMode = computed(() => !!route.params.codtributacaonaturezaoperacao)
const tributacao = computed(() => tributacaoStore.currentTributacao)

const form = ref({
  codtributacao: null,
  codcfop: null,
  codestado: null,
  codtipoproduto: null,
  ncm: null,
  bit: false,
  // Simples Nacional
  csosn: null,
  icmsbase: null,
  icmspercentual: null,
  // Lucro Presumido ICMS
  icmscst: null,
  icmslpbase: null,
  icmslppercentual: null,
  icmslppercentualimportado: null,
  // PIS/COFINS
  piscst: null,
  pispercentual: null,
  cofinscst: null,
  cofinspercentual: null,
  // IPI/CSLL/IRPJ
  ipicst: null,
  csllpercentual: null,
  irpjpercentual: null,
  // Produtor Rural
  certidaosefazmt: false,
  fethabkg: null,
  iagrokg: null,
  funruralpercentual: null,
  senarpercentual: null,
  // Contábil
  acumuladordominiovista: null,
  acumuladordominioprazo: null,
  historicodominio: null,
  movimentacaofisica: false,
  movimentacaocontabil: false,
  // Observações
  observacoesnf: null,
})

const formatValidationErrors = (error) => {
  if (error.response?.data?.errors) {
    const errors = error.response.data.errors
    const messages = []
    for (const fieldErrors of Object.values(errors)) {
      messages.push(...fieldErrors)
    }
    return messages.join('\n')
  }
  return error.response?.data?.message || error.message
}

const loadFormData = async () => {
  if (isEditMode.value) {
    loading.value = true
    try {
      tributacaoStore.setCodNaturezaOperacao(parseInt(codnaturezaoperacao.value))
      await tributacaoStore.fetchTributacao(route.params.codtributacaonaturezaoperacao)
      if (tributacao.value) {
        form.value = {
          codtributacao: tributacao.value.codtributacao,
          codcfop: tributacao.value.codcfop,
          codestado: tributacao.value.codestado,
          codtipoproduto: tributacao.value.codtipoproduto,
          ncm: tributacao.value.ncm,
          bit: tributacao.value.bit || false,
          // Simples Nacional
          csosn: tributacao.value.csosn,
          icmsbase: tributacao.value.icmsbase,
          icmspercentual: tributacao.value.icmspercentual,
          // Lucro Presumido ICMS
          icmscst: tributacao.value.icmscst,
          icmslpbase: tributacao.value.icmslpbase,
          icmslppercentual: tributacao.value.icmslppercentual,
          icmslppercentualimportado: tributacao.value.icmslppercentualimportado,
          // PIS/COFINS
          piscst: tributacao.value.piscst,
          pispercentual: tributacao.value.pispercentual,
          cofinscst: tributacao.value.cofinscst,
          cofinspercentual: tributacao.value.cofinspercentual,
          // IPI/CSLL/IRPJ
          ipicst: tributacao.value.ipicst,
          csllpercentual: tributacao.value.csllpercentual,
          irpjpercentual: tributacao.value.irpjpercentual,
          // Produtor Rural
          certidaosefazmt: tributacao.value.certidaosefazmt || false,
          fethabkg: tributacao.value.fethabkg,
          iagrokg: tributacao.value.iagrokg,
          funruralpercentual: tributacao.value.funruralpercentual,
          senarpercentual: tributacao.value.senarpercentual,
          // Contábil
          acumuladordominiovista: tributacao.value.acumuladordominiovista,
          acumuladordominioprazo: tributacao.value.acumuladordominioprazo,
          historicodominio: tributacao.value.historicodominio,
          movimentacaofisica: tributacao.value.movimentacaofisica || false,
          movimentacaocontabil: tributacao.value.movimentacaocontabil || false,
          // Observações
          observacoesnf: tributacao.value.observacoesnf,
        }
      }
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao carregar Tributação',
        caption: formatValidationErrors(error),
        multiLine: true,
      })
      router.push(voltarPara.value)
    } finally {
      loading.value = false
    }
  } else {
    tributacaoStore.setCodNaturezaOperacao(parseInt(codnaturezaoperacao.value))
  }
}

const handleSubmit = async () => {
  $q.dialog({
    title: 'Confirmação',
    message: 'Tem certeza que deseja salvar?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Salvar', color: 'primary', flat: true },
  }).onOk(async () => {
    loading.value = true
    try {
      if (isEditMode.value) {
        await tributacaoStore.updateTributacao(
          route.params.codtributacaonaturezaoperacao,
          form.value,
        )
        $q.notify({ type: 'positive', message: 'Tributação atualizada com sucesso' })
      } else {
        await tributacaoStore.createTributacao(form.value)
        $q.notify({ type: 'positive', message: 'Tributação criada com sucesso' })
      }
      goBack(router, voltarPara.value)
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: `Erro ao ${isEditMode.value ? 'atualizar' : 'criar'} Tributação`,
        caption: formatValidationErrors(error),
        multiLine: true,
        timeout: 5000,
      })
    } finally {
      loading.value = false
    }
  })
}

// Destino da seta e do Salvar quando não há página anterior do app: a natureza de operação
const voltarPara = computed(() => ({
  name: 'natureza-operacao-view',
  params: { codnaturezaoperacao: codnaturezaoperacao.value },
}))

onMounted(async () => {
  await loadFormData()
})
</script>

<template>
  <q-page class="q-pa-md">
    <div style="max-width: 900px; margin: 0 auto">
      <q-form @submit.prevent="handleSubmit">
        <!-- Header -->
        <div class="row items-center q-mb-md">
          <MgBotaoVoltar color="grey-7" :para="voltarPara" :disable="loading" />
          <div class="text-h5 q-ml-sm">
            <template v-if="isEditMode">
              Alterar Tributação #{{ route.params.codtributacaonaturezaoperacao }}
            </template>
            <template v-else>Nova Tributação</template>
          </div>
        </div>

        <!-- Card 1 - Identificação -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="badge" class="q-mr-sm" />
            Identificação
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <!-- Tributação -->
              <div class="col-12 col-sm-6">
                <MgSelectTributacao
                  v-model="form.codtributacao"
                  label="Tributação *"
                  clearable
                  :disable="loading"
                  :rules="[(val) => val !== null || 'Tributação é obrigatória']"
                />
              </div>

              <!-- CFOP -->
              <div class="col-12 col-sm-6">
                <SelectCfop
                  v-model="form.codcfop"
                  label="CFOP *"
                  clearable
                  :disable="loading"
                  :rules="[(val) => val !== null || 'CFOP é obrigatório']"
                />
              </div>

              <!-- Tipo de Produto -->
              <div class="col-12 col-sm-6">
                <MgSelect
                  v-model="form.codtipoproduto"
                  :options="TIPO_PRODUTO_OPTIONS"
                  option-value="value"
                  option-label="label"
                  emit-value
                  map-options
                  outlined
                  clearable
                  label="Tipo de Produto"
                  :disable="loading"
                >
                  <template v-slot:prepend>
                    <q-icon name="category" />
                  </template>
                </MgSelect>
              </div>

              <!-- Estado -->
              <div class="col-12 col-sm-6">
                <MgSelectEstado
                  v-model="form.codestado"
                  label="Estado"
                  clearable
                  :disable="loading"
                />
              </div>

              <!-- NCM -->
              <div class="col-12 col-sm-6">
                <MgInput v-model="form.ncm" outlined label="NCM" maxlength="10" :disable="loading">
                  <template v-slot:prepend>
                    <q-icon name="tag" />
                  </template>
                </MgInput>
              </div>

              <!-- BIT -->
              <div class="col-12 col-sm-6">
                <q-toggle v-model="form.bit" label="BIT" :disable="loading" />
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 2 - Simples Nacional -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="store" class="q-mr-sm" />
            Simples Nacional
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-4">
                <MgInputValor
                  v-model="form.csosn"
                  :decimals="0"
                  :grouping="false"
                  label="CSOSN"
                  :disable="loading"
                >
                  <template v-slot:prepend>
                    <q-icon name="tag" />
                  </template>
                </MgInputValor>
              </div>
              <div class="col-12 col-sm-4">
                <MgInputValor v-model="form.icmsbase" label="Base ICMS (%)" :readonly="loading" />
              </div>
              <div class="col-12 col-sm-4">
                <MgInputValor
                  v-model="form.icmspercentual"
                  label="Alíquota (%)"
                  :readonly="loading"
                />
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 3 - ICMS -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="account_balance" class="q-mr-sm" />
            ICMS
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-3">
                <MgInputValor
                  v-model="form.icmscst"
                  :decimals="0"
                  :grouping="false"
                  label="CST"
                  :disable="loading"
                />
              </div>
              <div class="col-12 col-sm-3">
                <MgInputValor v-model="form.icmslpbase" label="Base (%)" :readonly="loading" />
              </div>
              <div class="col-12 col-sm-3">
                <MgInputValor
                  v-model="form.icmslppercentual"
                  label="Alíquota (%)"
                  :readonly="loading"
                />
              </div>
              <div class="col-12 col-sm-3">
                <MgInputValor
                  v-model="form.icmslppercentualimportado"
                  label="Alíquota Importado (%)"
                  :readonly="loading"
                />
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 4 - PIS/COFINS -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="paid" class="q-mr-sm" />
            PIS / COFINS
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-3">
                <MgInputValor
                  v-model="form.piscst"
                  :decimals="0"
                  :grouping="false"
                  label="PIS CST"
                  :disable="loading"
                />
              </div>
              <div class="col-12 col-sm-3">
                <MgInputValor v-model="form.pispercentual" label="PIS (%)" :readonly="loading" />
              </div>
              <div class="col-12 col-sm-3">
                <MgInputValor
                  v-model="form.cofinscst"
                  :decimals="0"
                  :grouping="false"
                  label="COFINS CST"
                  :disable="loading"
                />
              </div>
              <div class="col-12 col-sm-3">
                <MgInputValor
                  v-model="form.cofinspercentual"
                  label="COFINS (%)"
                  :readonly="loading"
                />
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 5 - IPI/CSLL/IRPJ -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="receipt_long" class="q-mr-sm" />
            IPI / CSLL / IRPJ
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-4">
                <MgInputValor
                  v-model="form.ipicst"
                  :decimals="0"
                  :grouping="false"
                  label="IPI CST"
                  :disable="loading"
                />
              </div>
              <div class="col-12 col-sm-4">
                <MgInputValor v-model="form.csllpercentual" label="CSLL (%)" :readonly="loading" />
              </div>
              <div class="col-12 col-sm-4">
                <MgInputValor v-model="form.irpjpercentual" label="IRPJ (%)" :readonly="loading" />
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 6 - Produtor Rural -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="agriculture" class="q-mr-sm" />
            Produtor Rural
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-4">
                <q-toggle
                  v-model="form.certidaosefazmt"
                  label="Certidão SEFAZ MT"
                  :disable="loading"
                />
              </div>
              <div class="col-12 col-sm-4">
                <MgInputValor
                  v-model="form.fethabkg"
                  label="FETHAB por KG"
                  :decimals="4"
                  :readonly="loading"
                />
              </div>
              <div class="col-12 col-sm-4">
                <MgInputValor
                  v-model="form.iagrokg"
                  label="IAGRO por KG"
                  :decimals="4"
                  :readonly="loading"
                />
              </div>
              <div class="col-12 col-sm-4">
                <MgInputValor
                  v-model="form.funruralpercentual"
                  label="FUNRURAL (%)"
                  :readonly="loading"
                />
              </div>
              <div class="col-12 col-sm-4">
                <MgInputValor
                  v-model="form.senarpercentual"
                  label="SENAR (%)"
                  :readonly="loading"
                />
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 7 - Contábil -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="account_balance" class="q-mr-sm" />
            Contábil
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-6">
                <MgInput
                  v-model="form.acumuladordominiovista"
                  outlined
                  label="Acumulador Domínio Vista"
                  :disable="loading"
                />
              </div>
              <div class="col-12 col-sm-6">
                <MgInput
                  v-model="form.acumuladordominioprazo"
                  outlined
                  label="Acumulador Domínio Prazo"
                  :disable="loading"
                />
              </div>
              <div class="col-12">
                <MgInput
                  v-model="form.historicodominio"
                  outlined
                  type="textarea"
                  label="Histórico Domínio"
                  :disable="loading"
                  rows="2"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-toggle
                  v-model="form.movimentacaofisica"
                  label="Movimentação Física"
                  :disable="loading"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-toggle
                  v-model="form.movimentacaocontabil"
                  label="Movimentação Contábil"
                  :disable="loading"
                />
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 8 - Observações -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="notes" class="q-mr-sm" />
            Observações
          </div>
          <q-card-section>
            <MgInput
              v-model="form.observacoesnf"
              outlined
              type="textarea"
              label="Observações para Nota Fiscal"
              :disable="loading"
              rows="3"
            />
          </q-card-section>
        </q-card>

        <!-- Auditoria -->
        <div v-if="isEditMode && tributacao" class="text-caption text-grey q-mt-md">
          <span v-if="tributacao.usuarioAlteracao">
            Alterado em {{ formataTimestamp(tributacao.alteracao, 4, true) }} por
            {{ tributacao.usuarioAlteracao.usuario }}
          </span>
        </div>

        <!-- FAB Salvar -->
        <q-page-sticky position="bottom-right" :offset="[18, 18]">
          <q-btn fab color="primary" icon="save" type="submit" :loading="loading">
            <q-tooltip>Salvar</q-tooltip>
          </q-btn>
        </q-page-sticky>
      </q-form>
    </div>
  </q-page>
</template>
