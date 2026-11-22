<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useNfeTerceiroStore } from '../stores/nfeTerceiroStore'
import nfeTerceiroService from '../services/nfeTerceiroService'
import api from '../services/api'
import { abrirXml } from '@components/abrirXml'
import MgInputData from '@components/MgInputData.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import {
  formataCnpjCpf,
  formataTimestamp,
  formataData,
  formataNumero,
  formataChave,
  formataTimestampIso,
} from '@components/formatters'
import { agora, hoje, somaDias } from '@components/utils/datas'

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const nfeTerceiroStore = useNfeTerceiroStore()

const pessoasUrl = process.env.PESSOAS_URL

const tab = ref('geral')
const loadingAction = ref(false)
const barrasInput = ref('')
const tipoProdutoSelecionado = ref(null)
const icmsStData = ref(null)
const loadingIcmsSt = ref(false)
const showEntradaDialog = ref(false)
const entradaModel = ref(null)

const tipoProdutoOptions = [
  { label: 'Uso e Consumo', value: 7 },
  { label: 'Imobilizado', value: 8 },
  { label: 'Outros Insumos', value: 10 },
]

const nfe = computed(() => nfeTerceiroStore.currentNfeTerceiro)
const loading = computed(() => nfeTerceiroStore.loading.nfeTerceiro)
const itens = computed(() => nfeTerceiroStore.itens)
const duplicatas = computed(() => nfeTerceiroStore.duplicatas)
const pagamentos = computed(() => nfeTerceiroStore.pagamentos)
const todosConferidos = computed(
  () => itens.value.length > 0 && itens.value.every((i) => i.conferencia),
)
const itensConferidos = computed(() => itens.value.filter((i) => i.conferencia).length)

const manifestacaoLabel = (indmanifestacao) => {
  switch (indmanifestacao) {
    case 210200:
      return { label: 'Operacao Realizada', color: 'green', icon: 'check_circle' }
    case 210210:
      return { label: 'Ciencia da Operacao', color: 'orange', icon: 'info' }
    case 210220:
      return { label: 'Desconhecida', color: 'red', icon: 'help' }
    case 210240:
      return { label: 'Nao Realizada', color: 'red', icon: 'cancel' }
    default:
      return { label: 'Sem Manifestacao', color: 'grey', icon: 'remove_circle_outline' }
  }
}

const situacaoLabel = (indsituacao) => {
  switch (indsituacao) {
    case 1:
      return 'Autorizada'
    case 2:
      return 'Denegada'
    case 3:
      return 'Cancelada'
    default:
      return '-'
  }
}

const manifestacaoOptions = [
  { label: 'Ciencia da Operacao', value: 210210 },
  { label: 'Operacao Realizada', value: 210200 },
  { label: 'Desconhecida', value: 210220 },
  { label: 'Nao Realizada', value: 210240 },
]

const manifestacaoDescricao = {
  210210: 'Ciência do destinatário sobre a operação destinada ao seu CNPJ.',
  210200: 'Confirma que a operação foi efetivamente realizada (entrega do material).',
  210220: 'Declara desconhecimento da operação — NFe emitida indevidamente contra seu CNPJ.',
  210240: 'Declara que a operação não ocorreu (ex.: devolução, NFe errada). Requer justificativa.',
}

const handleManifestacao = (indmanifestacao) => {
  if (indmanifestacao === 210240) {
    $q.dialog({
      title: 'Justificativa',
      message: 'Informe a justificativa (minimo 15 caracteres):',
      prompt: {
        model: '',
        type: 'text',
      },
      cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
      ok: { label: 'Enviar', color: 'primary', flat: true },
    }).onOk((justificativa) => {
      enviarManifestacao(indmanifestacao, justificativa)
    })
  } else {
    $q.dialog({
      title: 'Confirmar Manifestacao',
      message: `Enviar "${manifestacaoOptions.find((o) => o.value === indmanifestacao)?.label}" a SEFAZ? Esta acao nao pode ser desfeita.`,
      cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
      ok: { label: 'Confirmar', color: 'primary', flat: true },
    }).onOk(() => {
      enviarManifestacao(indmanifestacao, null)
    })
  }
}

const enviarManifestacao = async (indmanifestacao, justificativa) => {
  loadingAction.value = true
  try {
    const data = { indmanifestacao }
    if (justificativa) {
      data.justificativa = justificativa
    }
    await nfeTerceiroStore.manifestacao(nfe.value.codnfeterceiro, data)
    $q.notify({ type: 'positive', message: 'Manifestacao enviada' })
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao manifestar',
      caption: error.response?.data?.message || error.message,
    })
  } finally {
    loadingAction.value = false
  }
}

