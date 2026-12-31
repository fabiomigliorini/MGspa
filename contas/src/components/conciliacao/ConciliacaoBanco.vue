<script setup>
// Conciliação do portador banco (TASK-301), no lugar do resumo e dos lançamentos do período: uma
// linha do tempo só, do mais novo para o mais antigo, de 100 em 100 linhas ao rolar (TASK-390; o
// placar de conciliadas e pendentes é o do período inteiro), com a hora, o trilho com o ícone e as
// linhas ligadas, cada evento com o razão à
// esquerda e o extrato do banco à direita. O que casou fica lado a lado no mesmo evento (ícone
// verde, clica para desfazer); o pendente fica com o ícone laranja; o ignorado, cinza. Tudo
// aparece, sem abas. O seletor Razão | Extrato escolhe por qual data a linha do tempo se
// organiza (cada lado tem a sua data). Cada lado tem o saldo corrente depois de cada linha.
// Clicar na linha abre o detalhe; o ícone ao lado do valor marca a pendente para conciliar.
// Marca dos dois lados e concilia quando a soma bate; a diferença vira o lançamento que fecha a
// soma. Fechar o período recusa se faltar conciliar (o servidor).
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgSelect from '@components/MgSelect.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import {
  formataNumero,
  formataDataCompleta,
  formataTimestamp,
  formataCnpjCpf,
} from '@components/formatters'
import { hoje, fimMes, somaMeses } from '@components/utils/datas'
import { periodoStore } from '@components/stores/periodoStore'
import { api } from 'src/services/api'
import { notifyError, notifySuccess } from '@components/notify'
import { useConciliacaoStore } from 'src/stores/conciliacaoStore'
import { portadorTipoLabel } from 'src/constants/portadorTipo'
import LinhaConciliacao from './LinhaConciliacao.vue'

const props = defineProps({
  codportador: { type: Number, required: true },
  // o período da aba: 'YYYY-MM-DD'
  de: { type: String, required: true },
  ate: { type: String, required: true },
})

const $q = useQuasar()
const store = useConciliacaoStore()
const { tela, portador, salvando, extratos, movimentos, versao } = storeToRefs(store)
const sPeriodo = periodoStore()
const { periodo, gestor } = storeToRefs(sPeriodo)

// ---- carregar: o período vem da aba ----
watch(
  () => [props.codportador, props.de, props.ate],
  ([cod, de, ate]) => {
    store.codportador = cod
    store.de = de
    store.ate = ate
    store.carregar(true)
  },
  { immediate: true },
)

// mais dias, ao rolar
async function carregarMais(index, done) {
  const ok = await store.carregarMais()
  done(!ok || !store.temMais)
}

// ---- a ordem: pela data do razão (padrão) ou pela do extrato ----
const ordem = ref('razao')
const mostrarSaldo = computed(() => $q.screen.gt.xs)

// pendente: nem conciliada, nem ignorada, nem antes do início da conciliação, nem fora do período
const pendenteExtrato = (l) => !l.codconciliacao && !l.ignorado && !l.antes && !l.fora
const pendenteRazao = (l) => !l.codconciliacao && !l.fora

// a data de cada lado, para pôr em ordem: o extrato, quando o dinheiro andou (o movimento) ou o
// dia do banco; o razão, a transação
const quandoExtrato = (l) => l.movimento ?? `${l.transacao} 00:00:00`
const quandoRazao = (l) => l.transacao

// ---- o resumo: o período inteiro, não só os dias que já estão na tela ----
const resumo = computed(() => {
  const r = tela.value?.resumo
  const total = r?.extratoTotal ?? 0
  const conciliadas = r?.extratoConciliado ?? 0
  return {
    total,
    conciliadas,
    pendentes: r ? r.extratoPendente + r.razaoPendente : 0,
    progresso: total ? conciliadas / total : 1,
  }
})

