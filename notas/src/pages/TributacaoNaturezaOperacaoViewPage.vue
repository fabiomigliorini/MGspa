<script setup>
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import {
  formataCfop,
  formataPercentual,
  formataNumero,
  formataCodigo,
} from '@components/formatters'
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import {
  useTributacaoNaturezaOperacaoStore,
  TIPO_PRODUTO_OPTIONS,
} from '../stores/tributacaoNaturezaOperacaoStore'

const router = useRouter()
const route = useRoute()
const $q = useQuasar()
const tributacaoStore = useTributacaoNaturezaOperacaoStore()

const loading = ref(false)
const codnaturezaoperacao = computed(() => route.params.codnaturezaoperacao)
const codtributacaonaturezaoperacao = computed(() => route.params.codtributacaonaturezaoperacao)
const tributacao = computed(() => tributacaoStore.currentTributacao)

const getTipoProdutoLabel = (codtipoproduto) => {
  const opt = TIPO_PRODUTO_OPTIONS.find((o) => o.value === codtipoproduto)
  return opt ? opt.label : '-'
}

// Monta título da tributação
const titulo = computed(() => {
  if (!tributacao.value) return ''
  const parts = [
    tributacao.value.tributacao?.tributacao,
    tributacao.value.tipoProduto?.tipoproduto,
    tributacao.value.estado?.sigla,
    tributacao.value.ncm || 'Demais NCMs',
  ].filter(Boolean)
  return parts.join(' / ')
})

// Rota de voltar (usada no template e após exclusão)
const backRoute = computed(() => ({
  name: 'natureza-operacao-view',
  params: { codnaturezaoperacao: codnaturezaoperacao.value },
}))

