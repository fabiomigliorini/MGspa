<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import { notifySuccess, notifyError } from 'src/utils/notify'
import MgAutocomplete from 'src/components/MgAutocomplete.vue'
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MgInputValor from '@components/MgInputValor.vue'
import { formataData } from '@components/formatters'

const route = useRoute()
const $q = useQuasar()
const codproduto = computed(() => route.params.id)

const produto = ref(null)
const loading = ref(true)
const tab = ref('detalhes')

const formataMoeda = (v) =>
  (Number(v) || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
const formataNum = (v) => (Number(v) || 0).toLocaleString('pt-BR', { maximumFractionDigits: 3 })
const abcColor = (abc) => ({ A: 'green-6', B: 'amber-7', C: 'blue-6', D: 'red-6' })[abc] || 'grey-6'
const breadcrumb = (p) =>
  [p.secaoproduto, p.familiaproduto, p.grupoproduto, p.subgrupoproduto, p.marca]
    .filter(Boolean)
    .join(' › ')

async function carregar() {
  loading.value = true
  try {
    const { data } = await api.get(`v1/produto/${codproduto.value}`)
    produto.value = data.data || data
  } catch (e) {
    notifyError(e, 'Erro ao carregar produto')
  } finally {
    loading.value = false
  }
}

// ───────────────────────────── Variações ──────────────────────────────
const dlgVar = ref(false)
const savingVar = ref(false)
const varModel = ref({})
const varNovo = ref(true)

const abrirVarNovo = () => {
  varNovo.value = true
  varModel.value = { variacao: '', codmarca: null, referencia: '', optMarca: null }
  dlgVar.value = true
}
const abrirVarEditar = (v) => {
  varNovo.value = false
  varModel.value = {
    codprodutovariacao: v.codprodutovariacao,
    variacao: v.variacao || '',
    codmarca: v.codmarca,
    referencia: v.referencia || '',
    optMarca: v.codmarca ? { label: v.variacao, value: v.codmarca } : null,
  }
  dlgVar.value = true
}
const salvarVar = async () => {
  savingVar.value = true
  const payload = {
    variacao: varModel.value.variacao || null,
    codmarca: varModel.value.codmarca || null,
    referencia: varModel.value.referencia || null,
  }
  try {
    if (varNovo.value) {
      await api.post(`v1/produto/${codproduto.value}/variacao`, payload)
      notifySuccess('Variação criada')
    } else {
      await api.put(
        `v1/produto/${codproduto.value}/variacao/${varModel.value.codprodutovariacao}`,
        payload,
      )
      notifySuccess('Variação atualizada')
    }
    dlgVar.value = false
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao salvar variação')
  } finally {
    savingVar.value = false
  }
}
const excluirVar = (v) => {
  $q.dialog({
    title: 'Excluir variação',
    message: `Excluir "${v.variacao || 'Sem variação'}"?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await api.delete(`v1/produto/${codproduto.value}/variacao/${v.codprodutovariacao}`)
      notifySuccess('Variação excluída')
      await carregar()
    } catch (e) {
      notifyError(e, 'Erro ao excluir')
    }
  })
}
const toggleDescontinuar = async (v) => {
  try {
    if (v.descontinuado) {
      await api.delete(
        `v1/produto/${codproduto.value}/variacao/${v.codprodutovariacao}/descontinuar`,
      )
      notifySuccess('Variação reativada')
    } else {
      await api.post(`v1/produto/${codproduto.value}/variacao/${v.codprodutovariacao}/descontinuar`)
      notifySuccess('Variação descontinuada')
    }
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao alterar')
  }
}

// ─────────────────────────────── Barras ───────────────────────────────
const dlgBarra = ref(false)
const savingBarra = ref(false)
const barraModel = ref({})
const barraNovo = ref(true)

const abrirBarraNovo = (v) => {
  barraNovo.value = true
  barraModel.value = {
    codprodutovariacao: v.codprodutovariacao,
    codprodutoembalagem: null,
    barras: '',
    referencia: '',
  }
  dlgBarra.value = true
}
const abrirBarraEditar = (v, b) => {
  barraNovo.value = false
  barraModel.value = {
    codprodutobarra: b.codprodutobarra,
    codprodutovariacao: b.codprodutovariacao,
    codprodutoembalagem: b.codprodutoembalagem,
    barras: b.barras,
    referencia: b.referencia || '',
  }
  dlgBarra.value = true
}
const embOptions = computed(() =>
  (produto.value?.ProdutoEmbalagemS || []).map((e) => ({
    label: `C/${formataNum(e.quantidade)}`,
    value: e.codprodutoembalagem,
  })),
)
const salvarBarra = async () => {
  savingBarra.value = true
  const payload = {
    codprodutovariacao: barraModel.value.codprodutovariacao,
    codprodutoembalagem: barraModel.value.codprodutoembalagem || null,
    barras: barraModel.value.barras || null,
    referencia: barraModel.value.referencia || null,
  }
  try {
    if (barraNovo.value) {
      await api.post(`v1/produto/${codproduto.value}/barra`, payload)
      notifySuccess('Código de barras criado')
    } else {
      await api.put(
        `v1/produto/${codproduto.value}/barra/${barraModel.value.codprodutobarra}`,
        payload,
      )
      notifySuccess('Código de barras atualizado')
    }
    dlgBarra.value = false
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao salvar código de barras')
  } finally {
    savingBarra.value = false
  }
}
const excluirBarra = (b) => {
  $q.dialog({
    title: 'Excluir',
    message: `Excluir o código ${b.barras}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await api.delete(`v1/produto/${codproduto.value}/barra/${b.codprodutobarra}`)
      notifySuccess('Código excluído')
      await carregar()
    } catch (e) {
      notifyError(e, 'Erro ao excluir')
    }
  })
}