// ---- a linha do tempo ----
// Evento: o casamento (as linhas dos dois lados) ou a linha solta. O casamento traz as linhas de
// fora do período que fazem parte dele, para aparecer inteiro; elas não entram no saldo.
const dias = computed(() => {
  if (!tela.value) return []
  const pares = new Map()
  const par = (cod) => {
    if (!pares.has(cod)) pares.set(cod, { codconciliacao: cod, extratos: [], movimentos: [] })
    return pares.get(cod)
  }
  const eventos = []
  for (const l of tela.value.extratos) {
    if (l.codconciliacao) par(l.codconciliacao).extratos.push(l)
    else if (!l.fora)
      eventos.push({ chave: `e${l.codextratobancario}`, extratos: [l], movimentos: [] })
  }
  for (const l of tela.value.movimentos) {
    if (l.codconciliacao) par(l.codconciliacao).movimentos.push(l)
    else if (!l.fora)
      eventos.push({ chave: `m${l.codportadormovimento}`, extratos: [], movimentos: [l] })
  }
  for (const p of pares.values()) eventos.push({ chave: `c${p.codconciliacao}`, ...p })

  // quando o evento acontece: a primeira linha do lado da ordem, dentro do período; sem ela, a
  // do outro lado
  const datas = (ls, f) =>
    ls
      .filter((l) => !l.fora)
      .map(f)
      .sort()
  for (const ev of eventos) {
    const e = datas(ev.extratos, quandoExtrato)
    const r = datas(ev.movimentos, quandoRazao)
    ev.quando = (ordem.value === 'razao' ? (r[0] ?? e[0]) : (e[0] ?? r[0])) ?? ''
  }
  eventos.sort((a, b) => (a.quando < b.quando ? -1 : a.quando > b.quando ? 1 : 0))

  // o saldo corrente de cada lado, do mais antigo para o mais novo; a tela mostra do mais novo
  // para o mais antigo (o evento e as linhas dentro dele)
  let saldoR = tela.value.saldoInicial?.razao ?? 0
  let saldoE = tela.value.saldoInicial?.banco ?? 0
  const arred = (v) => Math.round(v * 100) / 100
  for (const ev of eventos) {
    ev.razao = [...ev.movimentos]
      .sort((a, b) => (quandoRazao(a) < quandoRazao(b) ? -1 : 1))
      .map((l) => ({ l, saldo: l.fora ? null : (saldoR = arred(saldoR + l.valor)) }))
      .reverse()
    ev.extrato = [...ev.extratos]
      .sort((a, b) => (quandoExtrato(a) < quandoExtrato(b) ? -1 : 1))
      .map((l) => ({ l, saldo: l.fora ? null : (saldoE = arred(saldoE + l.valor)) }))
      .reverse()
  }
  const ret = []
  for (const ev of eventos.reverse()) {
    const dia = ev.quando.slice(0, 10)
    if (ret.at(-1)?.dia !== dia) {
      const extenso = formataDataCompleta(dia)
      ret.push({ dia, titulo: extenso.charAt(0).toUpperCase() + extenso.slice(1), eventos: [] })
    }
    ret.at(-1).eventos.push(ev)
  }
  return ret
})

// a hora do evento: vazia quando o extrato não tem a hora do movimento
const hora = (ev) => (ev.quando.slice(11, 16) === '00:00' ? '' : ev.quando.slice(11, 16))

// o ícone do trilho: conciliado, ignorado, antes do início da conciliação ou pendente
const estado = (ev) => {
  if (ev.codconciliacao) return 'ok'
  const l = ev.extratos[0]
  if (l?.antes) return 'antes'
  if (l?.ignorado) return 'ign'
  return 'pend'
}
const AVATAR = {
  ok: { cor: 'green-1', texto: 'green-8', icone: 'link' },
  pend: { cor: 'amber-2', texto: 'amber-9', icone: 'link_off' },
  ign: { cor: 'grey-2', texto: 'grey-5', icone: 'block' },
  antes: { cor: 'grey-2', texto: 'grey-5', icone: 'history' },
}
const conciliacao = (cod) => (tela.value?.conciliacoes ?? []).find((c) => c.codconciliacao === cod)

function clicarTrilho(ev) {
  const e = estado(ev)
  if (e === 'ok') desfazer(ev.codconciliacao)
  else if (e === 'ign') store.ignorar([ev.extratos[0].codextratobancario], false)
}

