<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { formataTimestamp } from '@components/formatters'
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import {
  useNaturezaOperacaoStore,
  FINNFE_OPTIONS,
  OPERACAO_OPTIONS,
  PRECO_OPTIONS,
} from '../stores/naturezaOperacaoStore'
import api from '../services/api'
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import { goBack } from '@components/goBack'

const router = useRouter()
const route = useRoute()
const $q = useQuasar()
const naturezaOperacaoStore = useNaturezaOperacaoStore()

const loading = ref(false)
const isEditMode = computed(() => !!route.params.codnaturezaoperacao)
const naturezaOperacao = computed(() => naturezaOperacaoStore.currentNaturezaOperacao)

// Options para selects assíncronos
const naturezaDevolucaoOptions = ref([])
const tipoTituloOptions = ref([])
const contaContabilOptions = ref([])
const estoqueMovimentoTipoOptions = ref([])

const form = ref({
  naturezaoperacao: '',
  codoperacao: null,
  emitida: false,
  finnfe: null,
  codnaturezaoperacaodevolucao: null,
  codtipotitulo: null,
  codcontacontabil: null,
  codestoquemovimentotipo: null,
  ibpt: false,
  estoque: false,
  financeiro: false,
  compra: false,
  venda: false,
  vendadevolucao: false,
  transferencia: false,
  preco: null,
  observacoesnf: '',
  mensagemprocom: '',
})

// Funções de filtro para os selects
const filterNaturezaDevolucao = async (val, update, abort) => {
  if (val.length < 2) {
    abort()
    return
  }
  try {
    const res = await api.get('/v1/select/natureza-operacao', { params: { busca: val } })
    update(() => {
      naturezaDevolucaoOptions.value = res.data
    })
  } catch {
    abort()
  }
}

const filterTipoTitulo = async (val, update, abort) => {
  if (val.length < 2) {
    abort()
    return
  }
  try {
    const res = await api.get('/v1/select/tipo-titulo', { params: { busca: val } })
    update(() => {
      tipoTituloOptions.value = res.data
    })
  } catch {
    abort()
  }
}

const filterContaContabil = async (val, update, abort) => {
  if (val.length < 2) {
    abort()
    return
  }
  try {
    const res = await api.get('/v1/select/conta-contabil', { params: { busca: val } })
    update(() => {
      contaContabilOptions.value = res.data
    })
  } catch {
    abort()
  }
}

const filterEstoqueMovimentoTipo = async (val, update, abort) => {
  if (val.length < 2) {
    abort()
    return
  }
  try {
    const res = await api.get('/v1/select/estoque-movimento-tipo', { params: { busca: val } })
    update(() => {
      estoqueMovimentoTipoOptions.value = res.data
    })
  } catch {
    abort()
  }
}