// ───────────────────────────── Embalagens ─────────────────────────────
const dlgEmb = ref(false)
const savingEmb = ref(false)
const embModel = ref({})
const embNovo = ref(true)
const unidades = ref([])

const abrirEmbNovo = () => {
  embNovo.value = true
  embModel.value = {
    codunidademedida: produto.value.codunidademedida,
    quantidade: null,
    preco: null,
    optUnid: produto.value.codunidademedida
      ? { label: produto.value.unidademedida, value: produto.value.codunidademedida }
      : null,
  }
  dlgEmb.value = true
}
const abrirEmbEditar = (e) => {
  embNovo.value = false
  embModel.value = {
    codprodutoembalagem: e.codprodutoembalagem,
    codunidademedida: e.codunidademedida,
    quantidade: e.quantidade,
    preco: e.preco,
    optUnid: { label: e.unidademedida || '', value: e.codunidademedida },
  }
  dlgEmb.value = true
}
const salvarEmb = async () => {
  savingEmb.value = true
  const payload = {
    codunidademedida: embModel.value.codunidademedida,
    quantidade: embModel.value.quantidade,
    preco: embModel.value.preco || null,
  }
  try {
    if (embNovo.value) {
      await api.post(`v1/produto/${codproduto.value}/embalagem`, payload)
      notifySuccess('Embalagem criada')
    } else {
      await api.put(
        `v1/produto/${codproduto.value}/embalagem/${embModel.value.codprodutoembalagem}`,
        payload,
      )
      notifySuccess('Embalagem atualizada')
    }
    dlgEmb.value = false
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao salvar embalagem')
  } finally {
    savingEmb.value = false
  }
}
const excluirEmb = (e) => {
  $q.dialog({
    title: 'Excluir embalagem',
    message: `Excluir embalagem C/${formataNum(e.quantidade)}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await api.delete(`v1/produto/${codproduto.value}/embalagem/${e.codprodutoembalagem}`)
      notifySuccess('Embalagem excluída')
      await carregar()
    } catch (err) {
      notifyError(err, 'Erro ao excluir')
    }
  })
}

// ───────────── Unificações e conversão de embalagem ─────────────
// Backend: origem é absorvida pela destino (origem deixa de existir).
const dlgUnifVar = ref(false)
const dlgUnifBarra = ref(false)
const savingUnif = ref(false)
const unifVarOrigem = ref(null)
const unifVarDestino = ref(null)
const unifBarraOrigem = ref(null)
const unifBarraDestino = ref(null)

const variacaoDestinoOptions = computed(() =>
  (produto.value?.ProdutoVariacaoS || [])
    .filter((v) => v.codprodutovariacao !== unifVarOrigem.value?.codprodutovariacao)
    .map((v) => ({ label: v.variacao || '{Sem variação}', value: v.codprodutovariacao })),
)

// unificaBarras exige mesma variação E mesma embalagem da origem.
const barraDestinoOptions = computed(() => {
  const o = unifBarraOrigem.value
  if (!o) return []
  const opts = []
  for (const v of produto.value?.ProdutoVariacaoS || []) {
    for (const b of v.ProdutoBarraS || []) {
      const compativel =
        b.codprodutobarra !== o.codprodutobarra &&
        b.codprodutovariacao === o.codprodutovariacao &&
        (b.codprodutoembalagem ?? null) === (o.codprodutoembalagem ?? null)
      if (compativel) opts.push({ label: b.barras, value: b.codprodutobarra })
    }
  }
  return opts
})

const abrirUnifVar = (v) => {
  unifVarOrigem.value = v
  unifVarDestino.value = null
  dlgUnifVar.value = true
}
const confirmarUnifVar = async () => {
  savingUnif.value = true
  try {
    await api.post('v1/produto/unifica-variacoes', {
      codprodutovariacaoorigem: unifVarOrigem.value.codprodutovariacao,
      codprodutovariacaodestino: unifVarDestino.value,
    })
    notifySuccess('Variações unificadas')
    dlgUnifVar.value = false
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao unificar variações')
  } finally {
    savingUnif.value = false
  }
}

const abrirUnifBarra = (b) => {
  unifBarraOrigem.value = b
  unifBarraDestino.value = null
  dlgUnifBarra.value = true
}
const confirmarUnifBarra = async () => {
  savingUnif.value = true
  try {
    await api.post('v1/produto/unifica-barras', {
      codprodutobarraorigem: unifBarraOrigem.value.codprodutobarra,
      codprodutobarradestino: unifBarraDestino.value,
    })
    notifySuccess('Códigos de barras unificados')
    dlgUnifBarra.value = false
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao unificar códigos')
  } finally {
    savingUnif.value = false
  }
}

const converterEmbalagem = (e) => {
  $q.dialog({
    title: 'Converter para unidade',
    message: `Converter a embalagem C/${formataNum(e.quantidade)} para a unidade do produto? Saldos e preços serão recalculados.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Converter', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await api.post('v1/produto/embalagem-para-unidade', {
        codprodutoembalagem: e.codprodutoembalagem,
      })
      notifySuccess('Embalagem convertida para unidade')
      await carregar()
    } catch (err) {
      notifyError(err, 'Erro ao converter embalagem')
    }
  })
}

