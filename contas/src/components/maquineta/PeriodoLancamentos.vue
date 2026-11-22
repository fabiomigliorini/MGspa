<script setup>
// Detalhe do período da maquineta (TASK-188 M9.8) na ordem do relatório da maquininha: modalidade
// → bandeira → hora; a linha clicada no resumo filtra o detalhe (o chip no título tira o filtro).
// Cada venda em duas linhas: em cima a hora, a modalidade (Débito, Crédito à vista, Crédito 6x) e
// o valor; embaixo, em cinza, a bandeira, o NSU e a autorização, como no
// papel, e no computador o caixa e a venda. A linha leva sempre ao pagamento. A venda
// cancelada no próprio período fica fora, como no papel, e volta riscada no "Mostrar cancelados";
// o cancelamento de venda de outro período e o estorno ficam num bloco no fim, negativos. No
// período não conferido, cada venda tem Corrigir (crédito/débito, maquineta, bandeira, autorização,
// parcelas, valor), Registro indevido (sai do período como se nunca tivesse entrado) e Alterar a
// data (TASK-204: a data manda no período, o cartão vai para o período da data); o cancelamento
// tem a data própria, que se altera sem mexer na venda. A data alterada aparece embaixo da linha.
// A aba Por hora junta as vendas numa lista só, em ordem de hora, para conferir com as papeletas.
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataNumero, formataData, formataHora, formataTimestamp } from '@components/formatters'
import { useMaquinetaPeriodoStore } from 'src/stores/maquinetaPeriodoStore'
import { useConferenciaStore } from 'src/stores/conferenciaStore'
import CorrecaoPagamentoDialog from 'components/conferencia/CorrecaoPagamentoDialog.vue'
import AlterarDataDialog from '@components/portador/AlterarDataDialog.vue'
import { borderoDoPeriodo, bandeira, modalidadeDaVenda } from 'components/maquineta/linhas'

const $q = useQuasar()
const store = useMaquinetaPeriodoStore()
const sConferencia = useConferenciaStore()
const { periodo, filtro } = storeToRefs(store)

const editavel = computed(() => periodo.value?.situacao !== 'conferido')
const computador = computed(() => $q.screen.gt.xs)

const bordero = computed(() => borderoDoPeriodo(periodo.value))
const mostrarCancelados = ref(false)
const ordem = ref('bandeira')
// o filtro da linha clicada no resumo: a modalidade (e a bandeira, quando veio) ou só o cancelamento
// de outro período
const doFiltro = (b) => {
  const f = filtro.value
  if (!f) return true
  if (f.chave === 'cancelamentos') return false
  return b.modalidade === f.modalidade && (f.bandeira === undefined || b.bandeira === f.bandeira)
}
const cancelamentos = computed(() =>
  !filtro.value || filtro.value.chave === 'cancelamentos' ? bordero.value.cancelamentos : [],
)
const blocos = computed(() => {
  const filtrados = bordero.value.blocos
    .filter(doFiltro)
    .map((b) => ({ ...b, linhas: b.linhas.filter((x) => mostrarCancelados.value || !x.cancelada) }))
    .filter((b) => b.linhas.length)
  if (ordem.value === 'bandeira') return filtrados
  // por hora: um bloco só, sem cabeçalho (a linha já tem a modalidade e a bandeira)
  const linhas = filtrados
    .flatMap((b) => b.linhas)
    .sort((a, b) => new Date(a.momento) - new Date(b.momento))
  return linhas.length ? [{ chave: 'hora', linhas }] : []
})
const vazio = computed(() => !bordero.value.blocos.length && !bordero.value.cancelamentos.length)

// a linha de baixo: bandeira, NSU e autorização, cada um quando houver (a autorização sem rótulo: é
// o número do papel), o `extra` do cancelamento e, no computador, o caixa e a venda
const venda = (l) => [l.pdv || 'Escritório', l.documento].filter(Boolean).join(' · ')
const detalhes = (l, extra = null) =>
  [bandeira(l), l.nsu ? `NSU ${l.nsu}` : null, l.autorizacao, extra, computador.value && venda(l)]
    .filter(Boolean)
    .join(' · ')
// sempre o pagamento: o cartão é um pagamento, e de lá o "Referente a" leva à venda
const link = (l) => ({ to: { name: 'pagamento-detalhe', params: { id: l.codpagamento } } })
// corrigir e indevido só no cartão que caiu aqui, ainda valendo
const podeCorrigir = (x) => editavel.value && !x.cancelada && x.l.estado !== 'C'

