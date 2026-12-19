<script setup>
import MgInput from '@components/MgInput.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { useNfeTerceiroStore } from '../stores/nfeTerceiroStore'
import MgSelectProdutoBarra from '@components/MgSelectProdutoBarra.vue'
import MgInputValor from '@components/MgInputValor.vue'
import {
  formataNumero,
  formataNumeroInteligente,
  formataData,
  formataTimestamp,
} from '@components/formatters'
import { conformidades, corConformidade } from 'src/utils/nfeTerceiroItemConformidade'

const route = useRoute()
const $q = useQuasar()
const nfeTerceiroStore = useNfeTerceiroStore()

const mglaraUrl = process.env.MGLARA_URL || ''

const codnfeterceiro = computed(() => Number(route.params.codnfeterceiro))
const codnfeterceiroitem = computed(() => Number(route.params.codnfeterceiroitem))

const nfe = computed(() => nfeTerceiroStore.currentNfeTerceiro)
const item = computed(() => {
  if (!nfe.value?.itens) return null
  return nfe.value.itens.find((i) => i.codnfeterceiroitem === codnfeterceiroitem.value)
})
const produto = computed(() => item.value?.produtoBarra?.produto || null)
const variacao = computed(() => item.value?.produtoBarra?.variacao || null)

const analise = computed(() => nfeTerceiroStore.analiseItens[codnfeterceiroitem.value] || null)
const loadingAnalise = computed(
  () => !!nfeTerceiroStore.loadingAnaliseItens[codnfeterceiroitem.value],
)

const conf = computed(() => conformidades(item.value || {}, analise.value?.codtributacao))

const loading = ref(false)

const origemDescricao = (orig) => {
  const map = {
    0: 'Nacional, exceto as indicadas nos códigos 3, 4, 5 e 8',
    1: 'Estrangeira - Importação direta',
    2: 'Estrangeira - Adquirida no mercado interno',
    3: 'Nacional, mercadoria ou bem com Conteúdo de Importação superior a 40%',
    4: 'Nacional, cuja produção tenha sido feita em conformidade com os PPB',
    5: 'Nacional, mercadoria ou bem com Conteúdo de Importação inferior ou igual a 40%',
    6: 'Estrangeira - Importação direta, sem similar nacional',
    7: 'Estrangeira - Adquirida no mercado interno, sem similar nacional',
    8: 'Nacional, mercadoria ou bem com Conteúdo de Importação superior a 70%',
  }
  return map[orig] || '-'
}

const abcBadge = (p) => {
  if (!p?.abc) return null
  const map = {
    A: { color: 'green', label: 'A' },
    B: { color: 'orange', label: 'B' },
    C: { color: 'blue', label: 'C' },
  }
  return map[p.abc] || { color: 'grey', label: String(p.abc) }
}

const statusEmbalagemClasses = (status) => {
  switch (status) {
    case 'success':
      return 'bg-green-1'
    case 'warning':
      return 'bg-orange-1'
    case 'error':
      return 'bg-red-1'
    default:
      return ''
  }
}

const statusEmbalagemText = (status) => {
  switch (status) {
    case 'success':
      return 'text-green-8'
    case 'warning':
      return 'text-orange-8'
    case 'error':
      return 'text-red'
    default:
      return ''
  }
}

const ehBarrasInterna = (b) => String(b || '').startsWith('234')