const handleDownload = async () => {
  $q.dialog({
    title: 'Download NFe',
    message: 'Efetuar o download da NFe na SEFAZ?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Download', color: 'primary', flat: true },
  }).onOk(async () => {
    loadingAction.value = true
    try {
      await nfeTerceiroStore.downloadNfe(nfe.value.codnfeterceiro)
      $q.notify({ type: 'positive', message: 'Download efetuado' })
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao efetuar download',
        caption: error.response?.data?.message || error.message,
      })
    } finally {
      loadingAction.value = false
    }
  })
}

const handleRevisao = () => {
  $q.dialog({
    title: 'Confirmar',
    message: nfe.value.revisao ? 'Desmarcar revisao?' : 'Marcar como revisada?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await nfeTerceiroStore.toggleRevisao(nfe.value.codnfeterceiro)
      $q.notify({ type: 'positive', message: 'Revisao atualizada' })
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao alterar revisao',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

const handleConferencia = () => {
  $q.dialog({
    title: 'Confirmar',
    message: nfe.value.conferencia ? 'Desmarcar conferencia?' : 'Marcar como conferida?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await nfeTerceiroStore.toggleConferencia(nfe.value.codnfeterceiro)
      $q.notify({ type: 'positive', message: 'Conferencia atualizada' })
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao alterar conferencia',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

const handleImportar = async () => {
  try {
    const validacao = await nfeTerceiroStore.validarImportacao(nfe.value.codnfeterceiro)
    if (!validacao.podeImportar) {
      $q.dialog({
        title: 'Nao pode importar',
        message: validacao.erros.join('<br>'),
        html: true,
        ok: { label: 'OK', flat: true },
      })
      return
    }
  } catch (error) {
    $q.notify({ type: 'negative', message: 'Erro ao validar', caption: error.message })
    return
  }

  $q.dialog({
    title: 'Importar NFe de Terceiro',
    message: 'Importar esta NFe para o sistema? Sera criada Nota Fiscal, Negocio e Titulos.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Importar', color: 'primary', flat: true },
  }).onOk(async () => {
    loadingAction.value = true
    try {
      await nfeTerceiroStore.importar(nfe.value.codnfeterceiro)
      $q.notify({ type: 'positive', message: 'NFe importada com sucesso' })
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao importar',
        caption: error.response?.data?.message || error.message,
      })
    } finally {
      loadingAction.value = false
    }
  })
}

const handleCarregarIcmsSt = async () => {
  loadingIcmsSt.value = true
  try {
    icmsStData.value = await nfeTerceiroService.icmsst(nfe.value.codnfeterceiro)
  } catch (error) {
    $q.notify({ type: 'negative', message: 'Erro ao carregar ICMS-ST', caption: error.message })
  } finally {
    loadingIcmsSt.value = false
  }
}

const handleGerarGuiaSt = () => {
  const defaultValor = icmsStData.value?.totais?.diferenca || 0
  const defaultVencimento = somaDias(hoje(), 7)

  $q.dialog({
    title: 'Gerar Guia ST',
    message: 'Informe o valor e vencimento:',
    prompt: { model: String(defaultValor.toFixed(2)), type: 'number', label: 'Valor' },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Gerar', color: 'primary', flat: true },
  }).onOk(async (valor) => {
    $q.dialog({
      title: 'Vencimento',
      prompt: { model: defaultVencimento, type: 'date', label: 'Data de Vencimento' },
      cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
      ok: { label: 'Confirmar', color: 'primary', flat: true },
    }).onOk(async (vencimento) => {
      loadingAction.value = true
      try {
        await nfeTerceiroService.gerarGuiaSt(nfe.value.codnfeterceiro, {
          valor: parseFloat(valor),
          vencimento,
        })
        $q.notify({ type: 'positive', message: 'Guia ST gerada com sucesso' })
        await handleCarregarIcmsSt()
      } catch (error) {
        $q.notify({
          type: 'negative',
          message: 'Erro ao gerar Guia ST',
          caption: error.response?.data?.message || error.message,
        })
      } finally {
        loadingAction.value = false
      }
    })
  })
}

const handleOpenXml = () =>
  abrirXml(
    api,
    `/v1/nfe-terceiro/${nfe.value.codnfeterceiro}/xml`,
    {},
    {
      titulo: `XML da NFe #${nfe.value.codnfeterceiro}`,
      nomeArquivo: `nfe-terceiro-${nfe.value.codnfeterceiro}.xml`,
      erroFallback: 'Erro ao abrir XML',
    },
  )

const handleOpenDanfe = () => {
  window.open(nfeTerceiroService.danfe(nfe.value.codnfeterceiro), '_blank')
}

const handleOpenGuiaStPdf = (codtitulonfeterceiro) => {
  window.open(
    nfeTerceiroService.guiaStPdfUrl(nfe.value.codnfeterceiro, codtitulonfeterceiro),
    '_blank',
  )
}

// ==================== OPERAÇÕES SOBRE ITENS ====================

const handleBuscarItem = async () => {
  const barras = barrasInput.value?.trim()
  if (!barras) {
    $q.notify({ type: 'warning', message: 'Preencha o codigo de barras ou referencia' })
    return
  }
  try {
    const items = await nfeTerceiroStore.buscarItem(nfe.value.codnfeterceiro, barras)
    barrasInput.value = ''
    if (items.length === 0) {
      $q.notify({ type: 'negative', message: `Nao localizei "${barras}"` })
    } else if (items.length === 1) {
      $q.notify({ type: 'positive', message: `Item encontrado: ${items[0].xprod}` })
    } else {
      $q.notify({ type: 'info', message: `${items.length} itens encontrados` })
    }
  } catch (error) {
    $q.notify({ type: 'negative', message: 'Erro ao buscar item', caption: error.message })
  }
}

const handleConferenciaItem = async (item) => {
  try {
    await nfeTerceiroStore.toggleConferenciaItem(nfe.value.codnfeterceiro, item.codnfeterceiroitem)
    $q.notify({ type: 'positive', message: 'Conferencia do item atualizada' })
  } catch (error) {
    $q.notify({ type: 'negative', message: 'Erro ao alterar conferencia', caption: error.message })
  }
}

const handleDividirItem = (item) => {
  $q.dialog({
    title: 'Dividir Item',
    message: `Dividir "${item.xprod}" em quantas partes?`,
    options: {
      model: 2,
      items: [
        { label: '2 partes (55/45)', value: 2 },
        { label: '3 partes (39/33/28)', value: 3 },
        { label: '4 partes (30/27/23/20)', value: 4 },
        { label: '5 partes', value: 5 },
        { label: '6 partes', value: 6 },
        { label: '10 partes', value: 10 },
      ],
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Dividir', color: 'primary', flat: true },
  }).onOk(async (parcelas) => {
    try {
      await nfeTerceiroStore.dividirItem(
        nfe.value.codnfeterceiro,
        item.codnfeterceiroitem,
        parcelas,
      )
      $q.notify({ type: 'positive', message: `Item dividido em ${parcelas} partes` })
    } catch (error) {
      $q.notify({ type: 'negative', message: 'Erro ao dividir item', caption: error.message })
    }
  })
}

const handleMarcarTipoProduto = async () => {
  if (!tipoProdutoSelecionado.value) {
    $q.notify({ type: 'warning', message: 'Selecione o tipo de produto' })
    return
  }
  $q.dialog({
    title: 'Confirmar',
    message: 'Marcar todos os itens com o tipo selecionado?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await nfeTerceiroStore.marcarTipoProduto(
        nfe.value.codnfeterceiro,
        tipoProdutoSelecionado.value,
      )
      $q.notify({ type: 'positive', message: 'Itens marcados' })
    } catch (error) {
      $q.notify({ type: 'negative', message: 'Erro ao marcar itens', caption: error.message })
    }
  })
}

const handleInformarEntrada = () => {
  entradaModel.value = nfe.value.entrada
    ? formataTimestampIso(nfe.value.entrada).slice(0, 16)
    : null
  showEntradaDialog.value = true
}

const preencherAgora = () => {
  entradaModel.value = agora(false)
}

const salvarEntrada = async () => {
  loadingAction.value = true
  try {
    await nfeTerceiroStore.updateNfeTerceiro(nfe.value.codnfeterceiro, {
      entrada: entradaModel.value,
    })
    showEntradaDialog.value = false
    $q.notify({ type: 'positive', message: 'Entrada atualizada' })
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao atualizar entrada',
      caption: error.response?.data?.message || error.message,
    })
  } finally {
    loadingAction.value = false
  }
}

