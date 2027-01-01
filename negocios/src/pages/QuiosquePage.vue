<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useQuasar } from 'quasar'
import { formataNumero, formataCodigo, formataTimestamp } from '@components/formatters'
import { quiosqueStore } from 'stores/quiosque'
import { produtoStore } from 'stores/produto'
import { sincronizacaoStore } from 'stores/sincronizacao'
import DialogPesquisaProduto from 'components/offline/DialogPesquisaProduto.vue'
import DialogSincronizacao from 'components/offline/DialogSincronizacao.vue'
import { useCursorNoLeitor } from 'src/composables/useCursorNoLeitor'

const $q = useQuasar()
const sQuiosque = quiosqueStore()
const sProduto = produtoStore()
const sSinc = sincronizacaoStore()

const alternarTelaCheia = () => $q.fullscreen.toggle()

// so abre o quiosque se o dispositivo (PDV) estiver ativo (ativo = autorizado)
const ativo = computed(() => !!sSinc.pdv.coddispositivoperfil && !sSinc.pdv.inativo)

const TEMPO_ESPERA = 60000 // 60s sem uso -> volta pra tela de espera
const TEMPO_NAO_ENCONTRADO = 8000 // limpa o "nao encontrado" mais rapido
const TEMPO_LIMPAR_DIGITACAO = 10000 // pausa max entre teclas antes de zerar o codigo (digitacao manual lenta)
const EVENTOS_USO = ['pointerdown', 'keydown', 'wheel', 'touchstart', 'scroll']

// ---- estado de exibicao ----
const slide = ref(0)

const produto = computed(() => sQuiosque.produto)
const detalhe = computed(() => sQuiosque.detalhe)

const imagens = computed(() => {
  const arr = (detalhe.value?.imagens || []).filter((c) => c != null)
  if (arr.length) return arr
  if (produto.value?.codimagem != null) return [produto.value.codimagem]
  return [null]
})

const embalagens = computed(() => detalhe.value?.embalagens || [])
const temEmbalagens = computed(() => embalagens.value.length > 0)

const estoquelocais = computed(() => detalhe.value?.estoquelocais || [])
const codprodutovariacaoSelecionada = computed(() => detalhe.value?.codprodutovariacao ?? null)
const variacoes = computed(() => {
  const arr = (detalhe.value?.variacoes || []).slice()
  const sel = codprodutovariacaoSelecionada.value
  if (sel != null) {
    // variacao consultada em primeiro (sort estavel mantem o resto na ordem)
    arr.sort((a, b) => {
      if (a.codprodutovariacao === sel) return -1
      if (b.codprodutovariacao === sel) return 1
      return 0
    })
  }
  return arr
})
const temEstoque = computed(() => estoquelocais.value.length > 0 && variacoes.value.length > 0)

// sem resposta do backend (offline, rede caida, PDV nao autorizado) o estoque nao e' o atual: o do
// cache sai como nao confirmado, com a data; sem cache, indisponivel em vez de nada (TASK-197)
const semConfirmacao = computed(() => !sQuiosque.atualizando && !sQuiosque.confirmado)
const dataCache = computed(() =>
  detalhe.value?.sincronizado ? formataTimestamp(new Date(detalhe.value.sincronizado)) : null,
)

const descricaoLinhas = computed(() => {
  const txt = detalhe.value?.descricaosite
  if (!txt) return []
  return txt
    .split('\n')
    .map((l) => l.replace(/^[\s\-•*]+/, '').trim())
    .filter((l) => l.length)
})

const urlImagem = (codimagem) => sProduto.urlImagem(codimagem)

// ---- timer da tela de espera ----
// fixada: o colaborador travou a consulta pelo cadeado do menu e nada volta sozinho para a tela
// de espera ate destravar. Fica so' na pagina: recarregar ou sair do quiosque destrava (TASK-281)
const fixada = ref(false)
let timerEspera = null
let tempoEspera = TEMPO_ESPERA