// ────────────────────────────── Imagens ───────────────────────────────
const fileInput = ref(null)
const uploadingImg = ref(false)

const escolherImagem = () => fileInput.value?.pickFiles?.() || fileInput.value?.click?.()

const uploadImagem = (file) => {
  if (!file) return
  const reader = new FileReader()
  reader.onload = async () => {
    uploadingImg.value = true
    try {
      await api.post('v1/imagem', {
        slim: JSON.stringify({ output: { image: reader.result } }),
        codproduto: codproduto.value,
      })
      notifySuccess('Imagem adicionada')
      await carregar()
    } catch (e) {
      notifyError(e, 'Erro ao enviar imagem')
    } finally {
      uploadingImg.value = false
    }
  }
  reader.readAsDataURL(file)
}

const removerImagem = (pi) => {
  $q.dialog({
    title: 'Remover imagem',
    message: 'Remover esta imagem do produto?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await api.delete(`v1/produto/${codproduto.value}/imagem/${pi.codprodutoimagem}`)
      notifySuccess('Imagem removida')
      await carregar()
    } catch (e) {
      notifyError(e, 'Erro ao remover imagem')
    }
  })
}

const moverImagem = async (index, dir) => {
  const imgs = [...(produto.value.ProdutoImagemS || [])]
  const novo = index + dir
  if (novo < 0 || novo >= imgs.length) return
  ;[imgs[index], imgs[novo]] = [imgs[novo], imgs[index]]
  try {
    await api.put(`v1/produto/${codproduto.value}/imagem/ordem`, {
      ordem: imgs.map((i) => i.codprodutoimagem),
    })
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao reordenar')
  }
}

// ──────────────────────── Abas de leitura (lazy) ──────────────────────
const estoque = ref(null)
const negocios = ref(null)
const notas = ref(null)
const compras = ref(null)
const mercos = ref(null)
const woo = ref(null)
const loadingTab = ref(false)

async function carregarAba(nome) {
  if (nome === 'estoque' && !estoque.value) await fetchInto('estoque', estoque)
  if (nome === 'negocios' && !negocios.value) await fetchInto('negocios', negocios)
  if (nome === 'notas' && !notas.value) await fetchInto('notas', notas)
  if (nome === 'compras' && !compras.value) await fetchInto('compras', compras)
  if (nome === 'mercos' && !mercos.value) await fetchInto('mercos', mercos)
  if (nome === 'woo' && !woo.value) await fetchInto('woo', woo)
}
async function fetchInto(path, target) {
  loadingTab.value = true
  try {
    const { data } = await api.get(`v1/produto/${codproduto.value}/${path}`)
    target.value = data
  } catch (e) {
    notifyError(e, `Erro ao carregar ${path}`)
    target.value = []
  } finally {
    loadingTab.value = false
  }
}

const exportarMercos = async () => {
  try {
    await api.post(`v1/produto/${codproduto.value}/mercos/exportar`)
    notifySuccess('Exportação ao Mercos disparada')
    mercos.value = null
    await carregarAba('mercos')
  } catch (e) {
    notifyError(e, 'Erro ao exportar ao Mercos')
  }
}
const exportarWoo = async () => {
  try {
    await api.post(`v1/woo/produto/${codproduto.value}/exportar`)
    notifySuccess('Exportação ao WooCommerce disparada')
    woo.value = null
    await carregarAba('woo')
  } catch (e) {
    notifyError(e, 'Erro ao exportar ao WooCommerce')
  }
}