// ---- as linhas: o texto de cada lado ----
const ddmm = (d) => `${d.slice(8, 10)}/${d.slice(5, 7)}`
// no BB o complemento começa com "31/10 09:49 04470451000143 NOME": fica só o nome
const nomeExtrato = (l) =>
  (l.observacoes || '')
    .replace(/^\d{2}\/\d{2}(\s+\d{2}:\d{2})?\s*/, '')
    .replace(/^\d{11,14}\s*/, '')
    .trim()
const tituloExtrato = (l) => l.historico || l.observacoes || 'Sem histórico'
const captionExtrato = (l, dia) => {
  const partes = []
  const nome = l.historico ? nomeExtrato(l) : ''
  if (nome) partes.push(nome)
  if (l.movimento) {
    const h = l.movimento.slice(11, 16)
    partes.push(l.movimento.slice(0, 10) === dia ? h : `${ddmm(l.movimento)} ${h}`)
  }
  if (l.transacao !== dia) partes.push(`dia do banco ${ddmm(l.transacao)}`)
  if (l.ignorado) partes.push(`ignorada por ${l.usuarioignorado}`)
  if (l.antes) partes.push('antes do início da conciliação')
  return partes.join(' · ')
}
const captionRazao = (l, dia) => {
  const partes = []
  if (l.detalhe) partes.push(l.detalhe)
  if (l.transacao.slice(0, 10) !== dia)
    partes.push(`${ddmm(l.transacao)} ${l.transacao.slice(11, 16)}`)
  if (l.estado === 'P') partes.push('a confirmar')
  return partes.join(' · ')
}
const rotaRazao = (l) =>
  l.codpagamento ? { name: 'pagamento-detalhe', params: { id: l.codpagamento } } : null

// ---- detalhe ----
const detalheExtrato = ref(null)
const detalheRazao = ref(null)
const dialogExtrato = ref(false)
const dialogRazao = ref(false)
function abrirExtrato(l) {
  detalheExtrato.value = l
  dialogExtrato.value = true
}
function abrirRazao(l) {
  detalheRazao.value = l
  dialogRazao.value = true
}

// ---- ações ----
const podeConciliar = computed(() => store.temMarcado && store.diferenca === 0)
const podeIgnorar = computed(() => extratos.value.length > 0 && movimentos.value.length === 0)

function desfazer(codconciliacao) {
  const c = conciliacao(codconciliacao)
  $q.dialog({
    title: 'Desfazer a conciliação',
    message:
      (c ? `Conciliado por ${c.usuariocriacao} em ${formataTimestamp(c.criacao)}. ` : '') +
      'As linhas do extrato e do razão voltam para as pendentes.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Desfazer', color: 'primary', flat: true },
  }).onOk(() => store.desfazer(codconciliacao))
}

// ---- fechar e reabrir o período (o servidor recusa se faltar conciliar) ----
const fechado = computed(() => periodo.value?.situacao === 'fechado')
const dialogCorte = ref(false)
const corte = ref(null)
function fechar() {
  if (!periodo.value.corrente) return fecharCorte()
  corte.value = fimMes(somaMeses(hoje(), -1))
  dialogCorte.value = true
}
async function fecharCorte() {
  if (await sPeriodo.fecharCorte(periodo.value.corrente ? corte.value : null)) {
    dialogCorte.value = false
  }
}
function reabrir() {
  $q.dialog({
    title: 'Reabrir',
    message: 'O período volta a aceitar lançamentos. Continuar?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Reabrir', color: 'primary', flat: true },
  }).onOk(() => sPeriodo.reabrir())
}

