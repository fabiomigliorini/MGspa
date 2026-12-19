<script setup>
import { computed, onMounted, ref } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute } from 'vue-router'
import { useNotaFiscalStore } from '../stores/notaFiscalStore'
import { useControleStore } from '../stores/controle'
import { useSelectFilialStore } from 'stores/selects/filial'
import { useAuth } from 'src/composables/useAuth'
import { getStatusColor, getStatusIcon, getModeloLabel } from '../constants/notaFiscal'
import { formataTimestamp, formataNumero, formataNumeroNota } from '@components/formatters'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgNotaFiscalAcoes from '@components/MgNotaFiscalAcoes.vue'
import api from '../services/api'

const $q = useQuasar()
const route = useRoute()
const notaFiscalStore = useNotaFiscalStore()
const controleStore = useControleStore()
const filialStore = useSelectFilialStore()
const { temPermissao } = useAuth()

// Permissão para FABs
const podeGerar = computed(() => temPermissao('Administrador') || temPermissao('Financeiro'))

// Dialogs
const showDialogNfce = ref(false)
const showDialogTransferencias = ref(false)
const selectedNegocios = ref([])
const selectedFiliais = ref([])
const transferenciasProgresso = ref({})
const transferenciasRodando = ref(false)

// State
const loading = computed(() => notaFiscalStore.pagination.loading)
const notas = computed(() => notaFiscalStore.notas)
const hasActiveFilters = computed(() => notaFiscalStore.hasActiveFilters)

// As acoes do MgNotaFiscalAcoes ja devolvem a nota atualizada no payload (o mesmo
// NotaFiscalDetailResource que o GET devolveria); refazer a requisicao so atrasava a linha
// virar verde depois de a NFC-e ja estar autorizada.
function onAcaoConcluida(acao, nota) {
  if (acao === 'excluir') {
    notaFiscalStore.removerNotaDaLista(nota?.codnotafiscal)
    return
  }
  notaFiscalStore.setCurrentNota(nota)
}

// Infinite scroll
const onLoad = async (index, done) => {
  try {
    await notaFiscalStore.fetchNotas()
    done(!notaFiscalStore.pagination.hasMore)
  } catch (error) {
    $q.notify({ type: 'negative', message: 'Erro ao carregar notas', caption: error.message })
    done(true)
  }
}

// ==================== RELATÓRIO PDF ====================

const relatorioUrl = ref(null)
const relatorioDialog = ref(false)
const loadingRelatorio = ref(false)

const abrirRelatorio = async () => {
  loadingRelatorio.value = true
  try {
    const url = await notaFiscalStore.getRelatorioUrl()
    relatorioUrl.value = url
    const ua = navigator.userAgent
    const isAndroidPhone = /Android/i.test(ua) && /Mobile/i.test(ua) && !/CrOS/i.test(ua)
    if (isAndroidPhone) {
      window.open(url, '_blank')
    } else {
      relatorioDialog.value = true
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      icon: 'error',
      message: 'Erro ao gerar relatório',
      caption: error?.response?.data?.message || error?.message,
    })
  } finally {
    loadingRelatorio.value = false
  }
}

// ==================== DIALOG NFC-e FALTANTES ====================

const abrirDialogNfce = async () => {
  showDialogNfce.value = true
  controleStore.resultadoNfce = null
  selectedNegocios.value = []
  try {
    await controleStore.fetchNegociosSemNfce()
    selectedNegocios.value = controleStore.negociosSemNfce.map((n) => n.codnegocio)
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: error.response?.data?.message || 'Erro ao buscar negócios',
    })
  }
}

const toggleSelecionarTodosNegocios = () => {
  if (selectedNegocios.value.length === controleStore.negociosSemNfce.length) {
    selectedNegocios.value = []
  } else {
    selectedNegocios.value = controleStore.negociosSemNfce.map((n) => n.codnegocio)
  }
}