// Tabela de custo: cada item { label, total, unitario, suffix?, destaque? }
const linhasCusto = computed(() => {
  if (!item.value) return []
  const a = analise.value
  const i = item.value
  const q = a?.quantidade || 0
  const linhas = []
  const add = (label, total, dividir = true, extra = {}) => {
    if (total === undefined || total === null) return
    if (Number(total) === 0) return
    linhas.push({
      label,
      total,
      unitario: dividir && q > 0 ? total / q : null,
      ...extra,
    })
  }
  add('Custo Produto', Number(i.vprod) || 0)
  add('IPI', Number(i.ipivipi) || 0)
  if (a) {
    add('ICMS ST', Number(a.vicmsstutilizado) || 0)
    add('ICMS Garantido', Number(a.vicmsgarantido) || 0)
  } else {
    add('ICMS ST', Number(i.vicmsst) || 0)
  }
  add('Complemento', Number(i.complemento) || 0)
  add('Desconto', -(Number(i.vdesc) || 0))
  add('Frete', Number(i.vfrete) || 0)
  add('Seguro', Number(i.vseg) || 0)
  add('Outro', Number(i.voutro) || 0)
  if (a && !a.vicmsstutilizado) {
    add('Crédito ICMS', -(Number(a.vicmscredito) || 0))
  }
  if (a?.vcusto !== null && a?.vcusto !== undefined) {
    linhas.push({
      label: 'Custo Final',
      total: a.vcusto,
      unitario: a.vcustounitario,
      destaque: true,
    })
  }
  return linhas
})

// Fórmula da quantidade calculada: "672,000 (56,000 CX × 12,000)"
const quantidadeCalculadaTexto = computed(() => {
  const a = analise.value
  if (!a || !a.quantidade) return null
  const base = formataNumero(a.quantidade, 3)
  const emb = a.embalagemBase
  const qcom = item.value?.qcom
  if (!emb || !qcom) return base
  return `${base} (${formataNumero(qcom, 3)} ${emb.sigla || ''} × ${formataNumero(emb.quantidade, 3)})`
})

// Linha "ICMS Venda" com sufixo (alíquota @ redução)
const linhaIcmsVenda = computed(() => {
  const a = analise.value
  if (!a || !a.vicmsvenda) return null
  const aliquota = formataNumero(a.picmsvenda || 0, 2)
  const reducao = formataNumero((a.picmsbasereducao || 0) * 100, 2)
  return {
    total: a.vicmsvenda,
    unitario: a.quantidade > 0 ? a.vicmsvenda / a.quantidade : null,
    suffix: `(${aliquota}% @ ${reducao}%)`,
  }
})

// Linhas de venda por embalagem (não-base)
const vendasPorEmbalagem = computed(() => {
  const a = analise.value
  if (!a?.vendas?.length) return []
  return a.vendas.filter(
    (v) => v.codprodutoembalagem !== null && v.codprodutoembalagem !== undefined,
  )
})

const showDetalhes = ref(false)
const formDetalhes = ref({})

const abrirDetalhes = () => {
  formDetalhes.value = {
    codprodutobarra: item.value.codprodutobarra,
    margem: item.value.margem,
    complemento: item.value.complemento,
    observacoes: item.value.observacoes,
  }
  showDetalhes.value = true
}

const salvarDetalhes = async () => {
  try {
    await nfeTerceiroStore.updateItem(
      codnfeterceiro.value,
      codnfeterceiroitem.value,
      formDetalhes.value,
    )
    showDetalhes.value = false
    $q.notify({ type: 'positive', message: 'Item atualizado' })
    await carregarAnalise()
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao atualizar item',
      caption: error.response?.data?.message || error.message,
    })
  }
}