const handleDelete = () => {
  $q.dialog({
    title: 'Confirmar exclusão',
    message: `Deseja excluir esta tributação?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await tributacaoStore.deleteTributacao(codtributacaonaturezaoperacao.value)
      $q.notify({ type: 'positive', message: 'Tributação excluída com sucesso' })
      router.push(backRoute.value)
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao excluir',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

const loadData = async () => {
  loading.value = true
  try {
    tributacaoStore.setCodNaturezaOperacao(parseInt(codnaturezaoperacao.value))
    await tributacaoStore.fetchTributacao(codtributacaonaturezaoperacao.value)
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao carregar Tributação',
      caption: error.response?.data?.message || error.message,
    })
    router.push(backRoute.value)
  } finally {
    loading.value = false
  }
}

onMounted(loadData)
</script>

<template>
  <q-page>
    <!-- Loading -->
    <div v-if="loading" class="row justify-center q-py-xl">
      <q-spinner color="primary" size="3em" />
    </div>

    <div v-else-if="tributacao" class="q-pa-md" style="max-width: 1086px; margin: auto">
      <!-- Cabeçalho: inicial, título e resumo; ações à direita -->
      <div class="row items-center q-mb-md">
        <div class="col-12 col-sm row items-center no-wrap">
          <q-avatar color="primary" text-color="white">{{ titulo.charAt(0) }}</q-avatar>
          <div class="col q-ml-md overflow-hidden">
            <div class="text-h5 ellipsis">{{ titulo }}</div>
            <div class="text-caption text-grey-7 ellipsis">
              {{ formataCodigo(tributacao.codtributacaonaturezaoperacao) }}
              <template v-if="tributacao.codcfop">
                · CFOP {{ formataCfop(tributacao.cfop?.codcfop) }}
                {{ tributacao.cfop?.cfop || '' }}</template
              >
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
          <MgInfoCriacao :registro="tributacao" />
          <q-btn
            flat
            dense
            round
            size="sm"
            icon="edit"
            color="grey-7"
            :to="{
              name: 'tributacao-natureza-operacao-edit',
              params: {
                codnaturezaoperacao: codnaturezaoperacao,
                codtributacaonaturezaoperacao: codtributacaonaturezaoperacao,
              },
            }"
          >
            <q-tooltip>Editar</q-tooltip>
          </q-btn>
          <q-btn flat dense round size="sm" icon="delete" color="grey-7" @click="handleDelete">
            <q-tooltip>Excluir</q-tooltip>
          </q-btn>
        </div>
      </div>

      <div class="row q-col-gutter-md">
        <!-- Chave -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Chave</q-item-label>
            <q-list>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="tag" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ formataCodigo(tributacao.codtributacaonaturezaoperacao) }}
                  </q-item-label>
                  <q-item-label caption>Código</q-item-label>
                </q-item-section>
              </q-item>
              <q-item
                v-if="tributacao.codtributacao"
                clickable
                :to="{
                  name: 'tributacao-cadastro-edit',
                  params: { codtributacao: tributacao.codtributacao },
                }"
                target="_blank"
              >
                <q-item-section avatar>
                  <q-icon name="receipt_long" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-primary">
                    {{ tributacao.tributacao?.tributacao || '-' }}
                  </q-item-label>
                  <q-item-label caption>Tributação</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey" />
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="category" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ getTipoProdutoLabel(tributacao.codtipoproduto) }}</q-item-label>
                  <q-item-label caption>Tipo de Produto</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="toggle_on" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.bit ? 'Sim' : 'Não' }}</q-item-label>
                  <q-item-label caption>BIT</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.ncm">
                <q-item-section avatar>
                  <q-icon name="qr_code" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.ncm }}</q-item-label>
                  <q-item-label caption>NCM</q-item-label>
                </q-item-section>
              </q-item>
              <q-item
                v-if="tributacao.codestado"
                clickable
                :to="{ name: 'cidade' }"
                target="_blank"
              >
                <q-item-section avatar>
                  <q-icon name="place" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-primary">
                    {{ tributacao.estado?.estado || '-' }}
                  </q-item-label>
                  <q-item-label caption>Estado</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey" />
                </q-item-section>
              </q-item>
              <q-item
                v-if="tributacao.codcfop"
                clickable
                :to="{
                  name: 'cfop-edit',
                  params: { codcfop: tributacao.codcfop },
                }"
                target="_blank"
              >
                <q-item-section avatar>
                  <q-icon name="compare_arrows" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-primary">
                    {{ formataCfop(tributacao.cfop?.codcfop) }} - {{ tributacao.cfop?.cfop || '' }}
                  </q-item-label>
                  <q-item-label caption>CFOP</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey" />
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Contábil -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Contábil</q-item-label>
            <q-list>
              <q-item v-if="tributacao.acumuladordominiovista">
                <q-item-section avatar>
                  <q-icon name="payments" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.acumuladordominiovista }}</q-item-label>
                  <q-item-label caption>Acumulador Vista</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.acumuladordominioprazo">
                <q-item-section avatar>
                  <q-icon name="event" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.acumuladordominioprazo }}</q-item-label>
                  <q-item-label caption>Acumulador Prazo</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.historicodominio">
                <q-item-section avatar>
                  <q-icon name="notes" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.historicodominio }}</q-item-label>
                  <q-item-label caption>Histórico Domínio</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="inventory_2" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.movimentacaofisica ? 'Sim' : 'Não' }}</q-item-label>
                  <q-item-label caption>Movimentação Física</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.movimentacaocontabil ? 'Sim' : 'Não' }}</q-item-label>
                  <q-item-label caption>Movimentação Contábil</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Lucro Presumido -->
        <div class="col-12">
          <q-card flat bordered>
            <q-item-label header>Lucro Presumido</q-item-label>
            <q-list class="row">
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    CST {{ tributacao.icmscst ?? '-' }} · Base
                    {{ formataPercentual(tributacao.icmslpbase) }} · Alíquota
                    {{ formataPercentual(tributacao.icmslppercentual) }}
                  </q-item-label>
                  <q-item-label caption>ICMS</q-item-label>
                </q-item-section>
              </q-item>
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="receipt" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    CST {{ tributacao.piscst ?? '-' }} · Alíquota
                    {{ formataPercentual(tributacao.pispercentual) }}
                  </q-item-label>
                  <q-item-label caption>PIS</q-item-label>
                </q-item-section>
              </q-item>
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="receipt" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    CST {{ tributacao.cofinscst ?? '-' }} · Alíquota
                    {{ formataPercentual(tributacao.cofinspercentual) }}
                  </q-item-label>
                  <q-item-label caption>COFINS</q-item-label>
                </q-item-section>
              </q-item>
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="factory" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    IPI CST {{ tributacao.ipicst ?? '-' }} · CSLL
                    {{ formataPercentual(tributacao.csllpercentual) }} · IRPJ
                    {{ formataPercentual(tributacao.irpjpercentual) }}
                  </q-item-label>
                  <q-item-label caption>IPI / CSLL / IRPJ</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Simples Nacional -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Simples Nacional</q-item-label>
            <q-list>
              <q-item v-if="tributacao.csosn != null">
                <q-item-section avatar>
                  <q-icon name="gavel" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.csosn }}</q-item-label>
                  <q-item-label caption>CSOSN</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.icmsbase != null">
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataPercentual(tributacao.icmsbase) }}</q-item-label>
                  <q-item-label caption>ICMS Base</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.icmspercentual != null">
                <q-item-section avatar>
                  <q-icon name="percent" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataPercentual(tributacao.icmspercentual) }}</q-item-label>
                  <q-item-label caption>ICMS %</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Produtor Rural -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Produtor Rural</q-item-label>
            <q-list>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="verified" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ tributacao.certidaosefazmt ? 'Sim' : 'Não' }}</q-item-label>
                  <q-item-label caption>Certidão SEFAZ MT</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.fethabkg">
                <q-item-section avatar>
                  <q-icon name="scale" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(tributacao.fethabkg) }}</q-item-label>
                  <q-item-label caption>FETHAB por KG</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.iagrokg">
                <q-item-section avatar>
                  <q-icon name="scale" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(tributacao.iagrokg) }}</q-item-label>
                  <q-item-label caption>IAGRO por KG</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.funruralpercentual">
                <q-item-section avatar>
                  <q-icon name="agriculture" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{
                    formataPercentual(tributacao.funruralpercentual)
                  }}</q-item-label>
                  <q-item-label caption>FUNRURAL %</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="tributacao.senarpercentual">
                <q-item-section avatar>
                  <q-icon name="agriculture" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataPercentual(tributacao.senarpercentual) }}</q-item-label>
                  <q-item-label caption>SENAR %</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Observações -->
        <div v-if="tributacao.observacoesnf" class="col-12">
          <q-card flat bordered>
            <q-item-label header>Observações NF</q-item-label>
            <q-card-section class="q-pt-none" style="white-space: pre-line">{{
              tributacao.observacoesnf
            }}</q-card-section>
          </q-card>
        </div>
      </div>
    </div>
  </q-page>
</template>