const gerarNfceFaltantes = async () => {
  if (selectedNegocios.value.length === 0) {
    $q.notify({ type: 'warning', message: 'Selecione ao menos um negócio' })
    return
  }
  try {
    const resultado = await controleStore.gerarNfceFaltantes(selectedNegocios.value)
    const qtdSucesso = resultado.sucesso?.length || 0
    const qtdErro = resultado.erro?.length || 0
    $q.notify({
      color: qtdErro > 0 ? 'orange-5' : 'green-5',
      icon: qtdErro > 0 ? 'warning' : 'done',
      message: `${qtdSucesso} NFC-e gerada(s)${qtdErro > 0 ? `, ${qtdErro} erro(s)` : ''}`,
    })
  } catch (error) {
    $q.notify({ type: 'negative', message: error.response?.data?.message || 'Erro ao gerar NFC-e' })
  }
}

// ==================== DIALOG TRANSFERÊNCIAS ====================

const abrirDialogTransferencias = async () => {
  showDialogTransferencias.value = true
  transferenciasProgresso.value = {}
  transferenciasRodando.value = false
  try {
    await filialStore.loadAll()
    selectedFiliais.value = filialStore.filiais.map((f) => f.value)
  } catch (e) {
    $q.notify({
      type: 'negative',
      message: e.response?.data?.message || 'Erro ao carregar filiais',
    })
  }
}

const toggleSelecionarTodasFiliais = () => {
  if (selectedFiliais.value.length === filialStore.filiais.length) {
    selectedFiliais.value = []
  } else {
    selectedFiliais.value = filialStore.filiais.map((f) => f.value)
  }
}

// Conta notas no resultado aninhado { filial: { pessoa: { natureza: { itens, codnotafiscal } } } }
const contarNotasTransferencia = (gerados) => {
  let total = 0
  for (const filial of Object.values(gerados || {})) {
    for (const pessoa of Object.values(filial)) {
      total += Object.keys(pessoa).length
    }
  }
  return total
}

const gerarTransferencias = async () => {
  if (selectedFiliais.value.length === 0) {
    $q.notify({ type: 'warning', message: 'Selecione ao menos uma filial' })
    return
  }
  transferenciasRodando.value = true
  let totalFiliaisComErro = 0

  for (const codfilial of selectedFiliais.value) {
    transferenciasProgresso.value[codfilial] = {
      status: 'rodando',
      qtdNotas: 0,
      erros: [],
      expandido: false,
    }
    try {
      let totalNotas = 0
      const errosFilial = []
      let continuar = true

      // Loop para tratar o limite de 600 itens por chamada
      // Para quando uma chamada nao gerar nenhuma nota nova (so erros restantes)
      while (continuar) {
        const resultado = await controleStore.gerarTransferencias(codfilial)
        const qtdNotas = contarNotasTransferencia(resultado.gerados)
        totalNotas += qtdNotas
        if (resultado.erros?.length) {
          errosFilial.push(...resultado.erros)
        }
        transferenciasProgresso.value[codfilial] = {
          status: 'rodando',
          qtdNotas: totalNotas,
          erros: errosFilial,
          expandido: transferenciasProgresso.value[codfilial].expandido,
        }
        continuar = qtdNotas > 0
      }

      let status
      if (errosFilial.length > 0 && totalNotas > 0) {
        status = 'parcial'
      } else if (errosFilial.length > 0) {
        status = 'erro'
      } else if (totalNotas > 0) {
        status = 'concluido'
      } else {
        status = 'vazio'
      }

      transferenciasProgresso.value[codfilial] = {
        status,
        qtdNotas: totalNotas,
        erros: errosFilial,
        expandido: errosFilial.length > 0,
      }

      if (errosFilial.length > 0) {
        totalFiliaisComErro++
      }
    } catch (error) {
      totalFiliaisComErro++
      const mensagem = error.response?.data?.message || error.message
      transferenciasProgresso.value[codfilial] = {
        status: 'erro',
        qtdNotas: 0,
        erros: [{ mensagem }],
        expandido: true,
      }
      $q.notify({
        color: 'red-5',
        icon: 'error',
        message: `${getFilialLabel(codfilial)}: ${mensagem}`,
        timeout: 10000,
      })
    }
  }
  transferenciasRodando.value = false

  if (totalFiliaisComErro > 0) {
    $q.notify({
      color: 'orange-5',
      icon: 'warning',
      message: `Concluído com ${totalFiliaisComErro} filial(is) com erros. Verifique os detalhes.`,
    })
  } else {
    $q.notify({ color: 'green-5', icon: 'done', message: 'Transferências concluídas' })
  }
}