const agendarEspera = (ms) => {
  clearTimeout(timerEspera)
  timerEspera = null
  tempoEspera = ms
  if (fixada.value) return
  timerEspera = setTimeout(() => {
    timerEspera = null
    sQuiosque.limpar()
  }, ms)
}

// cada toque, tecla ou rolagem reinicia a contagem que estiver correndo
const reiniciarEspera = () => {
  if (timerEspera) agendarEspera(tempoEspera)
}

const fixar = () => {
  fixada.value = true
  clearTimeout(timerEspera)
  timerEspera = null
}

const destravar = () => {
  fixada.value = false
  // volta a contar o tempo do que esta na tela
  if (produto.value || sQuiosque.semResultado) agendarEspera(tempoEspera)
}

const alternarFixada = () => (fixada.value ? destravar() : fixar())

// ---- consulta ----
const consultar = (barras) => {
  slide.value = 0
  sQuiosque.consultar(barras)
  agendarEspera(TEMPO_ESPERA)
}

watch(
  () => produto.value?.codprodutobarra,
  () => {
    slide.value = 0
  },
)

watch(
  () => sQuiosque.semResultado,
  (v) => {
    if (v) agendarEspera(TEMPO_NAO_ENCONTRADO)
  },
)

// ---- pesquisa (reusa o dialog F1 do negocios) ----
const abrirPesquisa = () => {
  // sProduto.textoPesquisa = ''
  // sProduto.resultadoPesquisa = []
  sProduto.dialogPesquisa = true
}

const selecionarDoDialog = (barras) => {
  sProduto.dialogPesquisa = false
  consultar(barras)
}

// ---- leitor de codigo de barras ----
// o leitor (USB ou o embutido do Android) escreve no campo, que guarda o cursor; o Enter do
// leitor dispara o change (TASK-244). O campo nao aparece, mas tambem nao e' opacity: 0: o
// Chrome trata opacidade zero como invisivel, e o leitor do PDA nao escrevia nele. Fica com
// tamanho normal, opaco e dentro da tela, so com texto, fundo, borda e cursor transparentes
const campoLeitor = ref(null)
const codigoDigitando = ref('')
let timerDigitando = null

useCursorNoLeitor(() => campoLeitor.value)

const lerCampo = (e) => {
  // abrir a pesquisa tira o cursor do campo e dispara o change: nao consulta o que ficou pela metade
  if (sProduto.dialogPesquisa) {
    return
  }
  // le do proprio campo: o v-model pode nao ter recebido o fim de uma composicao do teclado virtual
  const txt = e.target.value.trim()
  e.target.value = ''
  codigoDigitando.value = ''
  if (txt.length) {
    consultar(txt)
  }
}

// some sozinho se o leitor nao finalizar com Enter, ou se a digitacao parar no meio
watch(codigoDigitando, (v) => {
  if (timerDigitando) clearTimeout(timerDigitando)
  if (v) {
    timerDigitando = setTimeout(() => {
      codigoDigitando.value = ''
    }, TEMPO_LIMPAR_DIGITACAO)
  }
})

const onKeydown = (e) => {
  // enquanto o dialog de pesquisa estiver aberto, o campo cuida da digitacao
  if (sProduto.dialogPesquisa) {
    return
  }

  if (e.key === 'F1') {
    e.preventDefault()
    abrirPesquisa()
  }
}

const onPaste = (e) => {
  // permite colar (Ctrl+V) um codigo da area de transferencia
  if (sProduto.dialogPesquisa) {
    return
  }
  const texto = (e.clipboardData || window.clipboardData)?.getData('text') || ''
  const codigo = texto.trim().split(/\s+/)[0]
  if (codigo) {
    e.preventDefault()
    codigoDigitando.value = ''
    consultar(codigo)
  }
}

const linkProduto = (codproduto) => {
  return process.env.MGLARA_URL + 'produto/' + codproduto
}

