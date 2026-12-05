<script setup>
// Conciliação do portador banco (TASK-301), no lugar do resumo e dos lançamentos do período: uma
// linha do tempo por dia, o extrato do banco à esquerda e o razão à direita. O que casou fica na
// mesma faixa, ligado; o que falta fica em laranja, com a caixinha para marcar. Marca linhas dos
// dois lados e concilia quando a soma bate; a diferença vira o lançamento que fecha a soma
// (tarifa, taxa, rendimento, ajuste ou transferência com o investimento). O que não se casa
// (crédito de cartão) se ignora.
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelect from '@components/MgSelect.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import {
  formataNumero,
  formataData,
  formataDataCompleta,
  formataTimestamp,
} from '@components/formatters'
import { api } from 'src/services/api'
import { notifyError, notifySuccess } from 'src/utils/notify'
import { useConciliacaoStore } from 'src/stores/conciliacaoStore'
import { portadorTipoLabel } from 'src/constants/portadorTipo'
import LinhaExtrato from './LinhaExtrato.vue'
import LinhaRazao from './LinhaRazao.vue'

const props = defineProps({
  codportador: { type: Number, required: true },
  // o período da aba: 'YYYY-MM-DD'
  de: { type: String, required: true },
  ate: { type: String, required: true },
})

const $q = useQuasar()
const store = useConciliacaoStore()
const { tela, portador, salvando, extratos, movimentos } = storeToRefs(store)

// ---- carregar: o período vem da aba ----
watch(
  () => [props.codportador, props.de, props.ate],
  ([cod, de, ate]) => {
    store.codportador = cod
    store.de = de
    store.ate = ate
    store.carregar()
  },
  { immediate: true },
)

// ---- filtros ----
const valor = ref(null)
const soPendentes = ref(false)

const bateValor = (l) =>
  valor.value === null || valor.value === '' || Math.abs(l.valor) === Math.abs(Number(valor.value))

// pendente: nem conciliada, nem ignorada, nem antes do início do razão, nem fora do período
const pendenteExtrato = (l) => !l.codconciliacao && !l.ignorado && !l.antes && !l.fora
const pendenteRazao = (l) => !l.codconciliacao && !l.fora

const conciliacao = (cod) => (tela.value?.conciliacoes ?? []).find((c) => c.codconciliacao === cod)
const saldoDia = (dia) => (tela.value?.saldos ?? []).find((s) => s.dia === dia)

// ---- a linha do tempo ----
// Cada dia tem as linhas soltas (pendentes; e as ignoradas e as de antes do razão, em cinza) e
// os pares conciliados. O par fica no dia da linha mais nova do extrato e traz a linha de fora
// do período que faz parte dele, para aparecer inteiro.
const dias = computed(() => {
  if (!tela.value) return []
  const mapa = new Map()
  const dia = (d) => {
    if (!mapa.has(d)) mapa.set(d, { dia: d, extratos: [], movimentos: [], pares: [] })
    return mapa.get(d)
  }
  const pares = new Map()
  const par = (cod) => {
    if (!pares.has(cod)) pares.set(cod, { codconciliacao: cod, extratos: [], movimentos: [] })
    return pares.get(cod)
  }

  for (const l of tela.value.extratos) {
    if (l.codconciliacao) par(l.codconciliacao).extratos.push(l)
    else if (!l.fora && bateValor(l) && (!soPendentes.value || pendenteExtrato(l)))
      dia(l.transacao).extratos.push(l)
  }
  for (const l of tela.value.movimentos) {
    if (l.codconciliacao) par(l.codconciliacao).movimentos.push(l)
    else if (!l.fora && bateValor(l)) dia(l.transacao.slice(0, 10)).movimentos.push(l)
  }
  if (!soPendentes.value) {
    for (const p of pares.values()) {
      const linhas = [...p.extratos, ...p.movimentos]
      if (!linhas.some(bateValor) || linhas.every((l) => l.fora)) continue
      const d = p.extratos.length
        ? p.extratos
            .map((l) => l.transacao)
            .sort()
            .at(-1)
        : p.movimentos.map((l) => l.transacao.slice(0, 10)).sort()[0]
      dia(d).pares.push({ ...p, total: p.extratos.reduce((t, l) => t + Number(l.valor), 0) })
    }
  }

  return [...mapa.values()]
    .sort((a, b) => (a.dia < b.dia ? -1 : 1))
    .map((d) => {
      const extenso = formataDataCompleta(d.dia)
      // cada evento é uma linha do tempo: a linha solta do extrato, a do razão ou o par
      const eventos = [
        ...d.extratos.map((l) => ({
          chave: `e${l.codextratobancario}`,
          hora: horaExtrato(l),
          extrato: l,
        })),
        ...d.movimentos.map((l) => ({
          chave: `m${l.codportadormovimento}`,
          hora: l.transacao,
          razao: l,
        })),
        ...d.pares.map((p) => ({
          chave: `c${p.codconciliacao}`,
          hora: [...p.extratos.map(horaExtrato), ...p.movimentos.map((l) => l.transacao)].sort()[0],
          par: p,
        })),
      ].sort((a, b) => (a.hora < b.hora ? -1 : a.hora > b.hora ? 1 : 0))
      return {
        ...d,
        eventos,
        titulo: extenso.charAt(0).toUpperCase() + extenso.slice(1),
        pendentes:
          d.extratos.filter(pendenteExtrato).length + d.movimentos.filter(pendenteRazao).length,
        saldo: saldoDia(d.dia),
      }
    })
})