const getFilialLabel = (codfilial) => {
  const filial = filialStore.getByCode(codfilial)
  return filial ? filial.label : codfilial
}

// Inutilizacao de lacunas mora em /inutilizacao (InutilizacaoPage), que e a casa do assunto:
// la da para inutilizar faixa manualmente e ver o historico, alem de detectar lacunas.

// Lifecycle
onMounted(async () => {
  // Ler query params da URL — limpa filtros antigos e seta só o status
  // O watcher da drawer vai disparar fetchNotas automaticamente
  if (route.query.status) {
    notaFiscalStore.clearFilters()
    notaFiscalStore.setFilters({ status: route.query.status })
    window.history.replaceState({}, '', route.path)
  } else if (!notaFiscalStore.initialLoadDone) {
    // Sem query param e sem dados carregados — busca inicial
    try {
      await notaFiscalStore.fetchNotas(true)
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao carregar notas fiscais',
        caption: error.response?.data?.message || error.message,
      })
    }
  }
})
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <!-- Loading inicial -->
      <div v-if="loading && notas.length === 0" class="row justify-center q-py-xl">
        <q-spinner color="primary" size="3em" />
      </div>

      <!-- Vazio -->
      <MgEmptyState v-else-if="notas.length === 0" icon="description">
        Nenhuma nota fiscal encontrada.
        <div class="text-caption q-mt-xs">
          <template v-if="hasActiveFilters">Tente ajustar os filtros.</template>
          <template v-else>Clique em "Nova Nota" para criar sua primeira nota fiscal.</template>
        </div>
      </MgEmptyState>

      <!-- Lista de Notas -->
      <q-infinite-scroll v-else @load="onLoad" :offset="250">
        <q-card flat bordered>
          <q-list separator>
            <q-item
              dense
              hoverable
              v-for="nota in notas"
              :key="nota.codnotafiscal"
              clickable
              :to="'/nota/' + nota.codnotafiscal"
              class="q-py-xs"
            >
              <!-- items-center: os dois icones tem tamanhos diferentes, entao sem isso ficam
                   alinhados pela esquerda e o menor parece deslocado -->
              <q-item-section avatar style="min-width: 32px" class="items-center">
                <q-icon :name="getStatusIcon(nota.status)" :color="getStatusColor(nota.status)" />
                <!-- tpemis 9: emitida em contingencia off-line, ainda a transmitir -->
                <q-icon v-if="nota.tpemis == 9" name="cloud_off" color="orange" size="xs">
                  <q-tooltip>Emitida em contingência off-line</q-tooltip>
                </q-icon>
              </q-item-section>

              <q-item-section>
                <!--
                  items-start: data e valor ficam na altura da primeira linha (número/pessoa).
                  full-width: sem ela o navegador mede a altura com as colunas estreitas, o texto
                  quebra nessa medição e a linha fica mais alta que o conteúdo (68px em vez de 48).
                -->
                <div class="row items-start full-width">
                  <!-- Número, com a filial embaixo -->
                  <div class="q-px-sm col-6 col-md-4">
                    <div class="text-weight-medium text-caption ellipsis">
                      {{ getModeloLabel(nota.modelo) }} {{ formataNumeroNota(nota.numero) }} - S{{
                        nota.serie
                      }}
                    </div>
                    <div class="text-caption text-grey-7 ellipsis">
                      {{ nota.filial?.filial }}
                    </div>
                  </div>

                  <!-- Pessoa, com a natureza de operação embaixo -->
                  <div class="q-px-sm col-6 col-md-4">
                    <div class="text-weight-bold text-caption text-primary ellipsis">
                      {{ nota.pessoa?.fantasia || 'Sem pessoa' }}
                    </div>
                    <div class="text-caption text-grey-7 ellipsis">
                      {{ nota.naturezaOperacao?.naturezaoperacao }}
                    </div>
                  </div>

                  <!-- Data -->
                  <div class="q-px-sm col-6 col-md-2 text-caption text-grey-7 ellipsis">
                    {{ formataTimestamp(nota.saida, 4, true) }}
                  </div>

                  <!-- Valor -->
                  <div
                    class="q-px-sm col-6 col-md-2 text-weight-bold text-primary text-caption text-right ellipsis"
                  >
                    R$ {{ formataNumero(nota.valortotal) }}
                  </div>

                  <!-- Ações no tablet (sm): à direita, embaixo do valor. No celular (xs) não
                       aparecem: as ações ficam no detalhe da nota. O componente é um flex row,
                       então quem o empurra é o justify-end (text-right não tem efeito) -->
                  <div class="q-px-sm col-12 row justify-end sm" @click.stop>
                    <MgNotaFiscalAcoes
                      compact
                      :nota="nota"
                      :api="api"
                      @action-completed="onAcaoConcluida"
                    />
                  </div>
                </div>
              </q-item-section>

              <!--
                Ações. A largura precisa comportar o MAIOR conjunto que a barra mostra em modo
                compact: uma NFC-e de contingência em ERR tem Emitir + Consultar + DANFE +
                Inutilizar. Com 95px (que cabia 3) o quarto botão empurrava a linha e a listagem
                inteira ganhava scroll horizontal.
              -->
              <q-item-section side style="width: 140px" class="gt-sm">
                <MgNotaFiscalAcoes
                  compact
                  :nota="nota"
                  :api="api"
                  @action-completed="onAcaoConcluida"
                />
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>

        <template v-slot:loading>
          <div class="row justify-center q-my-md">
            <q-spinner-dots color="primary" size="40px" />
          </div>
        </template>
      </q-infinite-scroll>

      <!-- o respiro para os FABs não cobrirem o fim da lista -->
      <div class="q-py-xl" />
    </div>

    <!-- FABs -->
    <q-page-sticky position="bottom-right" :offset="[18, 18]">
      <div class="row q-gutter-sm items-end">
        <!-- Gerar NFC-e Faltantes -->
        <q-btn
          v-if="podeGerar"
          fab-mini
          icon="receipt_long"
          color="orange-7"
          @click="abrirDialogNfce"
        >
          <q-tooltip anchor="top middle" self="bottom middle">Gerar NFC-e Faltantes</q-tooltip>
        </q-btn>

        <!-- Gerar Transferências -->
        <q-btn
          v-if="podeGerar"
          fab-mini
          icon="swap_horiz"
          color="teal"
          @click="abrirDialogTransferencias"
        >
          <q-tooltip anchor="top middle" self="bottom middle">Gerar Transferências</q-tooltip>
        </q-btn>

        <!-- Imprimir Relatório -->
        <q-btn
          fab-mini
          icon="print"
          color="grey-7"
          :loading="loadingRelatorio"
          @click="abrirRelatorio"
        >
          <q-tooltip anchor="top middle" self="bottom middle">Imprimir Relatório</q-tooltip>
        </q-btn>

        <!-- Nova Nota -->
        <q-btn
          fab
          icon="add"
          color="primary"
          :to="{ name: 'nota-fiscal-create' }"
          :disable="loading"
        >
          <q-tooltip anchor="top middle" self="bottom middle">Nova Nota</q-tooltip>
        </q-btn>
      </div>
    </q-page-sticky>

    <!-- Dialog: Relatório PDF -->
    <q-dialog v-model="relatorioDialog">
      <q-card style="width: 1100px; max-width: 95vw; height: 90vh">
        <q-item-label header class="text-h6 row items-center no-wrap">
          Relatório de Notas Fiscais
          <q-space />
          <q-btn icon="close" flat round dense color="grey-7" v-close-popup />
        </q-item-label>

        <q-separator inset />
        <q-card-section class="q-pa-md" style="height: calc(100% - 65px)">
          <iframe :src="relatorioUrl" style="width: 100%; height: 100%; border: none" />
        </q-card-section>
      </q-card>
    </q-dialog>

    <!-- Dialog: Gerar NFC-e Faltantes -->
    <q-dialog v-model="showDialogNfce">
      <q-card flat class="column no-wrap" style="width: 600px; max-width: 90vw">
        <q-item-label header class="text-h6">Gerar NFC-e Faltantes</q-item-label>

        <q-separator inset />

        <q-card-section class="text-caption text-grey-7 q-pb-none"
          >Negócios fechados sem NFC-e (últimos 30 dias)</q-card-section
        >

        <q-card-section class="col scroll">
          <!-- Loading -->
          <div v-if="controleStore.loadingNegocios" class="text-center q-pa-lg">
            <q-spinner color="primary" size="2em" />
            <div class="text-caption q-mt-sm">Buscando negócios...</div>
          </div>

          <!-- Resultado da geração -->
          <div v-else-if="controleStore.resultadoNfce" class="q-pa-sm">
            <div v-if="controleStore.resultadoNfce.sucesso?.length" class="q-mb-md">
              <div class="text-positive text-weight-medium q-mb-xs">
                <q-icon name="check_circle" />
                {{ controleStore.resultadoNfce.sucesso.length }} NFC-e gerada(s)
              </div>
            </div>
            <div v-if="controleStore.resultadoNfce.erro?.length">
              <div class="text-negative text-weight-medium q-mb-xs">
                <q-icon name="error" />
                {{ controleStore.resultadoNfce.erro.length }} erro(s)
              </div>
              <div
                v-for="e in controleStore.resultadoNfce.erro"
                :key="e.codnegocio"
                class="text-caption"
              >
                Negócio {{ e.codnegocio }}: {{ e.mensagem }}
              </div>
            </div>
          </div>

          <!-- Lista de negócios -->
          <div v-else>
            <div
              v-if="controleStore.negociosSemNfce.length === 0"
              class="text-center text-grey-7 q-pa-lg"
            >
              Nenhum negócio pendente encontrado
            </div>
            <div v-else>
              <div class="row items-center justify-between q-mb-sm">
                <div class="text-caption text-grey-7">
                  {{ controleStore.negociosSemNfce.length }} negócio(s) encontrado(s)
                </div>
                <q-btn
                  flat
                  dense
                  size="sm"
                  :label="
                    selectedNegocios.length === controleStore.negociosSemNfce.length
                      ? 'Desmarcar todos'
                      : 'Selecionar todos'
                  "
                  @click="toggleSelecionarTodosNegocios"
                />
              </div>
              <q-list separator dense style="height: 50vh; overflow-y: auto">
                <q-item
                  v-for="neg in controleStore.negociosSemNfce"
                  :key="neg.codnegocio"
                  tag="label"
                >
                  <q-item-section avatar>
                    <q-checkbox v-model="selectedNegocios" :val="neg.codnegocio" dense />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ neg.filial }} - {{ neg.cliente }}</q-item-label>
                    <q-item-label caption>
                      #{{ neg.codnegocio }} | {{ formataTimestamp(neg.lancamento, 4, true) }} | R$
                      {{ formataNumero(neg.valortotal) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </div>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right">
          <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            v-if="!controleStore.resultadoNfce && controleStore.negociosSemNfce.length > 0"
            flat
            label="Gerar NFC-e"
            color="orange-7"
            :loading="controleStore.gerandoNfce"
            :disable="selectedNegocios.length === 0"
            @click="gerarNfceFaltantes"
          />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Dialog: Gerar Transferências -->
    <q-dialog v-model="showDialogTransferencias">
      <q-card flat style="width: 600px; max-width: 90vw">
        <q-item-label header class="text-h6">Gerar Transferências</q-item-label>

        <q-separator inset />

        <q-card-section class="text-caption text-grey-7 q-pb-none"
          >Notas de transferência entre filiais</q-card-section
        >

        <q-card-section>
          <div class="row items-center justify-between q-mb-sm">
            <div class="text-caption text-grey-7">Selecione as filiais</div>
            <q-btn
              flat
              dense
              size="sm"
              :label="
                selectedFiliais.length === filialStore.filiais.length
                  ? 'Desmarcar todas'
                  : 'Selecionar todas'
              "
              :disable="transferenciasRodando"
              @click="toggleSelecionarTodasFiliais"
            />
          </div>

          <q-list separator dense style="height: 50vh; overflow-y: auto">
            <template v-for="filial in filialStore.filiais" :key="filial.value">
              <q-item tag="label">
                <q-item-section avatar>
                  <q-checkbox
                    v-model="selectedFiliais"
                    :val="filial.value"
                    dense
                    :disable="transferenciasRodando"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ filial.label }}</q-item-label>
                </q-item-section>
                <q-item-section side v-if="transferenciasProgresso[filial.value]">
                  <!-- Rodando -->
                  <q-spinner
                    v-if="transferenciasProgresso[filial.value].status === 'rodando'"
                    color="primary"
                    size="1.2em"
                  />
                  <!-- Concluído -->
                  <q-badge
                    v-else-if="transferenciasProgresso[filial.value].status === 'concluido'"
                    color="positive"
                  >
                    {{ transferenciasProgresso[filial.value].qtdNotas }} nota(s)
                  </q-badge>
                  <!-- Parcial -->
                  <q-badge
                    v-else-if="transferenciasProgresso[filial.value].status === 'parcial'"
                    color="orange-7"
                  >
                    {{ transferenciasProgresso[filial.value].qtdNotas }} ok /
                    {{ transferenciasProgresso[filial.value].erros.length }} erro(s)
                  </q-badge>
                  <!-- Erro -->
                  <q-badge
                    v-else-if="transferenciasProgresso[filial.value].status === 'erro'"
                    color="negative"
                  >
                    {{ transferenciasProgresso[filial.value].erros.length }} erro(s)
                  </q-badge>
                </q-item-section>
                <q-item-section side v-if="transferenciasProgresso[filial.value]?.erros?.length">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    :icon="
                      transferenciasProgresso[filial.value].expandido
                        ? 'expand_less'
                        : 'expand_more'
                    "
                    @click.prevent.stop="
                      transferenciasProgresso[filial.value].expandido =
                        !transferenciasProgresso[filial.value].expandido
                    "
                  />
                </q-item-section>
              </q-item>
              <q-item
                v-if="
                  transferenciasProgresso[filial.value]?.expandido &&
                  transferenciasProgresso[filial.value]?.erros?.length
                "
                class="q-pl-xl bg-red-1"
              >
                <q-item-section>
                  <q-item-label
                    v-for="(err, idx) in transferenciasProgresso[filial.value].erros"
                    :key="idx"
                    class="text-caption text-red-8 q-py-xs"
                  >
                    {{ err.mensagem }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </template>
          </q-list>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right">
          <q-btn
            flat
            label="Fechar"
            color="grey-8"
            v-close-popup
            :disable="transferenciasRodando"
            tabindex="-1"
          />
          <q-btn
            flat
            label="Gerar Transferências"
            color="teal"
            :loading="transferenciasRodando"
            :disable="selectedFiliais.length === 0"
            @click="gerarTransferencias"
          />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>