// o extrato do BB pela API, mês a mês do período
const buscandoApi = ref(false)
async function consultarApiBB() {
  buscandoApi.value = true
  try {
    let registros = 0
    let falhas = 0
    for (let m = props.de.slice(0, 7); m <= props.ate.slice(0, 7); ) {
      const [ano, mes] = m.split('-').map(Number)
      const { data } = await api.get(`v1/portador/${props.codportador}/consulta-extrato`, {
        params: { ano, mes },
      })
      registros += data.registros
      falhas += data.falhas
      m = mes === 12 ? `${ano + 1}-01` : `${ano}-${String(mes + 1).padStart(2, '0')}`
    }
    notifySuccess(`Importados ${registros} registros com ${falhas} falhas`)
  } catch (e) {
    notifyError(e, 'Erro ao consultar a API do banco')
  } finally {
    buscandoApi.value = false
  }
  await store.carregar(true)
}

// ---- diferença ----
const dialogDiferenca = ref(false)
const tipo = ref(null)
const codportadoroutro = ref(null)
const observacoes = ref('')

// tarifa, taxa e rendimento saíram (TASK-363): ficam para quando a conciliação for pensada
const TIPOS = [
  { value: 'ajuste', label: 'Ajuste' },
  { value: 'transferencia', label: 'Transferência' },
]
const tiposDiferenca = computed(() =>
  TIPOS.map((t) =>
    t.value === 'transferencia' && !portador.value?.transferencia?.length
      ? { ...t, disable: true, motivo: 'Nenhum investimento ou conta vinculada a este portador' }
      : t,
  ),
)
const opcoesOutro = computed(() =>
  (portador.value?.transferencia ?? []).map((p) => ({
    value: p.codportador,
    label: p.portador,
    caption: portadorTipoLabel(p.tipo),
  })),
)

function abrirDiferenca() {
  tipo.value = null
  codportadoroutro.value = opcoesOutro.value.length === 1 ? opcoesOutro.value[0].value : null
  observacoes.value = ''
  dialogDiferenca.value = true
}

async function lancarDiferenca() {
  const ok = await store.lancarDiferenca(
    tipo.value,
    tipo.value === 'transferencia' ? codportadoroutro.value : null,
    observacoes.value,
  )
  if (ok) dialogDiferenca.value = false
}
</script>