onMounted(() => {
  // dispositivo inativo: nao liga o leitor de codigo de barras
  if (!ativo.value) return
  document.addEventListener('keydown', onKeydown)
  document.addEventListener('paste', onPaste)
  // captura no document: pega tambem o que acontece dentro da pesquisa e a rolagem, que nao borbulha
  EVENTOS_USO.forEach((ev) =>
    document.addEventListener(ev, reiniciarEspera, { capture: true, passive: true }),
  )
})

onUnmounted(() => {
  document.removeEventListener('keydown', onKeydown)
  document.removeEventListener('paste', onPaste)
  EVENTOS_USO.forEach((ev) => document.removeEventListener(ev, reiniciarEspera, { capture: true }))
  clearTimeout(timerEspera)
  if (timerDigitando) clearTimeout(timerDigitando)
})
</script>

<template>
  <q-page class="column" style="background: linear-gradient(160deg, #f4f6fb 0%, #e7ecf5 100%)">
    <!-- ===================== DISPOSITIVO INATIVO ===================== -->
    <div v-if="!ativo" class="col column flex-center text-center q-pa-xl">
      <q-icon name="gpp_bad" color="negative" size="170px" />
      <div class="text-h2 text-weight-bold text-grey-9 q-mt-lg">Dispositivo inativo</div>
      <div class="text-h5 text-weight-light text-grey-7 q-mt-md">
        Peça a um administrador para ativar este dispositivo e liberar a consulta de preços.
      </div>
      <q-chip
        class="q-mt-xl text-weight-bold"
        color="grey-3"
        text-color="grey-9"
        size="lg"
        v-if="sSinc.pdv.coddispositivoperfil"
      >
        Dispositivo {{ formataCodigo(sSinc.pdv.coddispositivoperfil) }}
      </q-chip>
      <q-btn
        flat
        class="q-mt-xl"
        color="primary"
        size="lg"
        icon="home"
        label="Voltar à tela inicial"
        :to="{ path: '/' }"
      />
    </div>

    <!-- conteudo normal: so quando o dispositivo esta ativo -->
    <template v-else>
      <!-- campo do leitor: transparente, guarda o cursor para o leitor ter onde escrever (TASK-244) -->
      <input
        ref="campoLeitor"
        v-model="codigoDigitando"
        class="campo-leitor"
        inputmode="none"
        autocomplete="off"
        autofocus
        @change="lerCampo"
      />

      <!-- feedback do codigo sendo lido/digitado -->
      <q-page-sticky position="top" :offset="[0, 24]" class="z-fab">
        <q-chip
          v-if="codigoDigitando"
          size="xl"
          color="primary"
          text-color="white"
          icon="mdi-barcode-scan"
          class="shadow-4 text-weight-bold"
        >
          {{ codigoDigitando }}
        </q-chip>
      </q-page-sticky>

      <!-- consulta fixada (um toque destrava) e indicador de atualizacao, canto inferior esquerdo -->
      <q-page-sticky position="bottom-left" :offset="[18, 18]" class="z-fab">
        <div class="column items-start">
          <q-chip
            v-if="fixada"
            clickable
            icon="lock"
            color="orange-8"
            text-color="white"
            size="lg"
            class="shadow-2 text-weight-bold"
            @click="destravar"
          >
            Consulta fixada
            <q-tooltip>Toque para destravar</q-tooltip>
          </q-chip>
          <q-chip v-if="sQuiosque.atualizando" color="primary" text-color="white" class="shadow-2">
            <q-spinner class="q-mr-sm" size="18px" />
            atualizando…
          </q-chip>
        </div>
      </q-page-sticky>

      <!-- controles do operador: FAB que expande os botoes -->
      <q-page-sticky position="bottom-right" :offset="[18, 18]" class="z-fab">
        <q-fab
          icon="menu"
          active-icon="close"
          direction="up"
          color="primary"
          vertical-actions-align="right"
        >
          <q-fab-action color="white" text-color="primary" icon="search" @click="abrirPesquisa">
            <q-tooltip anchor="center left" self="center right">Pesquisar produto (F1)</q-tooltip>
          </q-fab-action>
          <q-fab-action
            color="white"
            text-color="primary"
            :icon="fixada ? 'lock_open' : 'lock'"
            @click="alternarFixada"
          >
            <q-tooltip anchor="center left" self="center right">
              {{ fixada ? 'Destravar consulta' : 'Fixar consulta' }}
            </q-tooltip>
          </q-fab-action>
          <q-fab-action
            color="white"
            text-color="primary"
            :icon="$q.fullscreen.isActive ? 'fullscreen_exit' : 'fullscreen'"
            @click="alternarTelaCheia"
          >
            <q-tooltip anchor="center left" self="center right">
              {{ $q.fullscreen.isActive ? 'Sair da tela cheia' : 'Tela cheia (F11)' }}
            </q-tooltip>
          </q-fab-action>
          <q-fab-action
            color="white"
            text-color="primary"
            icon="refresh"
            @click="sSinc.abrirJanela()"
          >
            <q-tooltip anchor="center left" self="center right">Sincronizar</q-tooltip>
          </q-fab-action>
          <q-fab-action color="white" text-color="primary" icon="point_of_sale" :to="{ path: '/' }">
            <q-tooltip anchor="center left" self="center right">{{
              sSinc.vende ? 'Voltar ao PDV' : 'Fazer orçamento'
            }}</q-tooltip>
          </q-fab-action>
        </q-fab>
      </q-page-sticky>

      <!-- ===================== TELA DE ESPERA ===================== -->
      <div
        v-if="!produto && !sQuiosque.semResultado"
        class="col column flex-center text-center q-pa-xl"
      >
        <q-avatar
          size="300px"
          color="white"
          text-color="primary"
          class="shadow-5 q-mb-xl animated infinite slower pulse"
        >
          <!-- <q-icon name="qr_code_scanner" size="230px" /> -->
          <q-icon name="mdi-barcode-scan" size="200px" />
        </q-avatar>

        <div class="text-h2 text-weight-bold text-grey-9 q-mb-md">Consulta de Preços</div>
        <div class="text-h4 text-weight-light text-grey-7">
          Passe o código de barras do produto no leitor
        </div>

        <div class="row items-center justify-center q-mt-xl q-gutter-md text-primary">
          <q-icon name="mdi-barcode-scan" size="64px" />
          <q-icon name="arrow_forward" size="48px" class="animated infinite pulse" />
          <q-icon name="point_of_sale" size="64px" />
        </div>
      </div>

      <!-- ===================== NAO ENCONTRADO ===================== -->
      <div
        v-else-if="sQuiosque.semResultado"
        class="col column flex-center text-center text-grey-7 q-pa-xl"
      >
        <q-icon name="search_off" color="grey-5" size="150px" />
        <div class="text-h4 text-weight-bold text-grey-8 q-mt-lg">Produto não localizado</div>
        <div class="text-h6 text-weight-light q-mt-sm">{{ sQuiosque.barrasConsultada }}</div>
        <div class="text-subtitle1 q-mt-lg">Passe outro produto no leitor</div>
      </div>

      <!-- ===================== PRODUTO ===================== -->
      <div v-else class="col q-pa-md">
        <div class="row q-col-gutter-md items-stretch">
          <!-- coluna FOTO (destaque, fica fixa enquanto rola) -->
          <div class="col-12 col-md-7">
            <div style="position: sticky; top: 16px">
              <q-card
                flat
                class="column rounded-borders shadow-5"
                style="overflow: hidden; height: 95vh"
              >
                <!-- nome do produto acima das imagens -->
                <q-card-section class="q-pb-sm">
                  <div class="text-h4 text-weight-bold text-grey-9">
                    <template v-if="detalhe?.titulosite">
                      <a
                        :href="linkProduto(produto.codproduto)"
                        style="text-decoration: none"
                        class="text-primary"
                        target="_blank"
                      >
                        {{ detalhe.titulosite }}
                      </a>
                    </template>
                    <template v-else>
                      <a
                        :href="linkProduto(produto.codproduto)"
                        style="text-decoration: none"
                        class="text-primary"
                        target="_blank"
                      >
                        {{ produto.produto }}
                      </a>
                    </template>
                  </div>
                  <div class="text-h6 text-weight-bold text-grey-6" v-if="detalhe?.titulosite">
                    {{ produto.produto }}
                  </div>
                  <div class="row q-gutter-md q-mt-none text-grey-6">
                    <div class="self-center">
                      <q-chip
                        v-if="produto.inativo"
                        color="negative"
                        text-color="white"
                        icon="block"
                      >
                        Inativo
                      </q-chip>
                    </div>
                    <div class="self-center">
                      <q-icon name="mdi-key" />{{ formataCodigo(produto.codproduto, 6) }}
                    </div>
                    <div class="self-center">
                      <q-icon name="mdi-barcode" /> {{ produto.barras }} <q-icon name="mdi-brand" />
                    </div>
                    <div class="self-center" v-if="detalhe?.marca">
                      <q-icon name="mdi-factory" />
                      {{ detalhe.marca }}
                    </div>
                  </div>
                </q-card-section>
                <q-separator />

                <q-carousel
                  v-model="slide"
                  animated
                  infinite
                  :autoplay="imagens.length > 1 ? 4500 : false"
                  transition-prev="slide-right"
                  transition-next="slide-left"
                  :navigation="imagens.length > 1"
                  :arrows="imagens.length > 1"
                  control-color="primary"
                  class="col bg-white"
                  style="min-height: 0"
                >
                  <q-carousel-slide
                    v-for="(codimagem, idx) in imagens"
                    :key="idx"
                    :name="idx"
                    class="column flex-center q-pa-md"
                  >
                    <q-img :src="urlImagem(codimagem)" fit="contain" class="full-width full-height">
                      <template v-slot:error>
                        <div class="column flex-center full-height bg-white text-grey-4">
                          <q-icon name="image_not_supported" size="96px" />
                        </div>
                      </template>
                    </q-img>
                  </q-carousel-slide>
                </q-carousel>
              </q-card>
            </div>
          </div>

          <!-- coluna INFORMACOES -->
          <div class="col-12 col-md-5 column q-gutter-md" style="min-width: 0">
            <!-- PRECO (destaque) + EMBALAGENS no mesmo card, full width (alinhado) -->
            <q-card
              flat
              class="rounded-borders shadow-3 q-py-none"
              style="overflow: hidden; position: sticky; top: 16px; z-index: 999"
            >
              <!-- preco -->
              <q-card-section style="background: linear-gradient(135deg, #eafaf1 0%, #d2f2e0 100%)">
                <div class="text-h4 text-green-8">R$/{{ produto.sigla }}</div>
                <div
                  class="text-weight-bold text-green-10 text-right"
                  style="font-size: clamp(4rem, 9vw, 8rem); line-height: 0.95"
                >
                  {{ formataNumero(produto.preco) }}
                </div>
              </q-card-section>

              <!-- embalagens (faixa menor, logo abaixo do preco) -->
              <q-card-section v-if="temEmbalagens" class="text-grey-6">
                <div class="col text-right">
                  <div v-for="(emb, idx) in embalagens" :key="idx">
                    <span>
                      {{ emb.unidademedida }}
                      <span v-if="emb.quantidade"> C/{{ formataNumero(emb.quantidade, 0) }}</span>
                    </span>
                    <span class="text-subtitle1 text-weight-bold text-grey-9 q-ml-xs">
                      {{ formataNumero(emb.preco) }}
                    </span>
                    <span> ({{ formataNumero(emb.preco / (emb.quantidade ?? 1), 4) }}) </span>
                  </div>
                </div>
              </q-card-section>
            </q-card>

            <!-- ESTOQUE (2o mais importante, logo abaixo do preco - rolavel) -->
            <q-card v-if="temEstoque" flat class="rounded-borders shadow-2">
              <q-card-section
                v-if="semConfirmacao"
                class="row items-center no-wrap bg-orange-1 text-orange-10"
              >
                <q-icon name="cloud_off" size="sm" class="q-mr-sm" />
                <div>
                  <div class="text-weight-bold">Estoque não confirmado</div>
                  <div class="text-caption" v-if="dataCache">
                    Sem resposta do servidor. Saldo da consulta de {{ dataCache }}.
                  </div>
                </div>
              </q-card-section>
              <!-- <q-card-section class="q-pb-none">
              <div class="text-overline text-grey-6">Estoque</div>
            </q-card-section> -->
              <q-markup-table flat wrap-cells>
                <thead>
                  <tr>
                    <th class="text-left" v-if="variacoes.length > 1">Variação</th>
                    <th
                      v-for="local in estoquelocais"
                      :key="local.codestoquelocal"
                      class="text-right"
                    >
                      {{ local.sigla || local.estoquelocal }}
                    </th>
                    <th class="text-right text-weight-bold">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="v in variacoes"
                    :key="v.codprodutovariacao"
                    :class="
                      v.codprodutovariacao === codprodutovariacaoSelecionada ? 'bg-green-1' : ''
                    "
                  >
                    <td
                      class="text-left"
                      v-if="variacoes.length > 1"
                      :class="
                        v.codprodutovariacao === codprodutovariacaoSelecionada
                          ? 'text-weight-bold text-green-9'
                          : ''
                      "
                    >
                      {{ v.variacao || '—' }}
                    </td>
                    <td
                      v-for="local in estoquelocais"
                      :key="local.codestoquelocal"
                      class="text-right"
                      :class="
                        (v.saldos[local.codestoquelocal] || 0) > 0 ? 'text-grey-9' : 'text-grey-5'
                      "
                    >
                      {{ formataNumero(v.saldos[local.codestoquelocal] || 0, 0) }}
                    </td>
                    <td
                      class="text-right text-weight-bold"
                      :class="v.saldo > 0 ? 'text-positive' : 'text-grey-5'"
                    >
                      {{ formataNumero(v.saldo, 0) }}
                    </td>
                  </tr>
                </tbody>
              </q-markup-table>
            </q-card>
            <q-card v-else-if="semConfirmacao" flat class="rounded-borders shadow-2">
              <q-card-section class="row items-center no-wrap text-grey-7">
                <q-icon name="cloud_off" size="sm" class="q-mr-sm" />
                <div>
                  <div class="text-weight-bold">Estoque indisponível</div>
                  <div class="text-caption">
                    Sem resposta do servidor e sem consulta anterior deste produto.
                  </div>
                </div>
              </q-card-section>
            </q-card>

            <!-- DESCRICAO DO SITE -->
            <q-card v-if="descricaoLinhas.length" flat class="rounded-borders shadow-2">
              <q-card-section>
                <!-- <div class="text-overline text-grey-6 q-mb-sm">Sobre o produto</div> -->
                <div
                  v-for="(linha, i) in descricaoLinhas"
                  :key="i"
                  class="row no-wrap items-start q-py-xs"
                >
                  <q-icon name="check_circle" color="primary" size="18px" class="q-mr-sm q-mt-xs" />
                  <div class="text-body1 text-grey-8">{{ linha }}</div>
                </div>
              </q-card-section>
            </q-card>
          </div>
        </div>
      </div>

      <!-- ===================== DIALOG DE PESQUISA (F1) ===================== -->
      <dialog-pesquisa-produto @select="(p) => selecionarDoDialog(p.barras)" />
      <dialog-sincronizacao />
    </template>
  </q-page>
</template>

<style scoped>
/* fixo no topo, sempre dentro da tela; o toque passa para o que estiver embaixo */
.campo-leitor {
  position: fixed;
  top: 0;
  left: 0;
  width: 12rem;
  height: 2.5rem;
  border: 0;
  outline: none;
  background: transparent;
  color: transparent;
  caret-color: transparent;
  pointer-events: none;
}
</style>