// Carrega opções iniciais para modo edição
const loadInitialOptions = async () => {
  const promises = []
  if (form.value.codnaturezaoperacaodevolucao) {
    promises.push(
      api
        .get('/v1/select/natureza-operacao', {
          params: { codnaturezaoperacao: form.value.codnaturezaoperacaodevolucao },
        })
        .then((res) => {
          naturezaDevolucaoOptions.value = res.data
        }),
    )
  }
  if (form.value.codtipotitulo) {
    promises.push(
      api
        .get('/v1/select/tipo-titulo', {
          params: { codtipotitulo: form.value.codtipotitulo },
        })
        .then((res) => {
          tipoTituloOptions.value = res.data
        }),
    )
  }
  if (form.value.codcontacontabil) {
    promises.push(
      api
        .get('/v1/select/conta-contabil', {
          params: { codcontacontabil: form.value.codcontacontabil },
        })
        .then((res) => {
          contaContabilOptions.value = res.data
        }),
    )
  }
  if (form.value.codestoquemovimentotipo) {
    promises.push(
      api
        .get('/v1/select/estoque-movimento-tipo', {
          params: { codestoquemovimentotipo: form.value.codestoquemovimentotipo },
        })
        .then((res) => {
          estoqueMovimentoTipoOptions.value = res.data
        }),
    )
  }
  await Promise.all(promises)
}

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
      await naturezaOperacaoStore.fetchNaturezaOperacao(route.params.codnaturezaoperacao)
      if (naturezaOperacao.value) {
        form.value = {
          naturezaoperacao: naturezaOperacao.value.naturezaoperacao || '',
          codoperacao: naturezaOperacao.value.codoperacao,
          emitida: naturezaOperacao.value.emitida || false,
          finnfe: naturezaOperacao.value.finnfe,
          codnaturezaoperacaodevolucao: naturezaOperacao.value.codnaturezaoperacaodevolucao,
          codtipotitulo: naturezaOperacao.value.codtipotitulo,
          codcontacontabil: naturezaOperacao.value.codcontacontabil,
          codestoquemovimentotipo: naturezaOperacao.value.codestoquemovimentotipo,
          ibpt: naturezaOperacao.value.ibpt || false,
          estoque: naturezaOperacao.value.estoque || false,
          financeiro: naturezaOperacao.value.financeiro || false,
          compra: naturezaOperacao.value.compra || false,
          venda: naturezaOperacao.value.venda || false,
          vendadevolucao: naturezaOperacao.value.vendadevolucao || false,
          transferencia: naturezaOperacao.value.transferencia || false,
          preco: naturezaOperacao.value.preco || null,
          observacoesnf: naturezaOperacao.value.observacoesnf || '',
          mensagemprocom: naturezaOperacao.value.mensagemprocom || '',
        }
        await loadInitialOptions()
      }
    } catch (error) {
      const errorMessage = formatValidationErrors(error)
      $q.notify({
        type: 'negative',
        message: 'Erro ao carregar Natureza de Operação',
        caption: errorMessage,
        multiLine: true,
        timeout: 5000,
      })
      router.push({ name: 'natureza-operacao' })
    } finally {
      loading.value = false
    }
    return
  }
  // Reset form para criação
  form.value = {
    naturezaoperacao: '',
    codoperacao: null,
    emitida: false,
    finnfe: null,
    codnaturezaoperacaodevolucao: null,
    codtipotitulo: null,
    codcontacontabil: null,
    codestoquemovimentotipo: null,
    ibpt: false,
    estoque: false,
    financeiro: false,
    compra: false,
    venda: false,
    vendadevolucao: false,
    transferencia: false,
    preco: null,
    observacoesnf: '',
    mensagemprocom: '',
  }
}

const handleSubmit = async () => {
  $q.dialog({
    title: 'Confirmação',
    message: 'Tem certeza que deseja salvar?',
    cancel: {
      label: 'Cancelar',
      color: 'grey-8',
      flat: true,
    },
    ok: {
      label: 'Salvar',
      color: 'primary',
      flat: true,
    },
  }).onOk(async () => {
    loading.value = true
    try {
      if (isEditMode.value) {
        await naturezaOperacaoStore.updateNaturezaOperacao(
          route.params.codnaturezaoperacao,
          form.value,
        )
        $q.notify({
          type: 'positive',
          message: 'Natureza de Operação atualizada com sucesso',
        })
      } else {
        await naturezaOperacaoStore.createNaturezaOperacao(form.value)
        $q.notify({
          type: 'positive',
          message: 'Natureza de Operação criada com sucesso',
        })
      }
      goBack(router, { name: 'natureza-operacao' })
    } catch (error) {
      const errorMessage = formatValidationErrors(error)
      $q.notify({
        type: 'negative',
        message: `Erro ao ${isEditMode.value ? 'atualizar' : 'criar'} Natureza de Operação`,
        caption: errorMessage,
        multiLine: true,
        timeout: 5000,
      })
    } finally {
      loading.value = false
    }
  })
}

// Destino da seta quando não há página anterior do app: a natureza (alterando) ou a listagem
const voltarPara = computed(() =>
  isEditMode.value
    ? {
        name: 'natureza-operacao-view',
        params: { codnaturezaoperacao: route.params.codnaturezaoperacao },
      }
    : { name: 'natureza-operacao' },
)

onMounted(() => {
  loadFormData()
})
</script>