onMounted(async () => {
  await carregar()
  const { data } = await api.get('v1/unidade-medida/autocompletar', {
    params: { unidademedida: '' },
  })
  unidades.value = data
})
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <div v-if="loading" class="row justify-center q-my-xl">
        <q-spinner-dots color="primary" size="40px" />
      </div>

      <template v-else-if="produto">
        <!-- Cabeçalho: foto, nome, curva ABC, código, preço e hierarquia; ações à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar rounded size="72px" color="grey-3" text-color="grey-7">
              <img v-if="produto.url" :src="produto.url" />
              <q-icon v-else name="inventory_2" />
            </q-avatar>
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">{{ produto.produto }}</div>
              <div class="text-caption text-grey-7 ellipsis">
                <q-badge :color="abcColor(produto.abc)" :label="produto.abc" />
                <template v-if="produto.inativo">
                  · <q-badge color="orange-7" label="Inativo" />
                </template>
                · #{{ String(produto.codproduto).padStart(6, '0') }} ·
                {{ formataMoeda(produto.preco) }}
              </div>
              <div class="text-caption text-grey-7 ellipsis">{{ breadcrumb(produto) }}</div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="edit"
              :to="{ name: 'produto-editar', params: { id: produto.codproduto } }"
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="content_copy"
              :to="{ name: 'produto-novo', query: { duplicar: produto.codproduto } }"
            >
              <q-tooltip>Duplicar</q-tooltip>
            </q-btn>
          </div>
        </div>

        <q-card flat bordered class="q-mb-md">
          <q-tabs
            v-model="tab"
            align="left"
            dense
            inline-label
            class="bg-grey-1 text-grey-8"
            active-color="primary"
            indicator-color="primary"
            @update:model-value="carregarAba"
          >
            <q-tab name="detalhes" icon="info" label="Detalhes" />
            <q-tab name="estoque" icon="inventory" label="Estoque" />
            <q-tab name="ncm" icon="receipt_long" label="NCM" />
            <q-tab name="negocios" icon="point_of_sale" label="Negócios" />
            <q-tab name="notas" icon="description" label="Notas Fiscais" />
            <q-tab name="compras" icon="shopping_cart" label="Compras" />
            <q-tab name="mercos" icon="hub" label="Mercos" />
            <q-tab name="woo" icon="storefront" label="WooCommerce" />
          </q-tabs>
        </q-card>

        <q-tab-panels v-model="tab" animated class="bg-transparent">
          <!-- ───────────── Detalhes ───────────── -->
          <q-tab-panel name="detalhes" class="q-pa-none">
            <div class="row q-col-gutter-md">
              <!-- Variações -->
              <div class="col-12 col-md-8">
                <q-card flat bordered>
                  <q-item-label header class="row items-center no-wrap">
                    Variações e códigos de barras
                    <q-space />
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="primary"
                      icon="add"
                      @click="abrirVarNovo"
                    >
                      <q-tooltip>Nova variação</q-tooltip>
                    </q-btn>
                  </q-item-label>
                  <q-list separator>
                    <q-expansion-item
                      v-for="v in produto.ProdutoVariacaoS"
                      :key="v.codprodutovariacao"
                      default-opened
                      :label="v.variacao || '{Sem variação}'"
                      :caption="v.referencia ? `ref ${v.referencia}` : ''"
                      icon="style"
                    >
                      <template #header>
                        <q-item-section avatar>
                          <q-icon name="style" color="grey-6" />
                        </q-item-section>
                        <q-item-section>
                          <q-item-label :class="v.descontinuado ? 'text-strike text-grey-5' : ''">
                            {{ v.variacao || '{Sem variação}' }}
                          </q-item-label>
                          <q-item-label caption v-if="v.referencia"
                            >ref {{ v.referencia }}</q-item-label
                          >
                        </q-item-section>
                        <q-item-section side>
                          <div class="row items-center no-wrap">
                            <q-btn
                              flat
                              dense
                              round
                              size="sm"
                              color="grey-7"
                              icon="edit"
                              @click.stop="abrirVarEditar(v)"
                            >
                              <q-tooltip>Editar variação</q-tooltip>
                            </q-btn>
                            <q-btn
                              v-if="produto.ProdutoVariacaoS.length > 1"
                              flat
                              dense
                              round
                              size="sm"
                              color="grey-7"
                              icon="call_merge"
                              @click.stop="abrirUnifVar(v)"
                            >
                              <q-tooltip>Unificar com outra variação</q-tooltip>
                            </q-btn>
                            <q-btn
                              flat
                              dense
                              round
                              size="sm"
                              color="grey-7"
                              :icon="v.descontinuado ? 'play_arrow' : 'block'"
                              @click.stop="toggleDescontinuar(v)"
                            >
                              <q-tooltip>{{
                                v.descontinuado ? 'Reativar' : 'Descontinuar'
                              }}</q-tooltip>
                            </q-btn>
                            <q-btn
                              flat
                              dense
                              round
                              size="sm"
                              color="grey-7"
                              icon="delete"
                              @click.stop="excluirVar(v)"
                            >
                              <q-tooltip>Excluir variação</q-tooltip>
                            </q-btn>
                            <q-btn
                              flat
                              dense
                              round
                              size="sm"
                              color="primary"
                              icon="add"
                              @click.stop="abrirBarraNovo(v)"
                            >
                              <q-tooltip>Nova barra</q-tooltip>
                            </q-btn>
                          </div>
                        </q-item-section>
                      </template>

                      <q-list>
                        <q-item
                          v-for="b in v.ProdutoBarraS"
                          :key="b.codprodutobarra"
                          class="q-pl-xl"
                        >
                          <q-item-section avatar>
                            <q-icon name="qr_code_2" color="grey-6" />
                          </q-item-section>
                          <q-item-section>
                            <q-item-label>{{ b.barras }}</q-item-label>
                            <q-item-label caption v-if="b.codprodutoembalagem">
                              embalagem #{{ b.codprodutoembalagem }}
                            </q-item-label>
                          </q-item-section>
                          <q-item-section side>
                            <div class="row items-center no-wrap">
                              <q-btn
                                v-if="v.ProdutoBarraS.length > 1"
                                flat
                                dense
                                round
                                size="sm"
                                color="grey-7"
                                icon="call_merge"
                                @click="abrirUnifBarra(b)"
                              >
                                <q-tooltip>Unificar com outro código</q-tooltip>
                              </q-btn>
                              <q-btn
                                flat
                                dense
                                round
                                size="sm"
                                color="grey-7"
                                icon="edit"
                                @click="abrirBarraEditar(v, b)"
                              >
                                <q-tooltip>Editar</q-tooltip>
                              </q-btn>
                              <q-btn
                                flat
                                dense
                                round
                                size="sm"
                                color="grey-7"
                                icon="delete"
                                @click="excluirBarra(b)"
                              >
                                <q-tooltip>Excluir</q-tooltip>
                              </q-btn>
                            </div>
                          </q-item-section>
                        </q-item>
                      </q-list>
                    </q-expansion-item>
                  </q-list>
                </q-card>
              </div>

              <!-- Imagens, embalagens e dados -->
              <div class="col-12 col-md-4">
                <q-card flat bordered class="q-mb-md">
                  <q-item-label header class="row items-center no-wrap">
                    Imagens
                    <q-space />
                    <q-file
                      ref="fileInput"
                      accept="image/*"
                      class="hidden"
                      @update:model-value="uploadImagem"
                    />
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="primary"
                      icon="add_a_photo"
                      :loading="uploadingImg"
                      @click="escolherImagem"
                    >
                      <q-tooltip>Adicionar imagem</q-tooltip>
                    </q-btn>
                  </q-item-label>
                  <q-card-section
                    v-if="produto.ProdutoImagemS && produto.ProdutoImagemS.length"
                    class="q-pt-none"
                  >
                    <div class="row q-col-gutter-xs">
                      <div
                        v-for="(pi, idx) in produto.ProdutoImagemS"
                        :key="pi.codprodutoimagem"
                        class="col-4"
                      >
                        <q-img :src="pi.url" :ratio="1" class="rounded-borders">
                          <div class="absolute-top-right q-pa-none">
                            <q-btn
                              dense
                              flat
                              round
                              size="sm"
                              color="white"
                              icon="close"
                              @click="removerImagem(pi)"
                            />
                          </div>
                          <div class="absolute-bottom row justify-between q-pa-none bg-transparent">
                            <q-btn
                              dense
                              flat
                              round
                              size="sm"
                              color="white"
                              icon="chevron_left"
                              @click="moverImagem(idx, -1)"
                            />
                            <q-btn
                              dense
                              flat
                              round
                              size="sm"
                              color="white"
                              icon="chevron_right"
                              @click="moverImagem(idx, 1)"
                            />
                          </div>
                        </q-img>
                      </div>
                    </div>
                  </q-card-section>
                  <q-card-section v-else class="text-grey-7">Nenhuma imagem</q-card-section>
                </q-card>

                <q-card flat bordered class="q-mb-md">
                  <q-item-label header class="row items-center no-wrap">
                    Embalagens
                    <q-space />
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="primary"
                      icon="add"
                      @click="abrirEmbNovo"
                    >
                      <q-tooltip>Nova embalagem</q-tooltip>
                    </q-btn>
                  </q-item-label>
                  <q-card-section
                    v-if="!produto.ProdutoEmbalagemS || !produto.ProdutoEmbalagemS.length"
                    class="text-grey-7"
                  >
                    Nenhuma embalagem
                  </q-card-section>
                  <q-list v-else separator>
                    <q-item v-for="e in produto.ProdutoEmbalagemS" :key="e.codprodutoembalagem">
                      <q-item-section>
                        <q-item-label>C/{{ formataNum(e.quantidade) }}</q-item-label>
                        <q-item-label caption>
                          {{
                            e.preco
                              ? formataMoeda(e.preco)
                              : formataMoeda(produto.preco * e.quantidade) + ' (calc)'
                          }}
                        </q-item-label>
                      </q-item-section>
                      <q-item-section side>
                        <div class="row items-center no-wrap">
                          <q-btn
                            flat
                            dense
                            round
                            size="sm"
                            color="grey-7"
                            icon="swap_horiz"
                            @click="converterEmbalagem(e)"
                          >
                            <q-tooltip>Converter para unidade</q-tooltip>
                          </q-btn>
                          <q-btn
                            flat
                            dense
                            round
                            size="sm"
                            color="grey-7"
                            icon="edit"
                            @click="abrirEmbEditar(e)"
                          >
                            <q-tooltip>Editar</q-tooltip>
                          </q-btn>
                          <q-btn
                            flat
                            dense
                            round
                            size="sm"
                            color="grey-7"
                            icon="delete"
                            @click="excluirEmb(e)"
                          >
                            <q-tooltip>Excluir</q-tooltip>
                          </q-btn>
                        </div>
                      </q-item-section>
                    </q-item>
                  </q-list>
                </q-card>

                <q-card flat bordered class="q-mb-md">
                  <q-item-label header>Produto</q-item-label>
                  <q-list>
                    <q-item>
                      <q-item-section avatar>
                        <q-icon name="attach_money" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label class="text-h6 text-primary">
                          {{ formataMoeda(produto.preco) }}
                        </q-item-label>
                        <q-item-label caption>Preço</q-item-label>
                      </q-item-section>
                    </q-item>
                    <q-item v-if="produto.tipoproduto">
                      <q-item-section avatar>
                        <q-icon name="category" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>{{ produto.tipoproduto }}</q-item-label>
                        <q-item-label caption>Tipo</q-item-label>
                      </q-item-section>
                    </q-item>
                    <q-item v-if="produto.tributacao">
                      <q-item-section avatar>
                        <q-icon name="gavel" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>{{ produto.tributacao }}</q-item-label>
                        <q-item-label caption>Tributação</q-item-label>
                      </q-item-section>
                    </q-item>
                    <q-item>
                      <q-item-section avatar>
                        <q-icon name="inventory" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>Controla estoque</q-item-label>
                      </q-item-section>
                      <q-item-section side>
                        <q-icon
                          :name="produto.estoque ? 'check' : 'close'"
                          :color="produto.estoque ? 'green' : 'grey'"
                        />
                      </q-item-section>
                    </q-item>
                  </q-list>
                </q-card>

                <q-card v-if="produto.observacoes" flat bordered>
                  <q-item-label header>Observações</q-item-label>
                  <q-card-section class="q-pt-none" style="white-space: pre-line">{{
                    produto.observacoes
                  }}</q-card-section>
                </q-card>
              </div>
            </div>
          </q-tab-panel>

          <!-- ───────────── Estoque ───────────── -->
          <q-tab-panel name="estoque" class="q-pa-none">
            <div v-if="loadingTab" class="row justify-center q-my-xl">
              <q-spinner-dots color="primary" size="40px" />
            </div>
            <template v-else-if="estoque && estoque.length">
              <q-card
                v-for="loc in estoque"
                :key="loc.codestoquelocal"
                flat
                bordered
                class="q-mb-md"
              >
                <q-item-label header class="row items-center no-wrap">
                  {{ loc.estoquelocal }}
                  <q-space />
                  <span>
                    Físico: <b>{{ formataNum(loc.fisico.saldoquantidade) }}</b> · Fiscal:
                    <b>{{ formataNum(loc.fiscal.saldoquantidade) }}</b>
                  </span>
                </q-item-label>
                <q-markup-table flat dense>
                  <thead>
                    <tr>
                      <th class="text-left">Variação</th>
                      <th class="text-right">Físico</th>
                      <th class="text-right">Fiscal</th>
                      <th class="text-right">Mín/Máx</th>
                      <th class="text-left">Localização</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="vr in loc.variacoes" :key="vr.codprodutovariacao">
                      <td>{{ vr.variacao || '{Sem variação}' }}</td>
                      <td class="text-right">{{ formataNum(vr.fisico.saldoquantidade) }}</td>
                      <td class="text-right">{{ formataNum(vr.fiscal.saldoquantidade) }}</td>
                      <td class="text-right">
                        {{ vr.estoqueminimo || 0 }}/{{ vr.estoquemaximo || 0 }}
                      </td>
                      <td>
                        {{
                          [vr.corredor, vr.prateleira, vr.coluna, vr.bloco]
                            .filter(Boolean)
                            .join('-') || '—'
                        }}
                      </td>
                    </tr>
                  </tbody>
                </q-markup-table>
              </q-card>
            </template>
            <q-card v-else flat bordered>
              <q-card-section class="text-grey-7">Sem saldo de estoque</q-card-section>
            </q-card>
          </q-tab-panel>

          <!-- ───────────── NCM ───────────── -->
          <q-tab-panel name="ncm" class="q-pa-none">
            <q-card flat bordered>
              <q-item-label header>NCM</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="receipt_long" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ produto.Ncm?.ncm }} — {{ produto.Ncm?.descricao }}
                    </q-item-label>
                    <q-item-label caption>NCM</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="produto.Cest?.cest">
                  <q-item-section avatar>
                    <q-icon name="tag" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ produto.Cest.cest }}</q-item-label>
                    <q-item-label caption>CEST</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="produto.tributacao">
                  <q-item-section avatar>
                    <q-icon name="gavel" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ produto.tributacao }}</q-item-label>
                    <q-item-label caption>Tributação</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="produto.nbs">
                  <q-item-section avatar>
                    <q-icon name="design_services" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ produto.nbs }}</q-item-label>
                    <q-item-label caption>NBS</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="produto.tributacaonacional">
                  <q-item-section avatar>
                    <q-icon name="design_services" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ produto.tributacaonacional }}</q-item-label>
                    <q-item-label caption>Código de Tributação Nacional</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </q-tab-panel>

          <!-- ───────────── Negócios / Notas / Compras ───────────── -->
          <q-tab-panel name="negocios" class="q-pa-none">
            <q-card flat bordered>
              <q-item-label header>Negócios</q-item-label>
              <q-inner-loading :showing="loadingTab"
                ><q-spinner-dots color="primary"
              /></q-inner-loading>
              <q-markup-table v-if="negocios" flat dense>
                <thead>
                  <tr>
                    <th class="text-left">Negócio</th>
                    <th class="text-left">Data</th>
                    <th class="text-left">Pessoa</th>
                    <th class="text-left">Operação</th>
                    <th class="text-right">Qtd</th>
                    <th class="text-right">Unit.</th>
                    <th class="text-right">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="n in negocios" :key="n.codnegocioprodutobarra">
                    <td>{{ n.codnegocio }}</td>
                    <td>{{ formataData(n.lancamento) || '—' }}</td>
                    <td>{{ n.pessoa }}</td>
                    <td>{{ n.naturezaoperacao }}</td>
                    <td class="text-right">{{ formataNum(n.quantidade) }}</td>
                    <td class="text-right">{{ formataMoeda(n.valorunitario) }}</td>
                    <td class="text-right">{{ formataMoeda(n.valortotal) }}</td>
                  </tr>
                  <tr v-if="!negocios.length">
                    <td colspan="7" class="text-center text-grey-6">Nenhum negócio</td>
                  </tr>
                </tbody>
              </q-markup-table>
            </q-card>
          </q-tab-panel>

          <q-tab-panel name="notas" class="q-pa-none">
            <q-card flat bordered>
              <q-item-label header>Notas Fiscais</q-item-label>
              <q-inner-loading :showing="loadingTab"
                ><q-spinner-dots color="primary"
              /></q-inner-loading>
              <q-markup-table v-if="notas" flat dense>
                <thead>
                  <tr>
                    <th class="text-left">NF</th>
                    <th class="text-left">Saída</th>
                    <th class="text-left">Pessoa</th>
                    <th class="text-left">Operação</th>
                    <th class="text-right">Qtd</th>
                    <th class="text-right">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="n in notas" :key="n.codnotafiscalprodutobarra">
                    <td>{{ n.numero }}/{{ n.serie }}</td>
                    <td>{{ formataData(n.saida) || '—' }}</td>
                    <td>{{ n.pessoa }}</td>
                    <td>{{ n.naturezaoperacao }}</td>
                    <td class="text-right">{{ formataNum(n.quantidade) }}</td>
                    <td class="text-right">{{ formataMoeda(n.valortotal) }}</td>
                  </tr>
                  <tr v-if="!notas.length">
                    <td colspan="6" class="text-center text-grey-6">Nenhuma nota</td>
                  </tr>
                </tbody>
              </q-markup-table>
            </q-card>
          </q-tab-panel>

          <q-tab-panel name="compras" class="q-pa-none">
            <q-card flat bordered>
              <q-item-label header>Compras</q-item-label>
              <q-inner-loading :showing="loadingTab"
                ><q-spinner-dots color="primary"
              /></q-inner-loading>
              <q-markup-table v-if="compras" flat dense>
                <thead>
                  <tr>
                    <th class="text-left">Emissão</th>
                    <th class="text-left">Produto (NF)</th>
                    <th class="text-right">Qtd</th>
                    <th class="text-right">Custo unit.</th>
                    <th class="text-right">Custo total</th>
                    <th class="text-right">Margem</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="c in compras" :key="c.codnfeterceiroitem">
                    <td>{{ formataData(c.emissao) || '—' }}</td>
                    <td>{{ c.xprod }}</td>
                    <td class="text-right">{{ formataNum(c.quantidadetotal) }}</td>
                    <td class="text-right">{{ formataMoeda(c.vuncom) }}</td>
                    <td class="text-right">{{ formataMoeda(c.valortotal) }}</td>
                    <td class="text-right">
                      {{ c.margem ? Number(c.margem).toFixed(1) + '%' : '—' }}
                    </td>
                  </tr>
                  <tr v-if="!compras.length">
                    <td colspan="6" class="text-center text-grey-6">Nenhuma compra</td>
                  </tr>
                </tbody>
              </q-markup-table>
            </q-card>
          </q-tab-panel>

          <!-- ───────────── Mercos ───────────── -->
          <q-tab-panel name="mercos" class="q-pa-none">
            <q-card flat bordered>
              <q-item-label header class="row items-center no-wrap">
                Integração Mercos
                <q-space />
                <q-btn
                  unelevated
                  color="primary"
                  icon="cloud_upload"
                  label="Exportar ao Mercos"
                  @click="exportarMercos"
                />
              </q-item-label>
              <q-inner-loading :showing="loadingTab"
                ><q-spinner-dots color="primary"
              /></q-inner-loading>
              <q-markup-table v-if="mercos" flat dense>
                <thead>
                  <tr>
                    <th class="text-left">Variação</th>
                    <th class="text-left">Embalagem</th>
                    <th class="text-left">ID Mercos</th>
                    <th class="text-right">Preço</th>
                    <th class="text-right">Saldo</th>
                    <th class="text-left">Situação</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="m in mercos" :key="m.codmercosproduto">
                    <td>{{ m.variacao || '{Sem variação}' }}</td>
                    <td>{{ m.embalagem ? 'C/' + formataNum(m.embalagem) : 'Unidade' }}</td>
                    <td>{{ m.produtoid || '—' }}</td>
                    <td class="text-right">{{ formataMoeda(m.preco) }}</td>
                    <td class="text-right">{{ formataNum(m.saldoquantidade) }}</td>
                    <td>
                      <q-badge
                        :color="m.inativo ? 'grey-5' : 'green-6'"
                        :label="m.inativo ? 'Inativo' : 'Ativo'"
                      />
                    </td>
                  </tr>
                  <tr v-if="!mercos.length">
                    <td colspan="6" class="text-center text-grey-6">Não exportado ao Mercos</td>
                  </tr>
                </tbody>
              </q-markup-table>
            </q-card>
          </q-tab-panel>

          <!-- ───────────── WooCommerce ───────────── -->
          <q-tab-panel name="woo" class="q-pa-none">
            <q-card flat bordered>
              <q-item-label header class="row items-center no-wrap">
                Integração WooCommerce
                <q-space />
                <q-btn
                  unelevated
                  color="primary"
                  icon="cloud_upload"
                  label="Exportar ao Woo"
                  @click="exportarWoo"
                />
              </q-item-label>
              <q-inner-loading :showing="loadingTab"
                ><q-spinner-dots color="primary"
              /></q-inner-loading>
              <q-markup-table v-if="woo" flat dense>
                <thead>
                  <tr>
                    <th class="text-left">Variação</th>
                    <th class="text-left">ID</th>
                    <th class="text-left">Integração</th>
                    <th class="text-left">Exportado</th>
                    <th class="text-left">Situação</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="w in woo" :key="w.codwooproduto">
                    <td>{{ w.variacao || '{Sem variação}' }}</td>
                    <td>{{ w.id }}{{ w.idvariation ? ' / ' + w.idvariation : '' }}</td>
                    <td>{{ w.integracao === 'P' ? 'Parcial' : 'Completa' }}</td>
                    <td>{{ formataData(w.exportacao) || '—' }}</td>
                    <td>
                      <q-badge
                        :color="w.inativo ? 'grey-5' : 'green-6'"
                        :label="w.inativo ? 'Inativo' : 'Ativo'"
                      />
                    </td>
                  </tr>
                  <tr v-if="!woo.length">
                    <td colspan="5" class="text-center text-grey-6">Não exportado ao Woo</td>
                  </tr>
                </tbody>
              </q-markup-table>
            </q-card>
          </q-tab-panel>
        </q-tab-panels>
      </template>
    </div>

    <!-- Dialog Variação -->
    <q-dialog v-model="dlgVar">
      <q-card bordered flat style="width: 460px; max-width: 90vw">
        <q-item-label header class="text-h6">
          <template v-if="varNovo">Nova Variação</template>
          <template v-else>Editar Variação</template>
        </q-item-label>
        <q-form @submit.prevent="salvarVar">
          <q-separator inset />
          <q-card-section class="q-gutter-md">
            <MgInput
              v-model="varModel.variacao"
              outlined
              label="Variação (vazio = sem variação)"
              autofocus
            />
            <MgAutocomplete
              v-model="varModel.codmarca"
              endpoint="v1/marca/autocompletar"
              search-param="marca"
              label="Marca específica (opcional)"
              :initial-option="varModel.optMarca"
            />
            <MgInput v-model="varModel.referencia" outlined label="Referência" maxlength="50" />
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Salvar" type="submit" :loading="savingVar" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Dialog Barra -->
    <q-dialog v-model="dlgBarra">
      <q-card bordered flat style="width: 460px; max-width: 90vw">
        <q-item-label header class="text-h6">
          <template v-if="barraNovo">Novo Código</template>
          <template v-else>Editar Código</template>
        </q-item-label>
        <q-form @submit.prevent="salvarBarra">
          <q-separator inset />
          <q-card-section class="q-gutter-md">
            <MgInput
              v-model="barraModel.barras"
              outlined
              label="Código de barras (vazio = gera interno)"
              autofocus
            />
            <MgSelect
              v-model="barraModel.codprodutoembalagem"
              :options="embOptions"
              emit-value
              map-options
              outlined
              clearable
              label="Embalagem (opcional)"
            />
            <MgInput v-model="barraModel.referencia" outlined label="Referência" maxlength="50" />
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Salvar" type="submit" :loading="savingBarra" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Dialog Embalagem -->
    <q-dialog v-model="dlgEmb">
      <q-card bordered flat style="width: 460px; max-width: 90vw">
        <q-item-label header class="text-h6">
          <template v-if="embNovo">Nova Embalagem</template>
          <template v-else>Editar Embalagem</template>
        </q-item-label>
        <q-form @submit.prevent="salvarEmb">
          <q-separator inset />
          <q-card-section class="q-gutter-md">
            <MgInputValor
              v-model="embModel.quantidade"
              :decimals="3"
              label="Quantidade"
              :rules="[(v) => v > 0 || 'Maior que zero']"
            />
            <q-select
              v-model="embModel.codunidademedida"
              :options="unidades"
              emit-value
              map-options
              outlined
              label="Unidade"
              :rules="[(v) => !!v || 'Obrigatório']"
            />
            <MgInputValor
              v-model="embModel.preco"
              :decimals="2"
              prefix="R$"
              label="Preço (vazio = calculado)"
            />
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Salvar" type="submit" :loading="savingEmb" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Dialog Unificar Variação -->
    <q-dialog v-model="dlgUnifVar">
      <q-card bordered flat style="width: 460px; max-width: 90vw">
        <q-item-label header class="text-h6">Unificar Variação</q-item-label>
        <q-separator inset />
        <q-card-section class="q-gutter-md">
          <div class="text-body2">
            A variação
            <span class="text-weight-medium"
              >"{{ unifVarOrigem?.variacao || 'Sem variação' }}"</span
            >
            e seus códigos de barras serão movidos para a variação de destino. Esta ação não pode
            ser desfeita.
          </div>
          <q-select
            v-model="unifVarDestino"
            :options="variacaoDestinoOptions"
            emit-value
            map-options
            outlined
            label="Variação de destino"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Unificar"
            color="primary"
            :disable="!unifVarDestino"
            :loading="savingUnif"
            @click="confirmarUnifVar"
          />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Dialog Unificar Código de Barras -->
    <q-dialog v-model="dlgUnifBarra">
      <q-card bordered flat style="width: 460px; max-width: 90vw">
        <q-item-label header class="text-h6">Unificar Código de Barras</q-item-label>
        <q-separator inset />
        <q-card-section class="q-gutter-md">
          <div class="text-body2">
            O código
            <span class="text-weight-medium">"{{ unifBarraOrigem?.barras }}"</span>
            será unificado no código de destino. Esta ação não pode ser desfeita.
          </div>
          <q-select
            v-model="unifBarraDestino"
            :options="barraDestinoOptions"
            emit-value
            map-options
            outlined
            label="Código de destino"
            hint="Apenas códigos da mesma variação e embalagem"
          />
          <q-banner
            v-if="!barraDestinoOptions.length"
            dense
            class="bg-orange-1 text-orange-9 rounded-borders"
          >
            Nenhum código compatível (mesma variação e embalagem) para unificar.
          </q-banner>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Unificar"
            color="primary"
            :disable="!unifBarraDestino"
            :loading="savingUnif"
            @click="confirmarUnifBarra"
          />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>