// ---- correções ----
const dialogCorrecao = ref(false)
const corrigindo = ref(null)
function corrigir(x) {
  corrigindo.value = x.l
  dialogCorrecao.value = true
}

// alterar a data: da venda que vale (ou do estorno), ou do cancelamento (a venda cancelada aqui
// e a de outro período cancelada aqui)
const dataDe = ref(null)
const dialogData = ref(false)
const ehCancelamento = (x) => x.cancelada || !!x.outroPeriodo
const podeAlterarData = (x) => editavel.value && (ehCancelamento(x) || x.l.estado !== 'C')
// a última data alterada da linha (a da venda ou a do cancelamento): {de, usuario, justificativa}
const alterada = (x) =>
  ehCancelamento(x)
    ? periodo.value?.cancelamentosAlterados?.[x.l.codpagamento]
    : periodo.value?.datasAlteradas?.[x.l.codpagamento]
function abrirData(x) {
  dataDe.value = {
    codpagamento: x.l.codpagamento,
    cancelamento: ehCancelamento(x),
    data: ehCancelamento(x) ? (x.l.cancelamento ?? x.l.transacao) : x.l.transacao,
  }
  dialogData.value = true
}
async function alterarData(dados) {
  const d = dataDe.value
  if (await store.alterarData(d.codpagamento, dados, d.cancelamento)) dialogData.value = false
}

function indevido(x) {
  $q.dialog({
    title: 'Registro indevido',
    message: `Cancelar o lançamento de ${formataNumero(x.l.total)}? Ele sai do período como se nunca tivesse entrado (não é cancelamento na maquineta).`,
    prompt: {
      model: '',
      type: 'text',
      outlined: true,
      label: 'Justificativa',
      isValid: (v) => (v || '').trim().length >= 5,
    },
    cancel: { label: 'Voltar', color: 'grey-8', flat: true },
    ok: { label: 'Cancelar lançamento', color: 'negative', flat: true },
  }).onOk(async (justificativa) => {
    if (await sConferencia.indevido(x.l.codpagamento, justificativa)) store.recarregar()
  })
}
</script>