<template>
  <q-page class="q-pa-md">
    <div style="max-width: 800px; margin: 0 auto">
      <q-form @submit.prevent="handleSubmit">
        <!-- Header -->
        <div class="row items-center q-mb-md">
          <MgBotaoVoltar color="grey-7" :para="voltarPara" :disable="loading" />
          <div class="text-h5 q-ml-sm">
            <template v-if="isEditMode">
              Alterar Natureza de Operação #{{ route.params.codnaturezaoperacao }}
            </template>
            <template v-else>Nova Natureza de Operação</template>
          </div>
        </div>

        <!-- Card 1 - Identificação -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="badge" class="q-mr-sm" />
            Identificação
          </div>
          <q-card-section>
            <!-- Natureza de Operação -->
            <MgInput
              v-model="form.naturezaoperacao"
              outlined
              autofocus
              label="Natureza de Operação *"
              maxlength="50"
              counter
              placeholder="Ex: Venda"
              :disable="loading"
              :rules="[
                (val) => !!val || 'Natureza de Operação é obrigatória',
                (val) => val.length <= 50 || 'Máximo 50 caracteres',
              ]"
              class="q-mb-md"
            >
              <template v-slot:prepend>
                <q-icon name="swap_horiz" />
              </template>
            </MgInput>

            <div class="row q-col-gutter-md">
              <!-- Operação -->
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.codoperacao"
                  :options="OPERACAO_OPTIONS"
                  option-value="value"
                  option-label="label"
                  emit-value
                  map-options
                  outlined
                  label="Operação *"
                  :disable="loading"
                  :rules="[(val) => val !== null || 'Operação é obrigatória']"
                >
                  <template v-slot:prepend>
                    <q-icon name="compare_arrows" />
                  </template>
                </q-select>
              </div>

              <!-- Finalidade NFe -->
              <div class="col-12 col-sm-6">
                <MgSelect
                  v-model="form.finnfe"
                  :options="FINNFE_OPTIONS"
                  option-value="value"
                  option-label="label"
                  emit-value
                  map-options
                  outlined
                  clearable
                  label="Finalidade NFe"
                  :disable="loading"
                >
                  <template v-slot:prepend>
                    <q-icon name="description" />
                  </template>
                </MgSelect>
              </div>
            </div>

            <!-- Toggle Emitida -->
            <div align="right" class="q-mt-md">
              <q-toggle v-model="form.emitida" label="Nossa Emissão" :disable="loading" />
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 2 - Relacionamentos -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="link" class="q-mr-sm" />
            Relacionamentos
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <!-- Natureza de Devolução -->
              <div class="col-12 col-sm-6">
                <MgSelect
                  v-model="form.codnaturezaoperacaodevolucao"
                  :options="naturezaDevolucaoOptions"
                  option-value="codnaturezaoperacao"
                  option-label="naturezaoperacao"
                  emit-value
                  map-options
                  outlined
                  clearable
                  use-input
                  input-debounce="300"
                  label="Natureza Devolução"
                  hint="Digite para buscar"
                  :disable="loading"
                  @filter="filterNaturezaDevolucao"
                >
                  <template v-slot:prepend>
                    <q-icon name="undo" />
                  </template>
                  <template v-slot:no-option>
                    <q-item>
                      <q-item-section class="text-grey">Digite para buscar...</q-item-section>
                    </q-item>
                  </template>
                </MgSelect>
              </div>

              <!-- Tipo Título -->
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.codtipotitulo"
                  :options="tipoTituloOptions"
                  option-value="codtipotitulo"
                  option-label="tipotitulo"
                  emit-value
                  map-options
                  outlined
                  use-input
                  input-debounce="300"
                  label="Tipo Título *"
                  hint="Digite para buscar"
                  :disable="loading"
                  :rules="[(val) => val !== null || 'Tipo Título é obrigatório']"
                  @filter="filterTipoTitulo"
                >
                  <template v-slot:prepend>
                    <q-icon name="receipt" />
                  </template>
                  <template v-slot:no-option>
                    <q-item>
                      <q-item-section class="text-grey">Digite para buscar...</q-item-section>
                    </q-item>
                  </template>
                </q-select>
              </div>

              <!-- Conta Contábil -->
              <div class="col-12 col-sm-6">
                <MgSelect
                  v-model="form.codcontacontabil"
                  :options="contaContabilOptions"
                  option-value="codcontacontabil"
                  option-label="contacontabil"
                  emit-value
                  map-options
                  outlined
                  clearable
                  use-input
                  input-debounce="300"
                  label="Conta Contábil"
                  hint="Digite para buscar"
                  :disable="loading"
                  @filter="filterContaContabil"
                >
                  <template v-slot:prepend>
                    <q-icon name="account_balance" />
                  </template>
                  <template v-slot:no-option>
                    <q-item>
                      <q-item-section class="text-grey">Digite para buscar...</q-item-section>
                    </q-item>
                  </template>
                </MgSelect>
              </div>

              <!-- Tipo Movimento Estoque -->
              <div class="col-12 col-sm-6">
                <MgSelect
                  v-model="form.codestoquemovimentotipo"
                  :options="estoqueMovimentoTipoOptions"
                  option-value="codestoquemovimentotipo"
                  option-label="descricao"
                  emit-value
                  map-options
                  outlined
                  clearable
                  use-input
                  input-debounce="300"
                  label="Tipo Mov. Estoque"
                  hint="Digite para buscar"
                  :disable="loading"
                  @filter="filterEstoqueMovimentoTipo"
                >
                  <template v-slot:prepend>
                    <q-icon name="inventory" />
                  </template>
                  <template v-slot:no-option>
                    <q-item>
                      <q-item-section class="text-grey">Digite para buscar...</q-item-section>
                    </q-item>
                  </template>
                </MgSelect>
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 3 - Configurações -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="settings" class="q-mr-sm" />
            Configurações
          </div>
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-6 col-sm-4 col-md-3">
                <q-toggle v-model="form.ibpt" label="Usa IBPT" :disable="loading" />
              </div>
              <div class="col-6 col-sm-4 col-md-3">
                <q-toggle v-model="form.estoque" label="Mov. Estoque" :disable="loading" />
              </div>
              <div class="col-6 col-sm-4 col-md-3">
                <q-toggle v-model="form.financeiro" label="Mov. Financeiro" :disable="loading" />
              </div>
              <div class="col-6 col-sm-4 col-md-3">
                <q-toggle v-model="form.compra" label="É Compra" :disable="loading" />
              </div>
              <div class="col-6 col-sm-4 col-md-3">
                <q-toggle v-model="form.venda" label="É Venda" :disable="loading" />
              </div>
              <div class="col-6 col-sm-4 col-md-3">
                <q-toggle v-model="form.vendadevolucao" label="Dev. Venda" :disable="loading" />
              </div>
              <div class="col-6 col-sm-4 col-md-3">
                <q-toggle v-model="form.transferencia" label="Transferência" :disable="loading" />
              </div>
              <div class="col-6 col-sm-4 col-md-3">
                <MgSelect
                  v-model="form.preco"
                  :options="PRECO_OPTIONS"
                  option-value="value"
                  option-label="label"
                  emit-value
                  map-options
                  outlined
                  dense
                  clearable
                  label="Atualiza Preço"
                  :disable="loading"
                />
              </div>
            </div>
          </q-card-section>
        </q-card>

        <!-- Card 4 - Observações -->
        <q-card class="q-mb-md" flat bordered>
          <div class="text-subtitle1 text-white bg-primary q-pa-sm">
            <q-icon name="notes" class="q-mr-sm" />
            Observações
          </div>
          <q-card-section>
            <!-- Observações NF -->
            <MgInput
              v-model="form.observacoesnf"
              outlined
              type="textarea"
              label="Observações para Nota Fiscal"
              :disable="loading"
              rows="3"
              class="q-mb-md"
            >
              <template v-slot:prepend>
                <q-icon name="note" />
              </template>
            </MgInput>

            <!-- Mensagem PROCOM -->
            <MgInput
              v-model="form.mensagemprocom"
              outlined
              type="textarea"
              label="Mensagem PROCOM"
              :disable="loading"
              rows="3"
            >
              <template v-slot:prepend>
                <q-icon name="message" />
              </template>
            </MgInput>
          </q-card-section>
        </q-card>

        <!-- Auditoria -->
        <div v-if="isEditMode && naturezaOperacao" class="text-caption text-grey q-mt-md">
          <span v-if="naturezaOperacao.usuarioAlteracao">
            Alterado em {{ formataTimestamp(naturezaOperacao.alteracao, 4, true) }} por
            {{ naturezaOperacao.usuarioAlteracao.usuario }}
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