const handleConferirTodos = () => {
  const desmarcando = todosConferidos.value
  $q.dialog({
    title: 'Confirmar',
    message: desmarcando
      ? 'Desmarcar todos os itens como conferidos?'
      : 'Marcar todos os itens como conferidos?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await nfeTerceiroStore.conferirTodos(nfe.value.codnfeterceiro)
      $q.notify({
        type: 'positive',
        message: desmarcando ? 'Conferência desmarcada' : 'Todos os itens conferidos',
      })
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao alterar conferência',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

onMounted(async () => {
  try {
    await nfeTerceiroStore.fetchNfeTerceiro(route.params.codnfeterceiro)
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao carregar NFe de terceiro',
      caption: error.response?.data?.message || error.message,
    })
    router.push({ name: 'nfe-terceiro' })
  }
})
</script>

<template>
  <q-page>
    <!-- Loading -->
    <div v-if="loading && !nfe" class="row justify-center q-py-xl">
      <q-spinner color="primary" size="3em" />
    </div>

    <div v-else-if="nfe" class="q-pa-md" style="max-width: 1086px; margin: auto">
      <!-- Cabeçalho: situação, título e resumo; ações da nota à direita -->
      <div class="row items-center q-mb-md">
        <div class="col-12 col-sm row items-center no-wrap">
          <q-avatar
            icon="move_to_inbox"
            :color="nfe.codnotafiscal ? 'green' : 'orange'"
            text-color="white"
          />
          <div class="col q-ml-md overflow-hidden">
            <div class="text-h5 ellipsis">NFe {{ nfe.numero }} - Série {{ nfe.serie }}</div>
            <div class="text-caption text-grey-7 ellipsis">
              {{ nfe.pessoa?.fantasia || nfe.emitente }}
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
          <MgInfoCriacao :registro="nfe" />

          <!-- Manifestacao -->
          <q-btn-dropdown
            flat
            dense
            :color="manifestacaoLabel(nfe.indmanifestacao).color"
            :icon="manifestacaoLabel(nfe.indmanifestacao).icon"
            :loading="loadingAction"
          >
            <q-tooltip>Manifestação: {{ manifestacaoLabel(nfe.indmanifestacao).label }}</q-tooltip>
            <q-list>
              <q-item
                v-for="opt in manifestacaoOptions"
                :key="opt.value"
                clickable
                v-close-popup
                @click="handleManifestacao(opt.value)"
              >
                <q-item-section>
                  <q-item-label>{{ opt.label }}</q-item-label>
                  <q-item-label caption class="text-grey-7">
                    {{ manifestacaoDescricao[opt.value] }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-btn-dropdown>

          <!-- Revisao -->
          <q-btn
            flat
            dense
            round
            size="sm"
            icon="rate_review"
            :color="nfe.revisao ? 'green' : 'grey-7'"
            @click="handleRevisao"
          >
            <q-tooltip>{{ nfe.revisao ? 'Revisada' : 'Marcar como revisada' }}</q-tooltip>
          </q-btn>

          <!-- Conferencia -->
          <q-btn
            flat
            dense
            round
            size="sm"
            icon="task_alt"
            :color="nfe.conferencia ? 'green' : 'grey-7'"
            @click="handleConferencia"
          >
            <q-tooltip>{{ nfe.conferencia ? 'Conferida' : 'Marcar como conferida' }}</q-tooltip>
          </q-btn>
        </div>
      </div>

      <!-- Resumo -->
      <div class="row q-col-gutter-md q-mb-md">
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Situação</div>
            <div class="q-my-xs">
              <q-badge
                v-if="nfe.codnotafiscal"
                color="green"
                class="text-subtitle2"
                :label="`Importada (NF #${nfe.codnotafiscal})`"
              />
              <q-badge v-else color="orange" class="text-subtitle2" label="Pendente Importação" />
            </div>
            <div class="text-caption text-grey-7">
              {{ manifestacaoLabel(nfe.indmanifestacao).label }}
            </div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Emissão</div>
            <div class="text-h6 text-grey-8">{{ formataData(nfe.emissao) }}</div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Itens</div>
            <div class="text-h6 text-grey-8">{{ itens.length }}</div>
            <div class="text-caption text-grey-7">{{ itensConferidos }} conferido(s)</div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Valor Total</div>
            <div class="text-h6 text-primary text-weight-bold">
              R$ {{ formataNumero(nfe.valortotal) }}
            </div>
            <div class="text-caption text-grey-7">
              Produtos R$ {{ formataNumero(nfe.valorprodutos || 0) }}
            </div>
          </q-card>
        </div>
      </div>

      <div class="row q-col-gutter-md q-mb-md">
        <!-- Dados da Nota -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Dados da Nota</q-item-label>
            <q-list>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="tag" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.serie }} / {{ nfe.numero }}</q-item-label>
                  <q-item-label caption>Série / Número</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.natureza">
                <q-item-section avatar>
                  <q-icon name="swap_horiz" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.natureza }}</q-item-label>
                  <q-item-label caption>Natureza</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.naturezaOperacao">
                <q-item-section avatar>
                  <q-icon name="swap_horiz" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.naturezaOperacao.naturezaoperacao }}</q-item-label>
                  <q-item-label caption>Nossa Natureza</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.filial?.filial">
                <q-item-section avatar>
                  <q-icon name="store" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.filial.filial }}</q-item-label>
                  <q-item-label caption>Filial Destino</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="schedule" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{
                    nfe.entrada ? formataTimestamp(nfe.entrada, 4, true) : '-'
                  }}</q-item-label>
                  <q-item-label caption>Entrada</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    icon="edit_calendar"
                    color="grey-7"
                    @click="handleInformarEntrada"
                  >
                    <q-tooltip>Informar data/hora de recebimento</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Emitente -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Emitente</q-item-label>
            <q-list>
              <q-item>
                <q-item-section avatar>
                  <q-icon :name="nfe.pessoa?.fisica ? 'person' : 'business'" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-h6">
                    <a
                      v-if="nfe.pessoa?.codpessoa"
                      :href="`${pessoasUrl}/pessoa/${nfe.pessoa.codpessoa}`"
                      target="_blank"
                      class="text-primary"
                      style="text-decoration: none"
                      >{{ nfe.pessoa?.fantasia || '-' }}</a
                    >
                    <template v-else>{{ nfe.emitente || '-' }}</template>
                  </q-item-label>
                  <q-item-label v-if="nfe.pessoa?.codpessoa" caption>{{
                    nfe.pessoa?.pessoa || nfe.emitente
                  }}</q-item-label>
                  <q-item-label caption>
                    {{ formataCnpjCpf(nfe.pessoa?.cnpj || nfe.cnpj, nfe.pessoa?.fisica) }}
                    <template v-if="nfe.pessoa?.ie || nfe.ie">
                      · IE {{ nfe.pessoa?.ie || nfe.ie }}</template
                    >
                  </q-item-label>
                  <q-item-label v-if="nfe.pessoa?.email || nfe.pessoa?.telefone1" caption>
                    {{ nfe.pessoa.email }}
                    <template v-if="nfe.pessoa.telefone1"> · {{ nfe.pessoa.telefone1 }}</template>
                  </q-item-label>
                  <q-item-label v-if="nfe.pessoa?.endereco" caption>
                    {{ nfe.pessoa.endereco }}, {{ nfe.pessoa.numero }}
                    <template v-if="nfe.pessoa.bairro"> · {{ nfe.pessoa.bairro }}</template>
                  </q-item-label>
                  <q-item-label v-if="nfe.pessoa?.cidade" caption>
                    {{ nfe.pessoa.cidade }} / {{ nfe.pessoa.uf }}
                    <template v-if="nfe.pessoa.cep"> · CEP {{ nfe.pessoa.cep }}</template>
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- NFe: as ações da SEFAZ ficam no título do card -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header class="row items-center no-wrap">
              NFe
              <q-space />
              <div class="row items-center no-wrap">
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="cloud_download"
                  @click="handleDownload"
                >
                  <q-tooltip>Download NFe</q-tooltip>
                </q-btn>
                <q-btn flat dense round size="sm" color="grey-7" icon="code" @click="handleOpenXml">
                  <q-tooltip>XML</q-tooltip>
                </q-btn>
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="picture_as_pdf"
                  @click="handleOpenDanfe"
                >
                  <q-tooltip>DANFE</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="!nfe.codnotafiscal"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="check_circle"
                  :loading="loadingAction"
                  @click="handleImportar"
                >
                  <q-tooltip>Importar</q-tooltip>
                </q-btn>
              </div>
            </q-item-label>
            <q-list>
              <q-item v-if="nfe.nfechave">
                <q-item-section avatar>
                  <q-icon name="key" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label style="font-family: monospace">{{
                    formataChave(nfe.nfechave)
                  }}</q-item-label>
                  <q-item-label caption>Chave</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Totais -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Totais</q-item-label>
            <q-list>
              <q-item v-if="nfe.valorprodutos">
                <q-item-section avatar>
                  <q-icon name="inventory_2" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(nfe.valorprodutos) }}</q-item-label>
                  <q-item-label caption>Produtos</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.valorfrete">
                <q-item-section avatar>
                  <q-icon name="local_shipping" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(nfe.valorfrete) }}</q-item-label>
                  <q-item-label caption>Frete</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.valordesconto">
                <q-item-section avatar>
                  <q-icon name="remove_circle_outline" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(nfe.valordesconto) }}</q-item-label>
                  <q-item-label caption>Desconto</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.valoroutras + nfe.valorseguro">
                <q-item-section avatar>
                  <q-icon name="add_circle_outline" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >R$ {{ formataNumero(nfe.valoroutras + nfe.valorseguro) }}</q-item-label
                  >
                  <q-item-label caption>Outras / Seguro</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.icmsvalor">
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(nfe.icmsvalor) }}</q-item-label>
                  <q-item-label caption>ICMS</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.icmsstvalor">
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(nfe.icmsstvalor) }}</q-item-label>
                  <q-item-label caption>ICMS ST</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.ipivalor">
                <q-item-section avatar>
                  <q-icon name="factory" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(nfe.ipivalor) }}</q-item-label>
                  <q-item-label caption>IPI</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
      </div>

      <!-- Tabs: Itens / Duplicatas / Pagamentos / Detalhes -->
      <q-card flat bordered>
        <q-tabs v-model="tab" align="left" active-color="primary" indicator-color="primary">
          <q-tab name="geral" label="Itens" :badge="itens.length || undefined" />
          <q-tab name="duplicatas" label="Duplicatas" :badge="duplicatas.length || undefined" />
          <q-tab name="pagamentos" label="Pagamentos" :badge="pagamentos.length || undefined" />
          <q-tab name="icmsst" label="ICMS ST" @click="!icmsStData && handleCarregarIcmsSt()" />
          <q-tab name="detalhes" label="Detalhes" />
        </q-tabs>

        <q-separator />

        <q-tab-panels v-model="tab" animated>
          <!-- Itens -->
          <q-tab-panel name="geral">
            <!-- Toolbar: Busca + Marcar tipo -->
            <div class="row q-gutter-sm q-mb-md items-center justify-end">
              <form @submit.prevent="handleBuscarItem">
                <MgInput
                  v-model="barrasInput"
                  label="Barras / Referencia"
                  outlined
                  :bottom-slots="false"
                  style="width: 200px"
                >
                  <template v-slot:prepend>
                    <q-icon name="qr_code_scanner" />
                  </template>
                </MgInput>
              </form>
              <MgSelect
                v-model="tipoProdutoSelecionado"
                :options="tipoProdutoOptions"
                label="Tipo Produto"
                stack-label
                outlined
                clearable
                emit-value
                map-options
                :bottom-slots="false"
                style="width: 160px"
              />
              <q-btn
                flat
                dense
                round
                size="sm"
                icon="check"
                color="grey-7"
                @click="handleMarcarTipoProduto"
              >
                <q-tooltip>Marcar todos itens</q-tooltip>
              </q-btn>
              <q-separator vertical class="gt-xs" />
              <q-btn
                flat
                dense
                round
                size="sm"
                :icon="todosConferidos ? 'task_alt' : 'radio_button_unchecked'"
                :color="todosConferidos ? 'green' : 'grey-7'"
                @click="handleConferirTodos"
              >
                <q-tooltip>
                  {{ todosConferidos ? 'Desmarcar todos' : 'Marcar todos como conferidos' }}
                </q-tooltip>
              </q-btn>
            </div>

            <q-list separator v-if="itens.length > 0">
              <q-item
                v-for="item in itens"
                :key="item.codnfeterceiroitem"
                clickable
                :class="item.conferencia ? 'bg-green-1' : ''"
                :to="{
                  name: 'nfe-terceiro-item-view',
                  params: {
                    codnfeterceiro: nfe.codnfeterceiro,
                    codnfeterceiroitem: item.codnfeterceiroitem,
                  },
                }"
              >
                <q-item-section top>
                  <q-item-label lines="1">
                    <span class="text-weight-medium">{{ item.xprod }}</span>
                    <q-badge v-if="item.conferencia" color="green" class="q-ml-sm">
                      Conferido
                    </q-badge>
                    <q-badge v-if="!item.codprodutobarra" color="red" class="q-ml-sm">
                      Sem Produto
                    </q-badge>
                  </q-item-label>
                  <q-item-label caption>
                    EAN: {{ item.cean || '-' }} | Cod: {{ item.cprod }} | NCM: {{ item.ncm }} |
                    CFOP: {{ item.cfop }}
                  </q-item-label>
                  <q-item-label caption v-if="item.produtoBarra">
                    <q-badge color="blue" class="q-mr-xs">
                      {{ item.produtoBarra.produto?.produto }}
                    </q-badge>
                    <span class="text-grey-7">{{ item.produtoBarra.variacao?.variacao }}</span>
                  </q-item-label>
                  <q-item-label caption v-if="item.complemento">
                    Complemento: R$ {{ formataNumero(item.complemento) }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side top>
                  <q-item-label>{{ formataNumero(item.qcom, 4) }} {{ item.ucom }}</q-item-label>
                  <q-item-label class="text-weight-bold">
                    R$ {{ formataNumero(item.vprod) }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side top>
                  <div class="row items-center no-wrap">
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      :icon="item.conferencia ? 'check_circle' : 'radio_button_unchecked'"
                      :color="item.conferencia ? 'green' : 'grey-7'"
                      @click.stop.prevent="handleConferenciaItem(item)"
                    >
                      <q-tooltip>
                        {{ item.conferencia ? 'Desmarcar conferencia' : 'Marcar conferido' }}
                      </q-tooltip>
                    </q-btn>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      icon="call_split"
                      color="grey-7"
                      @click.stop.prevent="handleDividirItem(item)"
                    >
                      <q-tooltip>Dividir item</q-tooltip>
                    </q-btn>
                  </div>
                </q-item-section>
              </q-item>
            </q-list>
            <div v-else class="text-center text-grey-6 q-pa-lg">Nenhum item</div>
          </q-tab-panel>

          <!-- Duplicatas -->
          <q-tab-panel name="duplicatas">
            <q-list separator v-if="duplicatas.length > 0">
              <q-item v-for="dup in duplicatas" :key="dup.codnfeterceiroduplicata">
                <q-item-section>
                  <q-item-label>Parcela {{ dup.ndup }}</q-item-label>
                  <q-item-label caption>Vencimento: {{ formataData(dup.dvenc) }}</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label class="text-weight-bold">
                    R$ {{ formataNumero(dup.vdup) }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
            <div v-else class="text-center text-grey-6 q-pa-lg">Nenhuma duplicata</div>
          </q-tab-panel>

          <!-- Pagamentos -->
          <q-tab-panel name="pagamentos">
            <q-list separator v-if="pagamentos.length > 0">
              <q-item v-for="pag in pagamentos" :key="pag.codnfeterceiropagamento">
                <q-item-section>
                  <q-item-label>Forma {{ pag.tpag }}</q-item-label>
                  <q-item-label caption>Indicador: {{ pag.indpag }}</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label class="text-weight-bold">
                    R$ {{ formataNumero(pag.vpag) }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
            <div v-else class="text-center text-grey-6 q-pa-lg">Nenhum pagamento</div>
          </q-tab-panel>

          <!-- ICMS ST -->
          <q-tab-panel name="icmsst">
            <div v-if="loadingIcmsSt" class="row justify-center q-pa-lg">
              <q-spinner color="primary" size="2em" />
            </div>
            <template v-else-if="icmsStData">
              <!-- Tabela de itens -->
              <q-markup-table flat bordered dense separator="cell" class="q-mb-md">
                <thead>
                  <tr>
                    <th>Produto</th>
                    <th>NCM Nota</th>
                    <th>NCM Produto</th>
                    <th>CEST</th>
                    <th class="text-right">MVA %</th>
                    <th class="text-right">Valor</th>
                    <th class="text-right">Reducao</th>
                    <th class="text-right">ICMS</th>
                    <th class="text-right">ST Nota</th>
                    <th class="text-right">ST Calc.</th>
                    <th class="text-right">Diferenca</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in icmsStData.itens" :key="item.codnfeterceiroitem">
                    <td>{{ item.xprod }}</td>
                    <td>{{ item.ncmnota }}</td>
                    <td>{{ item.ncmproduto }}</td>
                    <td :class="item.cestnota !== item.cestproduto ? 'text-red' : ''">
                      {{ item.cestproduto || item.cestnota }}
                    </td>
                    <td class="text-right">
                      {{ item.mva ? ((item.mva - 1) * 100).toFixed(2) : '-' }}
                    </td>
                    <td class="text-right">{{ formataNumero(item.valor) }}</td>
                    <td class="text-right">
                      {{ item.reducao !== 1 ? (item.reducao * 100).toFixed(2) + '%' : '-' }}
                    </td>
                    <td class="text-right">{{ formataNumero(item.vicms) }}</td>
                    <td class="text-right">{{ formataNumero(item.vicmsst) }}</td>
                    <td class="text-right">{{ formataNumero(item.vicmsstcalculado) }}</td>
                    <td
                      class="text-right"
                      :class="item.diferenca > 0.01 ? 'text-red text-weight-bold' : ''"
                    >
                      {{ formataNumero(item.diferenca) }}
                    </td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr class="text-weight-bold">
                    <td colspan="8" class="text-right">Totais:</td>
                    <td class="text-right">{{ formataNumero(icmsStData.totais.vicmsst) }}</td>
                    <td class="text-right">
                      {{ formataNumero(icmsStData.totais.vicmsstcalculado) }}
                    </td>
                    <td
                      class="text-right"
                      :class="icmsStData.totais.diferenca > 0.01 ? 'text-red' : ''"
                    >
                      {{ formataNumero(icmsStData.totais.diferenca) }}
                    </td>
                  </tr>
                </tfoot>
              </q-markup-table>

              <!-- Guias ST geradas -->
              <div v-if="icmsStData.guias?.length > 0" class="q-mb-md">
                <div class="text-subtitle2 q-mb-sm">Guias ST Geradas</div>
                <q-list separator bordered>
                  <q-item v-for="guia in icmsStData.guias" :key="guia.codtitulo">
                    <q-item-section>
                      <q-item-label>{{ guia.numero }}</q-item-label>
                      <q-item-label caption>
                        Vencimento: {{ formataData(guia.vencimento) }}
                      </q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <q-item-label class="text-weight-bold">
                        R$ {{ formataNumero(Math.abs(guia.valor)) }}
                      </q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        icon="picture_as_pdf"
                        color="grey-7"
                        @click="handleOpenGuiaStPdf(guia.codtitulonfeterceiro)"
                      >
                        <q-tooltip>Ver PDF</q-tooltip>
                      </q-btn>
                    </q-item-section>
                  </q-item>
                </q-list>
              </div>

              <!-- Botao gerar guia -->
              <q-btn
                v-if="icmsStData.totais.diferenca > 0.01"
                color="primary"
                icon="receipt_long"
                label="Gerar Guia ST"
                :loading="loadingAction"
                @click="handleGerarGuiaSt"
              />
            </template>
            <div v-else class="text-center text-grey-6 q-pa-lg">
              Clique para carregar dados de ICMS ST
            </div>
          </q-tab-panel>

          <!-- Detalhes -->
          <q-tab-panel name="detalhes" class="q-pa-none">
            <q-list class="row">
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="tag" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>#{{ nfe.codnfeterceiro }}</q-item-label>
                  <q-item-label caption>Codigo</q-item-label>
                </q-item-section>
              </q-item>
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="flag" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ situacaoLabel(nfe.indsituacao) }}</q-item-label>
                  <q-item-label caption>Situacao</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.nfedataautorizacao" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="verified" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{
                    formataTimestamp(nfe.nfedataautorizacao, 4, true)
                  }}</q-item-label>
                  <q-item-label caption>Autorizacao</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.nsu" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="numbers" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.nsu }}</q-item-label>
                  <q-item-label caption>NSU</q-item-label>
                </q-item-section>
              </q-item>
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="visibility_off" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.ignorada ? 'Sim' : 'Nao' }}</q-item-label>
                  <q-item-label caption>Ignorada</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.codnotafiscal" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="description" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.codnotafiscal }}</q-item-label>
                  <q-item-label caption>Nota Fiscal</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.codnegocio" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="point_of_sale" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.codnegocio }}</q-item-label>
                  <q-item-label caption>Negocio</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.justificativa" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="notes" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nfe.justificativa }}</q-item-label>
                  <q-item-label caption>Justificativa</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.informacoes" class="col-12">
                <q-item-section avatar>
                  <q-icon name="notes" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label style="white-space: pre-line">{{ nfe.informacoes }}</q-item-label>
                  <q-item-label caption>Informacoes Complementares</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nfe.observacoes" class="col-12">
                <q-item-section avatar>
                  <q-icon name="notes" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label style="white-space: pre-line">{{ nfe.observacoes }}</q-item-label>
                  <q-item-label caption>Observacoes</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-tab-panel>
        </q-tab-panels>
      </q-card>

      <!-- Dialog: Informar Entrada -->
      <q-dialog v-model="showEntradaDialog">
        <q-card style="min-width: 360px">
          <q-item-label header class="text-h6">Data/Hora de Recebimento</q-item-label>

          <q-separator inset />

          <q-card-section>
            <MgInputData
              v-model="entradaModel"
              label="Entrada"
              type="timestamp"
              :seconds="false"
              clearable
            />
            <div class="q-mt-sm">
              <q-btn
                flat
                dense
                icon="schedule"
                label="Agora"
                color="primary"
                @click="preencherAgora"
              />
            </div>
          </q-card-section>

          <q-separator inset />

          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn
              flat
              color="primary"
              label="Salvar"
              :loading="loadingAction"
              @click="salvarEntrada"
            />
          </q-card-actions>
        </q-card>
      </q-dialog>
    </div>
  </q-page>
</template>