<template>
  <q-card v-if="tela" flat bordered class="q-mb-md">
    <!-- resumo: quanto já casou, a ordem e as ações -->
    <q-card-section class="row items-center q-col-gutter-sm">
      <div class="col-12 col-sm">
        <div>
          <span class="text-subtitle1">
            {{ resumo.conciliadas }} de {{ resumo.total }} conciliadas
          </span>
          <span class="text-caption text-grey-7"> · {{ resumo.pendentes }} pendentes</span>
        </div>
        <q-linear-progress
          :value="resumo.progresso"
          color="green-7"
          track-color="grey-3"
          size="4px"
          rounded
          class="q-mt-xs"
          style="max-width: 320px"
        />
      </div>
      <div class="col-12 col-sm-auto row items-center justify-end no-wrap q-gutter-x-sm">
        <q-btn-toggle
          v-model="ordem"
          no-caps
          unelevated
          size="sm"
          toggle-color="primary"
          color="white"
          text-color="grey-8"
          class="q-mr-sm"
          style="border: 1px solid #e0e0e0"
          :options="[
            { label: 'Razão', value: 'razao' },
            { label: 'Extrato', value: 'extrato' },
          ]"
        />
        <q-btn
          v-if="portador.codbanco === 1"
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="cloud_download"
          :loading="buscandoApi"
          @click="consultarApiBB"
        >
          <q-tooltip>Buscar o extrato na API do banco</q-tooltip>
        </q-btn>
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="auto_fix_high"
          :loading="salvando"
          @click="store.automatico()"
        >
          <q-tooltip>Conciliar automático: mesmo valor e mesma data, um só de cada lado</q-tooltip>
        </q-btn>
        <template v-if="gestor && periodo">
          <q-btn
            v-if="!fechado"
            flat
            no-caps
            color="primary"
            icon="lock"
            label="Fechar"
            :loading="sPeriodo.salvando"
            @click="fechar"
          />
          <q-btn
            v-else
            flat
            no-caps
            color="grey-8"
            icon="lock_reset"
            label="Reabrir"
            :loading="sPeriodo.salvando"
            @click="reabrir"
          />
        </template>
      </div>
    </q-card-section>

    <q-infinite-scroll :key="versao" :offset="250" @load="carregarMais">
      <MgEmptyState v-if="!dias.length" icon="receipt_long" plain>Nada no período.</MgEmptyState>
      <q-card-section v-else class="q-pt-none">
        <!-- cabeçalho das colunas: o mesmo esqueleto da linha, para alinhar -->
        <div class="row no-wrap text-caption text-grey-7">
          <div style="width: 92px" />
          <div class="row no-wrap q-px-sm" style="flex: 1 1 0; min-width: 0">
            <div class="col">Razão</div>
            <div class="text-right" style="width: 96px">Valor</div>
            <div style="width: 32px" />
            <div v-if="mostrarSaldo" class="text-right" style="width: 96px">Saldo</div>
          </div>
          <div class="row no-wrap q-px-sm" style="flex: 1 1 0; min-width: 0">
            <div class="col">Extrato do banco</div>
            <div class="text-right" style="width: 96px">Valor</div>
            <div style="width: 32px" />
            <div v-if="mostrarSaldo" class="text-right" style="width: 96px">Saldo</div>
          </div>
        </div>

        <div v-for="d in dias" :key="d.dia" class="q-mt-sm">
          <div class="text-caption text-weight-bold text-grey-8 q-py-xs">{{ d.titulo }}</div>

          <div v-for="(ev, i) in d.eventos" :key="ev.chave" class="row no-wrap">
            <!-- hora -->
            <div
              class="row items-center justify-end text-caption text-grey-7 q-pr-sm"
              style="width: 48px; height: 58px"
            >
              {{ hora(ev) }}
            </div>

            <!-- trilho: o estado do evento, ligado ao anterior e ao próximo do dia -->
            <div class="column items-center no-wrap" style="width: 36px">
              <div style="width: 2px; height: 11px" :class="i ? 'bg-grey-3' : ''" />
              <q-btn
                round
                unelevated
                size="13px"
                :color="AVATAR[estado(ev)].cor"
                :text-color="AVATAR[estado(ev)].texto"
                :icon="AVATAR[estado(ev)].icone"
                :class="estado(ev) === 'ok' || estado(ev) === 'ign' ? '' : 'no-pointer-events'"
                @click="clicarTrilho(ev)"
              >
                <q-tooltip v-if="estado(ev) === 'ok'">
                  Conciliado
                  <template v-if="conciliacao(ev.codconciliacao)">
                    por {{ conciliacao(ev.codconciliacao).usuariocriacao }} em
                    {{ formataTimestamp(conciliacao(ev.codconciliacao).criacao) }}
                  </template>
                  · clique para desfazer
                </q-tooltip>
                <q-tooltip v-else-if="estado(ev) === 'ign'">
                  Ignorada · clique para voltar para as pendentes
                </q-tooltip>
              </q-btn>
              <div
                class="col"
                style="width: 2px; min-height: 11px"
                :class="i < d.eventos.length - 1 ? 'bg-grey-3' : ''"
              />
            </div>

            <!-- razão à esquerda, extrato à direita -->
            <div class="q-pl-sm q-mb-xs" style="flex: 1 1 0; min-width: 0">
              <LinhaConciliacao
                v-for="r in ev.razao"
                :key="r.l.codportadormovimento"
                :titulo="r.l.texto"
                :caption="captionRazao(r.l, d.dia)"
                :valor="r.l.valor"
                :saldo="r.saldo"
                :mostrar-saldo="mostrarSaldo"
                :cinza="r.l.fora"
                :marcavel="pendenteRazao(r.l)"
                :marcado="movimentos.includes(r.l.codportadormovimento)"
                :to="rotaRazao(r.l)"
                @marcar="store.alternarMovimento(r.l.codportadormovimento)"
                @abrir="abrirRazao(r.l)"
              />
            </div>
            <div class="q-pl-sm q-mb-xs" style="flex: 1 1 0; min-width: 0">
              <LinhaConciliacao
                v-for="e in ev.extrato"
                :key="e.l.codextratobancario"
                :titulo="tituloExtrato(e.l)"
                :caption="captionExtrato(e.l, d.dia)"
                :valor="e.l.valor"
                :saldo="e.saldo"
                :mostrar-saldo="mostrarSaldo"
                :cinza="!!(e.l.ignorado || e.l.antes || e.l.fora)"
                :marcavel="pendenteExtrato(e.l)"
                :marcado="extratos.includes(e.l.codextratobancario)"
                @marcar="store.alternarExtrato(e.l.codextratobancario)"
                @abrir="abrirExtrato(e.l)"
              />
            </div>
          </div>
        </div>
      </q-card-section>

      <template #loading>
        <div class="row justify-center q-my-md">
          <q-spinner-dots color="primary" size="32px" />
        </div>
      </template>
    </q-infinite-scroll>
  </q-card>
  <!-- espaço para a barra das marcadas não cobrir o fim da lista -->
  <div v-if="store.temMarcado" style="height: 96px" />

  <!-- Marcadas: as somas, a diferença e as ações -->
  <q-page-sticky v-if="store.temMarcado" position="bottom" expand>
    <div class="full-width q-pa-md" style="max-width: 1086px; margin: auto">
      <q-card bordered flat>
        <q-card-section class="row items-center q-py-sm q-col-gutter-sm">
          <div class="col-12 col-sm text-caption text-grey-8">
            Razão {{ formataNumero(store.somaRazao) }} ({{ movimentos.length }}) · Extrato
            {{ formataNumero(store.somaExtrato) }} ({{ extratos.length }}) ·
            <span :class="store.diferenca === 0 ? 'text-green-8' : 'text-red-8'">
              diferença {{ formataNumero(store.diferenca) }}
            </span>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <q-btn flat no-caps color="grey-8" label="Limpar" @click="store.limpar()" />
            <q-btn
              v-if="podeIgnorar"
              flat
              no-caps
              color="grey-8"
              label="Ignorar"
              :loading="salvando"
              @click="store.ignorar(extratos, true)"
            />
            <q-btn
              v-if="store.diferenca !== 0"
              flat
              no-caps
              color="primary"
              label="Lançar a diferença"
              @click="abrirDiferenca"
            />
            <q-btn
              flat
              no-caps
              color="primary"
              label="Conciliar"
              :disable="!podeConciliar"
              :loading="salvando"
              @click="store.casar()"
            />
          </div>
        </q-card-section>
      </q-card>
    </div>
  </q-page-sticky>

  <!-- Detalhe da linha do extrato: a linha do OFX inteira -->
  <q-dialog v-model="dialogExtrato">
    <q-card v-if="detalheExtrato" flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">Linha do extrato</q-item-label>
      <q-separator inset />
      <q-list class="col scroll">
        <q-item>
          <q-item-section avatar><q-icon name="description" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>{{ detalheExtrato.historico || '—' }}</q-item-label>
            <q-item-label caption>Histórico</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar><q-icon name="notes" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>{{ detalheExtrato.observacoes || '—' }}</q-item-label>
            <q-item-label caption>Complemento</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar><q-icon name="event" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>{{
              detalheExtrato.transacao.split('-').reverse().join('/')
            }}</q-item-label>
            <q-item-label caption>Dia do banco</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar><q-icon name="schedule" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>
              {{ detalheExtrato.movimento ? formataTimestamp(detalheExtrato.movimento) : '—' }}
            </q-item-label>
            <q-item-label caption>Quando o dinheiro andou</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar><q-icon name="tag" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>{{ detalheExtrato.numero || '—' }}</q-item-label>
            <q-item-label caption>Documento</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar><q-icon name="badge" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>
              {{ detalheExtrato.cpfcnpj ? formataCnpjCpf(detalheExtrato.cpfcnpj) : '—' }}
            </q-item-label>
            <q-item-label caption>CPF/CNPJ da contrapartida</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar><q-icon name="payments" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label :class="detalheExtrato.valor < 0 ? 'text-red-8' : 'text-green-8'">
              {{ formataNumero(detalheExtrato.valor) }}
            </q-item-label>
            <q-item-label caption>Valor</q-item-label>
          </q-item-section>
        </q-item>
        <q-item v-if="detalheExtrato.ignorado">
          <q-item-section avatar><q-icon name="block" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>
              {{ detalheExtrato.usuarioignorado }} em
              {{ formataTimestamp(detalheExtrato.ignorado) }}
            </q-item-label>
            <q-item-label caption>Ignorada</q-item-label>
          </q-item-section>
        </q-item>
      </q-list>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="primary" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <!-- Detalhe do lançamento do razão sem pagamento (ajuste, transferência) -->
  <q-dialog v-model="dialogRazao">
    <q-card v-if="detalheRazao" flat style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">Lançamento do razão</q-item-label>
      <q-separator inset />
      <q-list>
        <q-item>
          <q-item-section avatar><q-icon name="description" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>{{ detalheRazao.texto }}</q-item-label>
            <q-item-label caption>Lançamento</q-item-label>
          </q-item-section>
        </q-item>
        <q-item v-if="detalheRazao.detalhe">
          <q-item-section avatar><q-icon name="notes" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>{{ detalheRazao.detalhe }}</q-item-label>
            <q-item-label caption>Detalhe</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar><q-icon name="event" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label>{{ formataTimestamp(detalheRazao.transacao) }}</q-item-label>
            <q-item-label caption>Data</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar><q-icon name="payments" color="grey-6" /></q-item-section>
          <q-item-section>
            <q-item-label :class="detalheRazao.valor < 0 ? 'text-red-8' : 'text-green-8'">
              {{ formataNumero(detalheRazao.valor) }}
            </q-item-label>
            <q-item-label caption>Valor</q-item-label>
          </q-item-section>
        </q-item>
      </q-list>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="primary" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <!-- banco: fechar com corte (padrão: último dia do mês anterior) -->
  <q-dialog v-model="dialogCorte">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="fecharCorte">
        <q-item-label header class="text-h6">Fechar com corte</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="text-caption text-grey-7 q-mb-sm">
            O que caiu depois do corte vai para o período seguinte.
          </div>
          <MgInputData v-model="corte" label="Corte" autofocus :rules="[(v) => !!v]" />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Fechar" color="primary" type="submit" :loading="sPeriodo.salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <!-- Lançar a diferença: o lançamento entra no casamento e fecha a soma -->
  <q-dialog v-model="dialogDiferenca">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="lancarDiferenca">
        <q-item-label header class="text-h6">Lançar a diferença</q-item-label>
        <q-separator inset />
        <q-card-section class="text-caption text-grey-7 q-pb-none">
          R$ {{ formataNumero(Math.abs(store.diferenca)) }}
          {{ store.diferenca < 0 ? 'saíram' : 'entraram' }} na conta sem lançamento. O lançamento é
          feito na data da linha mais nova marcada e já entra na conciliação.
        </q-card-section>
        <q-card-section class="row q-col-gutter-md">
          <div class="col-12">
            <MgSelect
              v-model="tipo"
              :options="tiposDiferenca"
              emit-value
              map-options
              label="O que é"
              autofocus
              :rules="[(v) => !!v || 'Obrigatório']"
            >
              <template #option="{ itemProps, opt }">
                <q-item v-bind="itemProps">
                  <q-item-section>
                    <q-item-label>{{ opt.label }}</q-item-label>
                    <q-item-label v-if="opt.motivo" caption>{{ opt.motivo }}</q-item-label>
                  </q-item-section>
                </q-item>
              </template>
            </MgSelect>
          </div>
          <div v-if="tipo === 'transferencia'" class="col-12">
            <MgSelect
              v-model="codportadoroutro"
              :options="opcoesOutro"
              emit-value
              map-options
              :label="store.diferenca < 0 ? 'Para' : 'De'"
              :rules="[(v) => !!v || 'Obrigatório']"
            />
          </div>
          <div class="col-12">
            <MgInput
              v-model="observacoes"
              label="Observação"
              maxlength="300"
              :rules="
                tipo === 'ajuste' ? [(v) => (v || '').trim().length >= 3 || 'Diga o motivo'] : []
              "
            />
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Lançar" color="primary" type="submit" :loading="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