<template>
  <q-card flat bordered>
    <q-item-label header class="row items-center no-wrap">
      Detalhe
      <!-- a linha clicada no resumo -->
      <q-chip
        v-if="filtro"
        removable
        color="blue-1"
        text-color="primary"
        :label="filtro.descricao"
        @remove="filtro = null"
      />
      <q-space />
      <q-btn
        v-if="bordero.cancelados"
        flat
        dense
        round
        size="sm"
        :color="mostrarCancelados ? 'primary' : 'grey-7'"
        :icon="mostrarCancelados ? 'visibility' : 'visibility_off'"
        @click="mostrarCancelados = !mostrarCancelados"
      >
        <q-tooltip>
          {{
            mostrarCancelados
              ? 'Esconder os cancelados'
              : `Mostrar cancelados (${bordero.cancelados})`
          }}
        </q-tooltip>
      </q-btn>
    </q-item-label>
    <q-tabs
      v-if="!vazio"
      v-model="ordem"
      align="left"
      no-caps
      active-color="primary"
      indicator-color="primary"
      class="text-grey-8"
    >
      <q-tab name="bandeira" label="Por bandeira" />
      <q-tab name="hora" label="Por hora" />
    </q-tabs>

    <q-list v-if="!vazio">
      <template v-for="b in blocos" :key="b.chave">
        <q-separator />
        <!-- a bandeira, com quantidade e valor, como no papel -->
        <template v-if="b.titulo">
          <div
            class="row no-wrap items-center text-weight-medium text-grey-9 q-px-md q-py-sm bg-grey-2"
          >
            <div class="col ellipsis">{{ b.titulo }}</div>
            <div class="text-right" style="width: 40px">{{ b.quantidade }}</div>
            <div class="text-right" style="width: 80px">{{ formataNumero(b.valor) }}</div>
            <div v-if="editavel" style="width: 96px" />
          </div>
          <q-separator />
        </template>

        <q-item
          v-for="x in b.linhas"
          :key="x.chave"
          clickable
          v-bind="link(x.l)"
          :class="x.cancelada ? 'text-strike text-grey-5' : ''"
        >
          <!-- no-wrap: com o wrap do Quasar a linha estica até o texto todo e empurra o valor -->
          <q-item-section class="no-wrap">
            <div class="row no-wrap items-center">
              <div style="width: 48px">{{ formataHora(x.momento) }}</div>
              <div class="col ellipsis">
                {{ modalidadeDaVenda(x.l) }}
                <q-badge v-if="x.l.correcoes" class="q-ml-xs" color="orange-8" label="corrigido" />
                <q-badge
                  v-if="!x.cancelada && x.l.estado === 'C'"
                  class="q-ml-xs"
                  color="grey-5"
                  label="cancelado depois"
                />
              </div>
              <div class="text-right text-weight-medium" style="width: 80px">
                {{ formataNumero(x.valor) }}
              </div>
              <div v-if="editavel" class="row no-wrap justify-end" style="width: 96px">
                <q-btn
                  v-if="podeAlterarData(x)"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="event"
                  @click.stop.prevent="abrirData(x)"
                >
                  <q-tooltip>
                    {{ ehCancelamento(x) ? 'Alterar a data do cancelamento' : 'Alterar a data' }}
                  </q-tooltip>
                </q-btn>
                <template v-if="podeCorrigir(x)">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    @click.stop.prevent="corrigir(x)"
                  >
                    <q-tooltip>Corrigir</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-if="x.l.origem !== 'T'"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="block"
                    @click.stop.prevent="indevido(x)"
                  >
                    <q-tooltip>Registro indevido</q-tooltip>
                  </q-btn>
                </template>
              </div>
            </div>
            <div class="text-caption q-pl-xl" :class="x.cancelada ? '' : 'text-grey-7'">
              {{ detalhes(x.l) }}
            </div>
            <div v-if="alterada(x)" class="text-caption text-grey-7 q-pl-xl">
              <q-icon name="event" size="xs" />
              era {{ formataTimestamp(alterada(x).de) }}: {{ alterada(x).justificativa }}
              <template v-if="alterada(x).usuario"> · {{ alterada(x).usuario }}</template>
            </div>
          </q-item-section>
        </q-item>
      </template>

      <!-- cancelamento de venda de outro período e estorno: descontam do total -->
      <template v-if="cancelamentos.length">
        <q-separator />
        <div
          class="row no-wrap items-center text-weight-medium text-red-8 q-px-md q-py-sm bg-red-1"
        >
          <div class="col ellipsis">Cancelamento de outro período</div>
          <div class="text-right" style="width: 80px">
            {{ formataNumero(cancelamentos.reduce((s, x) => s + x.valor, 0)) }}
          </div>
          <div v-if="editavel" style="width: 96px" />
        </div>
        <q-separator />
        <q-item v-for="x in cancelamentos" :key="x.chave" clickable v-bind="link(x.l)">
          <q-item-section class="no-wrap">
            <div class="row no-wrap items-center">
              <div style="width: 48px">{{ formataHora(x.momento) }}</div>
              <div class="col ellipsis">{{ modalidadeDaVenda(x.l) }}</div>
              <div class="text-right text-weight-medium text-red-8" style="width: 80px">
                {{ formataNumero(x.valor) }}
              </div>
              <div v-if="editavel" class="row no-wrap justify-end" style="width: 96px">
                <q-btn
                  v-if="podeAlterarData(x)"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="event"
                  @click.stop.prevent="abrirData(x)"
                >
                  <q-tooltip>
                    {{ ehCancelamento(x) ? 'Alterar a data do cancelamento' : 'Alterar a data' }}
                  </q-tooltip>
                </q-btn>
              </div>
            </div>
            <div class="text-caption text-grey-7 q-pl-xl">
              {{
                detalhes(x.l, x.outroPeriodo ? `venda de ${formataData(x.l.transacao)}` : 'estorno')
              }}
            </div>
            <div v-if="alterada(x)" class="text-caption text-grey-7 q-pl-xl">
              <q-icon name="event" size="xs" />
              era {{ formataTimestamp(alterada(x).de) }}: {{ alterada(x).justificativa }}
              <template v-if="alterada(x).usuario"> · {{ alterada(x).usuario }}</template>
            </div>
          </q-item-section>
        </q-item>
      </template>
    </q-list>

    <MgEmptyState v-else plain icon="credit_card">Nenhum cartão neste período.</MgEmptyState>

    <AlterarDataDialog
      v-model="dialogData"
      :data="dataDe?.data"
      :rotulo="dataDe?.cancelamento ? 'a data do cancelamento' : 'a data'"
      :salvando="store.salvando"
      @salvar="alterarData"
    />
    <CorrecaoPagamentoDialog
      v-model="dialogCorrecao"
      :lancamento="corrigindo"
      @corrigido="store.recarregar()"
    />
  </q-card>
</template>