// a hora do extrato, para pôr em ordem: quando o dinheiro andou ou o dia do banco
const horaExtrato = (l) => l.movimento ?? `${l.transacao} 00:00:00`

// o ponto do trilho da linha solta: laranja se falta casar, check azul se marcada
const pendenteEv = (ev) => (ev.extrato ? pendenteExtrato(ev.extrato) : pendenteRazao(ev.razao))
const marcadoEv = (ev) =>
  ev.extrato
    ? extratos.value.includes(ev.extrato.codextratobancario)
    : movimentos.value.includes(ev.razao.codportadormovimento)

// ---- ações ----
const podeConciliar = computed(() => store.temMarcado && store.diferenca === 0)
const podeIgnorar = computed(() => extratos.value.length > 0 && movimentos.value.length === 0)

function desfazer(codconciliacao) {
  $q.dialog({
    title: 'Desfazer a conciliação',
    message: 'As linhas do extrato e os lançamentos voltam para as pendentes.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Desfazer', color: 'primary', flat: true },
  }).onOk(() => store.desfazer(codconciliacao))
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
  await store.carregar()
}

// ---- diferença ----
const dialogDiferenca = ref(false)
const tipo = ref(null)
const codportadoroutro = ref(null)
const observacoes = ref('')

const TIPOS = [
  { value: 'tarifa', label: 'Tarifa' },
  { value: 'taxa', label: 'Taxa' },
  { value: 'rendimento', label: 'Rendimento' },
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
  <template v-if="tela">
    <!-- Resumo -->
    <div class="row q-col-gutter-md q-mb-md">
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Extrato pendente</div>
          <div class="text-h6">{{ tela.resumo.extratoPendente }}</div>
          <div class="text-caption text-grey-7">
            R$ {{ formataNumero(tela.resumo.extratoPendenteValor) }}
          </div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Razão pendente</div>
          <div class="text-h6">{{ tela.resumo.razaoPendente }}</div>
          <div class="text-caption text-grey-7">
            R$ {{ formataNumero(tela.resumo.razaoPendenteValor) }}
          </div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Conciliações</div>
          <div class="text-h6">{{ tela.resumo.conciliacoes }}</div>
          <div class="text-caption text-grey-7">no período</div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Ignoradas</div>
          <div class="text-h6">{{ tela.resumo.ignoradas }}</div>
          <div class="text-caption text-grey-7">
            {{ tela.resumo.antes }} antes de {{ formataData(tela.inicio) }}
          </div>
        </q-card>
      </div>
    </div>

    <!-- Extrato × razão: a linha do tempo -->
    <q-card flat bordered class="q-mb-md">
      <q-card-section class="row items-center q-col-gutter-sm q-pb-sm">
        <div class="col-6 col-sm-3">
          <MgInputValor v-model="valor" label="Valor" clearable />
        </div>
        <div class="col-6 col-sm-auto">
          <q-toggle v-model="soPendentes" label="Só pendentes" />
        </div>
        <q-space />
        <div class="col-auto">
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
            <q-tooltip
              >Conciliar automático: mesmo valor e mesma data, um só de cada lado</q-tooltip
            >
          </q-btn>
        </div>
      </q-card-section>

      <MgEmptyState v-if="!dias.length" icon="receipt_long" plain>Nada no período.</MgEmptyState>
      <template v-else>
        <!-- cabeçalho das colunas: o mesmo esqueleto da linha, para alinhar -->
        <div class="row no-wrap text-caption text-grey-7 q-px-md">
          <div class="col q-px-sm">Extrato do banco</div>
          <div style="width: 32px" />
          <div class="col q-px-sm">Razão</div>
        </div>

        <div v-for="d in dias" :key="d.dia" class="q-px-md q-pb-sm">
          <!-- o dia -->
          <div class="row items-center no-wrap q-pt-md q-pb-xs">
            <div class="text-body2 text-weight-bold text-grey-9">{{ d.titulo }}</div>
            <q-space />
            <q-badge
              v-if="d.pendentes"
              outline
              color="orange-9"
              :label="`${d.pendentes} ${d.pendentes === 1 ? 'pendente' : 'pendentes'}`"
            />
            <q-icon v-else name="check_circle" color="green-7" size="18px">
              <q-tooltip>Tudo conciliado</q-tooltip>
            </q-icon>
            <span v-if="d.saldo" class="text-caption text-grey-7 q-ml-md">
              saldo do banco R$ {{ formataNumero(d.saldo.saldobancario) }}
              <q-tooltip>
                razão
                {{ d.saldo.saldorazao === null ? '—' : 'R$ ' + formataNumero(d.saldo.saldorazao) }}
                <template v-if="d.saldo.diferenca !== null">
                  · diferença R$ {{ formataNumero(d.saldo.diferenca) }}
                </template>
              </q-tooltip>
            </span>
          </div>

          <!-- os eventos: extrato à esquerda, o trilho no meio, razão à direita -->
          <div
            v-for="(ev, i) in d.eventos"
            :key="ev.chave"
            class="row no-wrap rounded-borders"
            :class="ev.par ? 'bg-green-1 q-my-xs' : ''"
          >
            <div class="col q-py-xs" style="min-width: 0">
              <template v-if="ev.par">
                <LinhaExtrato
                  v-for="l in ev.par.extratos"
                  :key="l.codextratobancario"
                  :l="l"
                  :dia="d.dia"
                />
              </template>
              <LinhaExtrato
                v-else-if="ev.extrato"
                :l="ev.extrato"
                :dia="d.dia"
                :marcavel="pendenteExtrato(ev.extrato)"
                :marcado="extratos.includes(ev.extrato.codextratobancario)"
                @alternar="store.alternarExtrato(ev.extrato.codextratobancario)"
                @voltar="store.ignorar([ev.extrato.codextratobancario], false)"
              />
            </div>

            <!-- trilho: o par ligado; o que falta, um ponto laranja; marcado, o check azul -->
            <div class="column items-center no-wrap" style="width: 32px">
              <div style="width: 2px; height: 8px" :class="i && !ev.par ? 'bg-grey-3' : ''" />
              <q-btn
                v-if="ev.par"
                flat
                round
                size="sm"
                :color="conciliacao(ev.par.codconciliacao)?.automatica ? 'teal-8' : 'green-8'"
                icon="link"
                @click="desfazer(ev.par.codconciliacao)"
              >
                <q-tooltip>
                  {{ conciliacao(ev.par.codconciliacao)?.automatica ? 'Automático' : 'Conciliado' }}
                  <template v-if="conciliacao(ev.par.codconciliacao)">
                    por {{ conciliacao(ev.par.codconciliacao).usuariocriacao }} em
                    {{ formataTimestamp(conciliacao(ev.par.codconciliacao).criacao) }}
                  </template>
                  · R$ {{ formataNumero(ev.par.total) }} · clique para desfazer
                </q-tooltip>
              </q-btn>
              <q-icon v-else-if="marcadoEv(ev)" name="check_circle" color="blue-7" size="16px" />
              <q-icon
                v-else
                name="circle"
                :color="pendenteEv(ev) ? 'orange-7' : 'grey-4'"
                size="10px"
                class="q-my-xs"
              />
              <div
                class="col"
                style="width: 2px; min-height: 8px"
                :class="i < d.eventos.length - 1 && !ev.par ? 'bg-grey-3' : ''"
              />
            </div>

            <div class="col q-py-xs" style="min-width: 0">
              <template v-if="ev.par">
                <LinhaRazao
                  v-for="l in ev.par.movimentos"
                  :key="l.codportadormovimento"
                  :l="l"
                  :dia="d.dia"
                />
              </template>
              <LinhaRazao
                v-else-if="ev.razao"
                :l="ev.razao"
                :dia="d.dia"
                :marcavel="pendenteRazao(ev.razao)"
                :marcado="movimentos.includes(ev.razao.codportadormovimento)"
                @alternar="store.alternarMovimento(ev.razao.codportadormovimento)"
              />
            </div>
          </div>
        </div>
      </template>
    </q-card>
    <!-- espaço para a barra das marcadas não cobrir o fim da lista -->
    <div v-if="store.temMarcado" style="height: 96px" />
  </template>

  <!-- Marcadas: as somas, a diferença e as ações -->
  <q-page-sticky v-if="store.temMarcado" position="bottom" expand>
    <div class="full-width q-pa-md" style="max-width: 1086px; margin: auto">
      <q-card bordered flat>
        <q-card-section class="row items-center q-py-sm q-col-gutter-sm">
          <div class="col-12 col-sm text-caption text-grey-8">
            Extrato {{ formataNumero(store.somaExtrato) }} ({{ extratos.length }}) · Razão
            {{ formataNumero(store.somaRazao) }} ({{ movimentos.length }}) ·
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
