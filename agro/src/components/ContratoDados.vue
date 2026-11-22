<script setup>
import { computed } from 'vue'
import { formataNumero, formataData, formataPercentual, formataReal } from '@components/formatters'
import { useContratoDetalheStore } from 'src/stores/contratoDetalhe'

// Card "Dados do contrato" da tela de detalhe. Layout manual (não array) na
// MESMA ordem do ContratoForm: identificação → embarque → partes →
// observações, em duas colunas. Lê o contrato do store da tela e emite
// `editar` (a página abre o form compartilhado).
defineEmits(['editar'])

const store = useContratoDetalheStore()

function nomePessoa(p) {
  return p?.fantasia || p?.pessoa || '—'
}
function n(v) {
  return Number(v) || 0
}
const rs = formataReal
// Moeda genérica (R$/US$/€) — a comissão % de cada fixação sai na moeda dela.
function fmtMoeda(moeda, valor) {
  return `${store.simboloMoeda(moeda)} ${formataNumero(valor, 2)}`
}

const c = computed(() => store.contrato)

// Valor total do contrato = Σ(quantidade × preço) das fixações ativas (getter do
// store). Só faz sentido depois de ao menos uma fixação; antes não há preço.
const valorTotal = computed(() => (store.fixacoes.length ? store.valorFixadoBruto : null))

const operacao = computed(() => {
  if (!c.value.operacao) return '—'
  return c.value.operacao === 'COMPRA' ? 'Compra' : 'Venda'
})
const quantidade = computed(() =>
  c.value.volumeemaberto ? 'Volume em aberto' : `${formataNumero(c.value.quantidade, 0)} sc`,
)
const janela = computed(() => {
  const ini = c.value.embarqueinicio ? formataData(c.value.embarqueinicio) : null
  const fim = c.value.embarquefim ? formataData(c.value.embarquefim) : null
  if (!ini && !fim) return null
  return `${ini || '—'} a ${fim || '—'}`
})

// Corretora aparece sempre que houver corretora vinculada (espelha o form, que
// revela os campos por codpessoacorretora — não pela comissão).
const temCorretora = computed(() => !!c.value.codpessoacorretora)
const comissao = computed(() => {
  if (!temCorretora.value || c.value.comissaovalor == null) return null
  const v = c.value.comissaovalor
  switch (c.value.comissaotipo) {
    case 'PERCENTUAL':
      return formataPercentual(v)
    case 'SACA':
      return `${formataReal(v)}/sc`
    case 'TOTAL':
      return formataReal(v)
    default:
      return formataNumero(v, 2)
  }
})

// Comissão PERCENTUAL: o valor não é único no contrato (o preço vive na fixação).
// Uma linha por fixação, na moeda da liquidação — R$ quando BRL ou câmbio 100%
// travado (base = totalbrl); US$ enquanto a fixação estrangeira não travou
// (base = totalmoeda, ainda em dólar).
const ehPercentual = computed(() => c.value.comissaotipo === 'PERCENTUAL')
const comissaoLinhas = computed(() => {
  const pct = n(c.value.comissaovalor) / 100
  if (!ehPercentual.value || pct <= 0) return []
  return store.fixacoes.map((f) => {
    const travado = !store.ehUsd(f) || n(f.saldomoeda) <= 0.005
    return {
      cod: f.codcontratofixacao,
      quantidade: n(f.quantidade),
      moeda: travado ? 'BRL' : f.moeda,
      valor: (travado ? n(f.totalbrl) : n(f.totalmoeda)) * pct,
    }
  })
})
</script>

<template>
  <q-card flat bordered class="q-mb-md">
    <q-item-label header class="row items-center no-wrap">
      Dados do contrato
      <q-space />
      <q-btn flat dense round size="sm" color="grey-7" icon="edit" @click="$emit('editar')">
        <q-tooltip>Editar contrato</q-tooltip>
      </q-btn>
    </q-item-label>

    <q-list class="row">
      <!-- Identificação + embarque -->
      <q-item v-if="c.datacontrato" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="event" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ formataData(c.datacontrato) }}</q-item-label>
          <q-item-label caption>Data do contrato</q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="c.operacao" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="swap_horiz" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ operacao }}</q-item-label>
          <q-item-label caption>Operação</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="inventory_2" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ quantidade }}</q-item-label>
          <q-item-label caption>Quantidade</q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="valorTotal != null" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="attach_money" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ rs(valorTotal) }}</q-item-label>
          <q-item-label caption>Total do Contrato</q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="janela" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="date_range" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ janela }}</q-item-label>
          <q-item-label caption>Janela de embarque</q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="c.Filial" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="store" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ c.Filial.filial }}</q-item-label>
          <q-item-label caption>Filial</q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="c.localentrega" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="place" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ c.localentrega }}</q-item-label>
          <q-item-label caption>Local / FOB-CIF</q-item-label>
        </q-item-section>
      </q-item>

      <!-- Partes -->
      <q-item v-if="c.Pessoa" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="person" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ nomePessoa(c.Pessoa) }}</q-item-label>
          <q-item-label caption>Contraparte</q-item-label>
          <q-item-label v-if="c.numerocontraparte" caption>{{ c.numerocontraparte }}</q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="temCorretora" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="support_agent" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ nomePessoa(c.Corretora) }}</q-item-label>
          <q-item-label caption>Corretora</q-item-label>
          <q-item-label v-if="c.numerocorretora" caption>{{ c.numerocorretora }}</q-item-label>
          <template v-if="comissao">
            <q-item-label caption>
              Comissão {{ comissao }}
              <span v-if="c.comissaototal">· Total {{ rs(c.comissaototal) }}</span>
            </q-item-label>
            <q-item-label v-for="l in comissaoLinhas" :key="l.cod" caption class="q-pl-sm">
              {{ formataNumero(l.quantidade, 0) }} sc · {{ fmtMoeda(l.moeda, l.valor) }}
            </q-item-label>
          </template>
        </q-item-section>
      </q-item>
      <q-item v-if="c.codpessoacooperativa" class="col-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="groups" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ nomePessoa(c.Cooperativa) }}</q-item-label>
          <q-item-label caption>Cooperativa</q-item-label>
          <q-item-label v-if="c.numerocooperativa" caption>{{ c.numerocooperativa }}</q-item-label>
        </q-item-section>
      </q-item>

      <!-- Observações -->
      <q-item v-if="c.observacao" class="col-12">
        <q-item-section avatar>
          <q-icon name="notes" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label style="white-space: pre-line">{{ c.observacao }}</q-item-label>
          <q-item-label caption>Observações</q-item-label>
        </q-item-section>
      </q-item>
    </q-list>
  </q-card>
</template>
