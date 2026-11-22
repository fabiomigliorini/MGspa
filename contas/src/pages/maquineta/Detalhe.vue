<script setup>
// A maquineta e seus períodos (TASK-188 M9.8), no padrão do portador e seus períodos (doc-4): o
// cabeçalho da maquineta e os períodos em abas Ano → Mês → Período, só com o que existe. Cada
// período é o borderô do sistema no formato do relatório da maquininha, com a foto do papel ao
// lado: a situação (aberto, pendente, conferido) com o resumo por modalidade e bandeira e a
// conferência no FAB (a foto, se ainda não tiver, e a quantidade e o total), e o detalhe, com as
// correções na linha. A URL leva direto ao período. Gerente da filial, Financeiro e Administrador. O cadastro
// (editar, parear, juntar, inativar, excluir) fica no cabeçalho, como no portador.
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import { formataNumero, formataDataAbreviada } from '@components/formatters'
import { useMaquinetaPeriodoStore } from 'src/stores/maquinetaPeriodoStore'
import {
  maquinetaIntegracaoLabel,
  maquinetaIntegracaoColor,
} from 'src/constants/maquinetaIntegracao'
import PeriodoCabecalho from 'components/maquineta/PeriodoCabecalho.vue'
import PeriodoLancamentos from 'components/maquineta/PeriodoLancamentos.vue'
import PeriodoFoto from 'components/maquineta/PeriodoFoto.vue'
import PeriodoConferirDialog from 'components/maquineta/PeriodoConferirDialog.vue'
import MaquinetaDialog from 'components/maquineta/MaquinetaDialog.vue'
import MaquinetaParearDialog from 'components/maquineta/MaquinetaParearDialog.vue'
import MaquinetaJuntarDialog from 'components/maquineta/MaquinetaJuntarDialog.vue'
import { useMaquinetaStore } from 'src/stores/maquinetaStore'

const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez']

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const store = useMaquinetaPeriodoStore()
const { maquineta, periodos, periodo, carregando } = storeToRefs(store)
const sMaquineta = useMaquinetaStore()

const codmaquineta = computed(() => Number(route.params.codmaquineta))
const codperiodo = computed(() =>
  route.params.codmaquinetalote ? Number(route.params.codmaquinetalote) : null,
)

// ---- abas: o período fica no mês do início ----
const ano = (p) => new Date(p.abertura).getFullYear()
const mes = (p) => new Date(p.abertura).getMonth()
const para = (p) => ({
  name: 'maquineta-detalhe',
  params: { codmaquineta: codmaquineta.value, codmaquinetalote: p.codmaquinetalote },
})
// a aba de ano ou mês leva ao período da tela, se estiver nela; senão, ao último dela
const destino = (lista) =>
  para(
    lista.find((p) => p.codmaquinetalote === periodo.value?.codmaquinetalote) ??
      lista[lista.length - 1],
  )

// anos, meses e períodos do mais novo para o mais antigo
const anos = computed(() =>
  [...new Set(periodos.value.map(ano))].reverse().map((a) => ({
    ano: a,
    to: destino(periodos.value.filter((p) => ano(p) === a)),
  })),
)
const doAno = computed(() =>
  periodo.value ? periodos.value.filter((p) => ano(p) === ano(periodo.value)) : [],
)
const meses = computed(() =>
  [...new Set(doAno.value.map(mes))].reverse().map((m) => ({
    mes: m,
    to: destino(doAno.value.filter((p) => mes(p) === m)),
  })),
)
const doMes = computed(() =>
  periodo.value ? doAno.value.filter((p) => mes(p) === mes(periodo.value)).reverse() : [],
)

// a aba mostra só a data final (15/jul/2026); sem fim, "aberto"
const rotulo = (p) => (p.fim ? formataDataAbreviada(p.fim, 4) : 'aberto')
const BADGE = { aberto: ['green-7', 'Aberto'], pendente: ['amber-8', 'Pendente'] }

// ---- conferir com o borderô: só o período não conferido ----
const dialogConferir = ref(false)
const podeConferir = computed(() => !!periodo.value && periodo.value.situacao !== 'conferido')

// ---- cadastro ----
function excluir() {
  $q.dialog({
    title: 'Excluir',
    message: `Confirma excluir a maquineta "${maquineta.value.apelido}"?`,
    ok: { label: 'Excluir', color: 'red-5', flat: true },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
  }).onOk(async () => {
    if (await sMaquineta.excluir(maquineta.value)) router.push({ name: 'maquineta' })
  })
}

// juntada: esta deixa de existir, a tela vai para a que ficou
const juntada = (destino) =>
  router.push({ name: 'maquineta-detalhe', params: { codmaquineta: destino.codmaquineta } })

// ---- carregar: sem período na URL, o servidor manda o mais novo (o watch abaixo leva a URL) ----
async function carregar() {
  await store.carregar(codmaquineta.value, codperiodo.value)
}

watch([codmaquineta, codperiodo], ([cod, per]) => {
  if (cod === maquineta.value?.codmaquineta && per && per === periodo.value?.codmaquinetalote)
    return
  carregar()
})
onMounted(carregar)

watch(
  () => periodo.value?.codmaquinetalote,
  (id) => {
    if (id && !codperiodo.value) router.replace(para(periodo.value))
  },
)
</script>