const handleConferencia = () => {
  $q.dialog({
    title: 'Confirmar',
    message: item.value?.conferencia ? 'Desmarcar conferência?' : 'Marcar como conferido?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await nfeTerceiroStore.toggleConferenciaItem(codnfeterceiro.value, codnfeterceiroitem.value)
      $q.notify({ type: 'positive', message: 'Conferência atualizada' })
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao alterar conferência',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

const conferenciaTooltip = computed(() => {
  if (!item.value?.conferencia) return 'Marcar como conferido'
  const usuario = item.value.usuarioConferencia?.usuario
  const quando = formataTimestamp(item.value.conferencia, 4, true)
  return usuario ? `Conferido por ${usuario} em ${quando}` : `Conferido em ${quando}`
})

const carregarAnalise = async () => {
  if (!codnfeterceiro.value || !codnfeterceiroitem.value) return
  try {
    await nfeTerceiroStore.fetchAnaliseItem(codnfeterceiro.value, codnfeterceiroitem.value, {
      force: true,
    })
  } catch (error) {
    if (error?.response?.status !== 404) {
      console.error('Falha ao carregar análise do item', error)
    }
  }
}

onMounted(async () => {
  if (!nfe.value || nfe.value.codnfeterceiro !== codnfeterceiro.value) {
    loading.value = true
    try {
      await nfeTerceiroStore.fetchNfeTerceiro(codnfeterceiro.value)
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao carregar NFe',
        caption: error.response?.data?.message || error.message,
      })
    } finally {
      loading.value = false
    }
  }
  await carregarAnalise()
})

watch(codnfeterceiroitem, () => carregarAnalise())
</script>

<template>
  <q-page>
    <div v-if="loading" class="row justify-center q-py-xl">
      <q-spinner color="primary" size="3em" />
    </div>

    <div v-else-if="!item" class="row justify-center q-py-xl">
      <div class="text-h6 text-grey-7">Item não encontrado</div>
    </div>

    <div v-else class="q-pa-md" style="max-width: 1086px; margin: auto">
      <!-- Cabeçalho: número do item, descrição da NF e produto; ações à direita -->
      <div class="row items-center q-mb-md">
        <div class="col-12 col-sm row items-center no-wrap">
          <q-avatar :color="item.conferencia ? 'green' : 'grey-6'" text-color="white">
            {{ item.nitem }}
          </q-avatar>
          <div class="col q-ml-md overflow-hidden">
            <div class="text-h5 ellipsis">{{ item.xprod }}</div>
            <div v-if="produto" class="text-caption text-grey-7 ellipsis">
              <a
                v-if="produto.codproduto"
                :href="`${mglaraUrl}produto/${produto.codproduto}`"
                target="_blank"
                class="text-primary"
                style="text-decoration: none"
                >{{ produto.produto }}</a
              >
              <span v-if="variacao?.variacao"> | {{ variacao.variacao }}</span>
              <q-badge
                v-if="abcBadge(produto)"
                :color="abcBadge(produto).color"
                :label="abcBadge(produto).label"
                class="q-ml-xs"
              >
                <q-tooltip>Classificação ABC</q-tooltip>
              </q-badge>
              <q-badge v-if="produto.inativo" color="red" class="q-ml-xs">
                Inativo desde {{ formataData(produto.inativo) }}
              </q-badge>
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
          <q-btn
            flat
            dense
            round
            size="sm"
            icon="task_alt"
            :color="item.conferencia ? 'green' : 'grey-7'"
            @click="handleConferencia"
          >
            <q-tooltip>{{ conferenciaTooltip }}</q-tooltip>
          </q-btn>
          <q-btn flat dense round size="sm" icon="edit_note" color="grey-7" @click="abrirDetalhes">
            <q-tooltip>Informar Detalhes</q-tooltip>
          </q-btn>
        </div>
      </div>

      <!-- Resumo -->
      <div class="row q-col-gutter-md q-mb-md">
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Conferência</div>
            <div class="q-my-xs">
              <q-badge
                :color="item.conferencia ? 'green' : 'grey-6'"
                :label="item.conferencia ? 'Conferido' : 'Não conferido'"
                class="text-subtitle2"
              />
            </div>
            <div v-if="item.conferencia" class="text-caption text-grey-7">
              {{ formataTimestamp(item.conferencia, 4, true) }}
            </div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Quantidade</div>
            <div class="text-h6 text-grey-8">
              {{ formataNumeroInteligente(item.qcom, 3) }} {{ item.ucom }}
            </div>
            <div class="text-caption text-grey-7">
              Tributável {{ formataNumeroInteligente(item.qtrib, 3) }} {{ item.utrib }}
            </div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Preço</div>
            <div class="text-h6 text-grey-8">R$ {{ formataNumeroInteligente(item.vuncom, 6) }}</div>
            <div class="text-caption text-grey-7">
              Tributável R$ {{ formataNumeroInteligente(item.vuntrib, 6) }}
            </div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Total</div>
            <div class="text-h6 text-primary text-weight-bold">
              R$ {{ formataNumero(item.vprod) }}
            </div>
          </q-card>
        </div>
      </div>

      <!-- Banner: infadprod -->
      <q-banner
        v-if="item.infadprod"
        rounded
        dense
        class="bg-grey-3 text-grey-9 q-mb-md"
        icon="info"
      >
        {{ item.infadprod }}
      </q-banner>

      <!-- Linha 1: Embalagens + Custo + Conformidade -->
      <div class="row q-col-gutter-md q-mb-md">
        <!-- Card: Embalagens -->
        <div class="col-12 col-md-5">
          <q-card flat bordered class="full-height">
            <q-item-label header class="row items-center no-wrap">
              Embalagens
              <q-spinner v-if="loadingAnalise" color="primary" size="1em" class="q-ml-sm" />
            </q-item-label>
            <q-card-section v-if="!analise && !loadingAnalise" class="text-center text-grey-6">
              Sem produto vinculado para calcular sugestão
            </q-card-section>
            <q-markup-table v-else-if="analise?.vendas?.length" dense flat>
              <thead>
                <tr>
                  <th class="text-right">Qtde</th>
                  <th class="text-left">UM</th>
                  <th class="text-left">Barras</th>
                  <th class="text-right">Venda</th>
                  <th class="text-right">Sugestão</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(v, idx) in analise.vendas"
                  :key="idx"
                  :class="statusEmbalagemClasses(v.status)"
                >
                  <td class="text-right text-weight-medium">
                    {{ v.qtd_convertida !== null ? formataNumero(v.qtd_convertida, 2) : '-' }}
                  </td>
                  <td>
                    {{ v.sigla || '-' }}
                    <span v-if="v.quantidade_emb > 1" class="text-weight-bold">
                      C/{{ formataNumero(v.quantidade_emb, 0) }}
                    </span>
                  </td>
                  <td>
                    <template
                      v-for="b in (variacao?.produtoBarras || []).filter(
                        (pb) => pb.codprodutoembalagem === v.codprodutoembalagem,
                      )"
                      :key="b.codprodutobarra"
                    >
                      <span
                        :class="
                          ehBarrasInterna(b.barras)
                            ? 'text-red text-weight-bold'
                            : 'text-green-8 text-weight-medium'
                        "
                        style="font-family: monospace; display: block"
                      >
                        {{ b.barras }}
                      </span>
                    </template>
                  </td>
                  <td
                    class="text-right"
                    :class="`text-weight-bold ${statusEmbalagemText(v.status)}`"
                  >
                    {{ formataNumero(v.preco_atual) }}
                  </td>
                  <td class="text-right text-grey-8">
                    {{ v.sugestao !== null ? formataNumero(v.sugestao) : '-' }}
                  </td>
                </tr>
              </tbody>
            </q-markup-table>
            <q-card-section v-else class="text-center text-grey-6">
              {{
                analise?.vcusto !== null && analise?.vcusto !== undefined
                  ? 'Margem zerada — informe margem em "Informar Detalhes"'
                  : 'Sem dados de venda'
              }}
            </q-card-section>
          </q-card>
        </div>

        <!-- Card: Custo -->
        <div class="col-12 col-md-4">
          <q-card flat bordered class="full-height">
            <q-item-label header>Custo</q-item-label>
            <q-list dense separator>
              <q-item v-for="(l, idx) in linhasCusto" :key="idx">
                <q-item-section>
                  <q-item-label :class="l.destaque ? 'text-weight-bold' : ''">
                    {{ l.label }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label :class="l.destaque ? 'text-weight-bold text-primary' : ''">
                    R$ {{ formataNumero(l.total) }}
                    <span v-if="l.unitario !== null" class="text-grey-7 text-caption q-ml-xs">
                      ({{ formataNumero(l.unitario) }})
                    </span>
                  </q-item-label>
                </q-item-section>
              </q-item>

              <!-- Quantidade Calculada com fórmula de conversão -->
              <q-item v-if="quantidadeCalculadaTexto">
                <q-item-section>
                  <q-item-label>Quantidade Calculada</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label class="text-grey-9">{{ quantidadeCalculadaTexto }}</q-item-label>
                </q-item-section>
              </q-item>

              <!-- ICMS Venda com alíquota e redução -->
              <q-item v-if="linhaIcmsVenda">
                <q-item-section>
                  <q-item-label>ICMS Venda</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label>
                    R$ {{ formataNumero(linhaIcmsVenda.total) }}
                    <span
                      v-if="linhaIcmsVenda.unitario !== null"
                      class="text-grey-7 text-caption q-ml-xs"
                    >
                      ({{ formataNumero(linhaIcmsVenda.unitario) }})
                    </span>
                    <span class="text-grey-7 text-caption q-ml-xs">
                      {{ linhaIcmsVenda.suffix }}
                    </span>
                  </q-item-label>
                </q-item-section>
              </q-item>

              <q-item v-if="analise && (Number(item.margem) || 0) > 0">
                <q-item-section>
                  <q-item-label>Margem</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label>{{ formataNumero(item.margem, 2) }}%</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="analise?.vsugestaovenda">
                <q-item-section>
                  <q-item-label class="text-weight-bold">Sugestão Venda</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label class="text-weight-bold text-primary">
                    R$ {{ formataNumero(analise.vsugestaovenda) }}
                  </q-item-label>
                </q-item-section>
              </q-item>

              <!-- Sugestão + Venda por embalagem -->
              <template v-for="v in vendasPorEmbalagem" :key="`emb-${v.codprodutoembalagem}`">
                <q-item>
                  <q-item-section>
                    <q-item-label class="text-grey-7">Sugestão</q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label class="text-grey-8">
                      R$ {{ formataNumero(v.sugestao) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section>
                    <q-item-label>
                      {{ v.sigla }}
                      <span v-if="v.quantidade_emb > 1" class="text-weight-bold">
                        C/{{ formataNumero(v.quantidade_emb, 0) }}
                      </span>
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label :class="`text-weight-bold ${statusEmbalagemText(v.status)}`">
                      R$ {{ formataNumero(v.preco_atual) }}
                      <span v-if="v.quantidade_emb > 0" class="text-grey-7 text-caption q-ml-xs">
                        ({{ formataNumero(v.preco_atual / v.quantidade_emb) }})
                      </span>
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </template>
            </q-list>
            <q-card-section v-if="!linhasCusto.length" class="text-center text-grey-6">
              Sem custos calculados
            </q-card-section>
          </q-card>
        </div>

        <!-- Card: Conformidade -->
        <div class="col-12 col-md-3">
          <q-card flat bordered class="full-height">
            <q-item-label header>NF × Cadastro</q-item-label>
            <q-list dense separator>
              <q-item v-for="(c, key) in conf" :key="key">
                <q-item-section avatar>
                  <q-icon
                    :name="c.ok === true ? 'check_circle' : c.ok === false ? 'cancel' : 'remove'"
                    :class="corConformidade(c)"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-caption">
                    {{
                      {
                        ncm: 'NCM',
                        cest: 'CEST',
                        origem: 'Origem',
                        cean: 'EAN',
                        ceantrib: 'EAN Trib',
                        cst: 'Tributação',
                      }[key]
                    }}
                  </q-item-label>
                  <q-item-label caption class="text-grey-7 ellipsis">
                    {{ c.motivo }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
      </div>

      <!-- Linha 2: Dados da Nota + Impostos -->
      <div class="row q-col-gutter-md">
        <!-- Card: Dados da Nota -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Dados da Nota</q-item-label>
            <q-list class="row">
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="tag" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ item.codnfeterceiroitem }}</q-item-label>
                  <q-item-label caption>#</q-item-label>
                </q-item-section>
              </q-item>
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="format_list_numbered" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ item.nitem }}</q-item-label>
                  <q-item-label caption>Item</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.cprod" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="bookmark" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ item.cprod }}</q-item-label>
                  <q-item-label caption>Referência</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.cfop" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="swap_horiz" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ item.cfop }}</q-item-label>
                  <q-item-label caption>CFOP</q-item-label>
                </q-item-section>
              </q-item>
              <q-item class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="gavel" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label :class="corConformidade(conf.cst)">
                    {{ item.cst }}{{ item.csosn }}
                    <q-tooltip v-if="produto?.tributacao?.tributacao">
                      Cadastro: {{ produto.tributacao.tributacao }}
                    </q-tooltip>
                  </q-item-label>
                  <q-item-label caption>CST/CSOSN</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.ncm" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="category" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label :class="corConformidade(conf.ncm)">
                    {{ item.ncm }}
                    <q-tooltip v-if="produto?.ncm?.ncm">Cadastro: {{ produto.ncm.ncm }}</q-tooltip>
                  </q-item-label>
                  <q-item-label caption>NCM</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.cest" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="label" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label :class="corConformidade(conf.cest)">
                    {{ item.cest }}
                    <q-tooltip v-if="produto?.cest?.cest">
                      Cadastro: {{ produto.cest.cest }}
                    </q-tooltip>
                  </q-item-label>
                  <q-item-label caption>CEST</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.cean" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="qr_code" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label :class="corConformidade(conf.cean)" style="font-family: monospace">
                    {{ item.cean }}
                  </q-item-label>
                  <q-item-label caption>EAN</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.ceantrib && item.ceantrib !== item.cean" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="qr_code" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    :class="corConformidade(conf.ceantrib)"
                    style="font-family: monospace"
                  >
                    {{ item.ceantrib }}
                  </q-item-label>
                  <q-item-label caption>EAN Trib</q-item-label>
                </q-item-section>
              </q-item>
              <q-item class="col-12">
                <q-item-section avatar>
                  <q-icon name="public" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label :class="corConformidade(conf.origem)">
                    {{ item.orig }} - {{ origemDescricao(item.orig) }}
                  </q-item-label>
                  <q-item-label caption>Origem</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Card: Impostos -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item-label header>Impostos</q-item-label>
            <q-list class="row">
              <q-item v-if="item.vbc > 0 || item.vicms > 0" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.vicms) }}</q-item-label>
                  <q-item-label caption>
                    {{ formataNumero(item.picms, 2) }}% de R$ {{ formataNumero(item.vbc) }} (ICMS)
                  </q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.vbcst > 0 || item.vicmsst > 0" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.vicmsst) }}</q-item-label>
                  <q-item-label caption>
                    {{ formataNumero(item.picmsst, 2) }}% de R$
                    {{ formataNumero(item.vbcst) }} (ICMS ST)
                  </q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.ipivbc > 0 || item.ipivipi > 0" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="factory" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.ipivipi) }}</q-item-label>
                  <q-item-label caption>
                    {{ formataNumero(item.ipipipi, 2) }}% de R$
                    {{ formataNumero(item.ipivbc) }} (IPI)
                  </q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.pisvbc > 0 || item.pisvpis > 0" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="receipt" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.pisvpis) }}</q-item-label>
                  <q-item-label caption>
                    {{ formataNumero(item.pisppis, 2) }}% de R$
                    {{ formataNumero(item.pisvbc) }} (PIS)
                  </q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.cofinsvbc > 0 || item.cofinsvcofins > 0" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="receipt" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.cofinsvcofins) }}</q-item-label>
                  <q-item-label caption>
                    {{ formataNumero(item.cofinspcofins, 2) }}% de R$
                    {{ formataNumero(item.cofinsvbc) }} (COFINS)
                  </q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.vfrete" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="local_shipping" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.vfrete) }}</q-item-label>
                  <q-item-label caption>Frete</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.vseg" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="shield" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.vseg) }}</q-item-label>
                  <q-item-label caption>Seguro</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.vdesc" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="remove_circle_outline" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.vdesc) }}</q-item-label>
                  <q-item-label caption>Desconto</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.voutro" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="add_circle_outline" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.voutro) }}</q-item-label>
                  <q-item-label caption>Outras</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.complemento" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="add_circle_outline" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>R$ {{ formataNumero(item.complemento) }}</q-item-label>
                  <q-item-label caption>Complemento</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="item.margem" class="col-12 col-sm-6">
                <q-item-section avatar>
                  <q-icon name="percent" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(item.margem, 2) }}%</q-item-label>
                  <q-item-label caption>Margem</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
      </div>

      <!-- Dialog: Informar Detalhes -->
      <q-dialog v-model="showDetalhes">
        <q-card flat class="column no-wrap" style="width: 900px; max-width: 95vw">
          <q-form class="col column no-wrap" @submit.prevent="salvarDetalhes">
            <q-item-label header class="text-h6">Informar Detalhes</q-item-label>

            <q-separator inset />

            <div class="col scroll">
              <q-card-section class="q-pb-none">
                <MgSelectProdutoBarra
                  v-model="formDetalhes.codprodutobarra"
                  label="Produto"
                  clearable
                  :bottom-slots="false"
                />
                <div class="text-caption text-grey-7 q-mt-xs" v-if="item.xprod">
                  Descrição na NFe: {{ item.xprod }}
                </div>
              </q-card-section>

              <q-card-section class="q-py-none">
                <div class="row q-col-gutter-sm">
                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">EAN</div>
                    <div class="text-body2">{{ item.cean || '-' }}</div>
                  </div>
                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">Referência</div>
                    <div class="text-body2">{{ item.cprod }}</div>
                  </div>
                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">Total</div>
                    <div class="text-body2">R$ {{ formataNumero(item.vprod) }}</div>
                  </div>

                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">EAN Trib</div>
                    <div class="text-body2">{{ item.ceantrib || '-' }}</div>
                  </div>
                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">NCM</div>
                    <div class="text-body2">{{ item.ncm }}</div>
                  </div>
                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">IPI Valor</div>
                    <div class="text-body2">R$ {{ formataNumero(item.ipivipi) }}</div>
                  </div>

                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">Quantidade / UM</div>
                    <div class="text-body2">{{ formataNumero(item.qcom, 2) }} {{ item.ucom }}</div>
                  </div>
                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">CEST</div>
                    <div class="text-body2">{{ item.cest || '-' }}</div>
                  </div>
                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">ICMS ST Valor</div>
                    <div class="text-body2">R$ {{ formataNumero(item.vicmsst) }}</div>
                  </div>

                  <div class="col-6 col-sm-4">
                    <div class="text-caption text-grey-7">Preço</div>
                    <div class="text-body2">{{ formataNumero(item.vuncom, 2) }}</div>
                  </div>
                </div>
              </q-card-section>

              <q-separator class="q-my-md" />

              <q-card-section class="q-py-none">
                <div class="row q-col-gutter-md items-start">
                  <div class="col-4">
                    <MgInputValor v-model="formDetalhes.margem" label="Margem %" dense />
                  </div>
                  <div class="col-4">
                    <MgInputValor v-model="formDetalhes.complemento" label="Outros Custos" dense />
                  </div>
                  <div class="col-4">
                    <div class="text-caption text-grey-7">Total Custo</div>
                    <div class="text-subtitle1 text-weight-bold">
                      R$
                      {{
                        analise?.vcusto !== null && analise?.vcusto !== undefined
                          ? formataNumero(
                              analise.vcusto -
                                (Number(item.complemento) || 0) +
                                (Number(formDetalhes.complemento) || 0),
                            )
                          : formataNumero(
                              (item.vprod || 0) +
                                (item.ipivipi || 0) +
                                (item.vicmsst || 0) +
                                (formDetalhes.complemento || 0),
                            )
                      }}
                    </div>
                  </div>
                </div>
              </q-card-section>

              <q-card-section class="q-pt-md">
                <MgInput
                  v-model="formDetalhes.observacoes"
                  label="Observações"
                  outlined
                  dense
                  maxlength="500"
                />
              </q-card-section>
            </div>

            <q-separator inset />

            <q-card-actions align="right">
              <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
              <q-btn flat type="submit" color="primary" label="Salvar" />
            </q-card-actions>
          </q-form>
        </q-card>
      </q-dialog>
    </div>
  </q-page>
</template>