<template>
  <q-page>
    <!-- com o FAB, o fim da página sobra para ele não cobrir a última linha -->
    <div
      class="q-pa-md"
      :class="{ 'q-pb-xl': podeConferir }"
      style="max-width: 1086px; margin: auto"
    >
      <template v-if="maquineta">
        <!-- Cabeçalho: inicial, apelido e resumo; o cadastro à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar color="grey-8" text-color="grey-4">{{
              maquineta.apelido.slice(0, 1)
            }}</q-avatar>
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">{{ maquineta.apelido }}</div>
              <div class="text-caption text-grey-7 ellipsis">
                <q-badge
                  v-if="maquineta.inativo"
                  color="orange-7"
                  label="Inativa"
                  class="q-mr-xs"
                />
                <q-badge
                  :color="maquinetaIntegracaoColor(maquineta.integracao)"
                  :label="maquinetaIntegracaoLabel(maquineta.integracao)"
                  class="q-mr-xs"
                />
                <q-badge
                  v-if="maquineta.integracao === 'S' && !maquineta.pareada"
                  color="orange-8"
                  label="Sem aparelho pareado"
                  class="q-mr-xs"
                />
                {{ maquineta.adquirente }} ·
                {{ maquineta.compartilhada ? 'Todas as filiais' : maquineta.filial }}
                <template v-if="maquineta.serial"> · {{ maquineta.serial }}</template>
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <MgInfoCriacao :registro="maquineta" />
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="edit"
              @click="sMaquineta.abrirEditar(maquineta)"
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn
              v-if="maquineta.integracao === 'S' && !maquineta.inativo"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="qr_code_2"
              @click="sMaquineta.abrirParear(maquineta)"
            >
              <q-tooltip>Parear</q-tooltip>
            </q-btn>
            <q-btn
              v-if="!maquineta.integracao"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="merge"
              @click="sMaquineta.abrirJuntar(maquineta)"
            >
              <q-tooltip>Juntar com outra</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              :icon="maquineta.inativo ? 'play_arrow' : 'pause'"
              @click="sMaquineta.alternarInativo(maquineta)"
            >
              <q-tooltip>{{ maquineta.inativo ? 'Reativar' : 'Inativar' }}</q-tooltip>
            </q-btn>
            <q-btn
              v-if="
                !maquineta.integracao || (maquineta.integracao === 'S' && !maquineta.codsauruspdv)
              "
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="delete"
              @click="excluir"
            >
              <q-tooltip>Excluir</q-tooltip>
            </q-btn>
          </div>
        </div>

        <q-card v-if="periodos.length && periodo" flat bordered class="q-mb-md">
          <!-- abas: ano → mês → período -->
          <q-tabs
            align="left"
            outside-arrows
            mobile-arrows
            no-caps
            active-color="primary"
            indicator-color="primary"
            class="text-grey-8"
          >
            <q-route-tab v-for="a in anos" :key="a.ano" :to="a.to" exact :label="String(a.ano)" />
          </q-tabs>
          <q-separator />
          <q-tabs
            align="left"
            outside-arrows
            mobile-arrows
            no-caps
            active-color="primary"
            indicator-color="primary"
            class="text-grey-8"
          >
            <q-route-tab v-for="m in meses" :key="m.mes" :to="m.to" exact :label="MESES[m.mes]" />
          </q-tabs>
          <q-separator />
          <q-tabs
            align="left"
            outside-arrows
            mobile-arrows
            no-caps
            active-color="primary"
            indicator-color="primary"
            class="text-grey-8"
          >
            <q-route-tab v-for="p in doMes" :key="p.codmaquinetalote" :to="para(p)" exact>
              <div class="column items-center q-py-xs">
                <div class="text-weight-medium">{{ rotulo(p) }}</div>
                <div class="text-caption">R$ {{ formataNumero(p.total) }}</div>
                <q-badge
                  v-if="BADGE[p.situacao]"
                  :color="BADGE[p.situacao][0]"
                  :label="BADGE[p.situacao][1]"
                />
                <div v-else class="text-caption text-grey-6">conferido</div>
                <q-badge v-if="p.semBordero" color="orange-8" label="sem borderô" />
              </div>
            </q-route-tab>
          </q-tabs>
        </q-card>

        <div v-if="periodo" class="row q-col-gutter-md q-mb-md">
          <!-- a foto do borderô ao lado do borderô do sistema, para comparar linha a linha -->
          <div class="col-12 col-sm-5 col-md-3">
            <PeriodoFoto />
          </div>
          <div class="col-12 col-sm-7 col-md-4">
            <PeriodoCabecalho />
          </div>
          <div class="col-12 col-md-5">
            <PeriodoLancamentos />
          </div>
        </div>
        <MgEmptyState v-else-if="!carregando" icon="credit_card">
          Nenhum cartão nesta maquineta desde o início das conferências.
        </MgEmptyState>
      </template>
    </div>

    <q-inner-loading :showing="carregando" color="primary" />

    <q-page-sticky v-if="podeConferir" position="bottom-right" :offset="[18, 18]">
      <q-btn fab icon="fact_check" color="primary" @click="dialogConferir = true">
        <q-tooltip anchor="center left" self="center right">Conferir com o borderô</q-tooltip>
      </q-btn>
    </q-page-sticky>

    <PeriodoConferirDialog v-model="dialogConferir" />

    <MaquinetaDialog />
    <MaquinetaParearDialog />
    <MaquinetaJuntarDialog @juntada="juntada" />
  </q-page>
</template>
