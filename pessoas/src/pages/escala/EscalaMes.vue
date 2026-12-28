<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataNumero, formataTimestamp } from '@components/formatters'
import { abrirPdf } from '@components/abrirPdf'
import { hoje, somaDias } from '@components/utils/datas'
import { api } from 'src/services/api'
import { escalaStore } from 'stores/escala'
import { pontoStore } from 'stores/ponto'
import { NOMES_MES, textoDia, textoSemana } from 'src/utils/escala'
import { corSaldo, formataHora, formataSaldo, textoPeriodo } from 'src/utils/ponto'
import { useUnidadeEscala } from 'src/composables/useUnidadeEscala'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import AbasUnidade from 'components/escala/AbasUnidade.vue'
import DialogRodizio from 'components/escala/DialogRodizio.vue'
import DialogCientesPendentes from 'components/escala/DialogCientesPendentes.vue'
import DialogMontarMes from 'components/escala/DialogMontarMes.vue'
import DialogExcluirMes from 'components/escala/DialogExcluirMes.vue'
import DialogFilialPonto from 'components/ponto/DialogFilialPonto.vue'

// Escala e ponto — o mês (doc-10, TASK-316): o mês é o período do RH (tblperiodo). Uma aba
// por unidade, uma coluna por semana, as folgas de cada um com o domingo junto (5x2 são
// duas) e, embaixo das folgas, o que o ponto achou na semana; à direita, o banco, a extra e
// as faltas. Daqui se navega para a semana e para o colaborador, sem sair da aba.

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const sEscala = escalaStore()
const sPonto = pontoStore()

// /escala/{codunidade}/{codperiodo}; sem o período no endereço, o de hoje
const codperiodo = computed(() => Number(route.params.codperiodo) || null)

const dados = computed(() =>
  sEscala.mes?.periodo?.codperiodo === codperiodo.value ? sEscala.mes : null,
)
const periodo = computed(() => dados.value?.periodo || null)

const { codunidade, unidade, escolher, rotaMes, rotaSemana } = useUnidadeEscala(
  () => dados.value?.unidades,
  'mes',
  codperiodo,
)

// o nome do mês é o do fim do período: 26/11 a 25/12 é dezembro
const titulo = computed(() => {
  const fim = periodo.value?.fim
  if (!fim) return 'Ponto e Escala'
  return `${NOMES_MES[Number(fim.slice(5, 7)) - 1]} de ${fim.slice(0, 4)}`
})
const subtitulo = computed(() => {
  const p = periodo.value
  if (!p) return ''
  if (!p.ponto) return `${textoPeriodo(p)} · antes do ponto`
  return `${textoPeriodo(p)} · ${p.fechado ? `ponto fechado em ${formataTimestamp(p.fechado)}` : 'ponto aberto'}`
})
const anterior = computed(() => (periodo.value?.anterior ? rotaMes(periodo.value.anterior) : null))
const proximo = computed(() => (periodo.value?.seguinte ? rotaMes(periodo.value.seguinte) : null))

const carregar = async () => {
  if (!codperiodo.value) {
    const cod = await sPonto.periodoAtual()
    if (cod) router.replace({ name: 'escalaMes', params: { ...route.params, codperiodo: cod } })
    return
  }
  const ret = await sEscala.carregarMes(codperiodo.value)
  if (ret?.periodo?.ponto) sPonto.carregarPeriodo(codperiodo.value)
}

// --- apagar, montar e publicar, por unidade ---

const dialogExcluir = ref(false)
const unidadeExcluir = ref(null)
const excluirUnidade = (u) => {
  unidadeExcluir.value = u
  dialogExcluir.value = true
}

const excluido = (ret) => {
  $q.notify({
    color: 'green-5',
    message: ret.excluidas
      ? `${ret.excluidas} ${ret.excluidas === 1 ? 'semana apagada' : 'semanas apagadas'}`
      : 'Não havia semana em rascunho até esse dia',
  })
  carregar()
}

const dialogMontar = ref(false)
const unidadeMontar = ref(null)
const montarUnidade = (u) => {
  unidadeMontar.value = u
  dialogMontar.value = true
}

const montado = (ret) => {
  $q.notify({
    color: 'green-5',
    message: ret.montadas
      ? `${ret.montadas} ${ret.montadas === 1 ? 'semana montada' : 'semanas montadas'}`
      : 'Nenhuma semana para montar a partir desse dia',
  })
  carregar()
}

const publicarUnidade = (u) => {
  $q.dialog({
    title: 'Publicar',
    message:
      `Publica as semanas em rascunho do período em ${u.descricao}. Cada colaborador passa a ver ` +
      'a escala no Meu Painel e é pedido o ciente dele.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Publicar', flat: true },
  }).onOk(async () => {
    const ret = await sEscala.publicarMes(u.codunidadenegocio, codperiodo.value)
    if (ret) {
      $q.notify({
        color: 'green-5',
        message: ret.publicadas
          ? `${ret.publicadas} ${ret.publicadas === 1 ? 'semana publicada' : 'semanas publicadas'}`
          : 'Não havia semana em rascunho para publicar',
      })
      carregar()
    }
  })
}

// --- resumo, da unidade da aba ---

const resumo = computed(
  () =>
    unidade.value?.resumo || {
      rascunho: [],
      cientependente: [],
      acompensar: 0,
      diarias: 0,
      diariasvalor: 0,
    },
)

const rascunhoTexto = computed(() => {
  const r = resumo.value.rascunho
  if (!r.length) return 'nenhuma'
  return r.length === 1 ? textoSemana(r[0]) : `${r.length} semanas`
})

const rascunhoComplemento = computed(() => {
  const r = resumo.value.rascunho
  if (!r.length) return 'tudo publicado'
  // a convenção pede a escala com 10 dias de antecedência
  return `publicar até ${formataData(somaDias(r[0], -10), 0)}`
})

const cientePendente = computed(() => resumo.value.cientependente)

const textoNomes = (nomes) => {
  if (!nomes.length) return 'ninguém'
  if (nomes.length <= 3) return nomes.join(', ').replace(/, ([^,]*)$/, ' e $1')
  return nomes.slice(0, 2).join(', ') + ` e mais ${nomes.length - 2}`
}

// --- células ---

// as folgas da célula em pedaços que não quebram no meio, cada uma com o que vem depois dela:
// ['qua 09 e', 'dom 13'], ['qua 09,', 'sex 11 e', 'dom 13']
const pedacosFolgas = (cel) => {
  const n = cel.folgas.length
  return cel.folgas.map((f, j) => {
    if (j < n - 2) return `${f.texto},`
    return j === n - 2 ? `${f.texto} e` : f.texto
  })
}

const corCelula = (cel) => {
  if (cel.situacao === 'R') return 'text-grey-6'
  return ''
}

const dialogRodizio = ref(false)
const codcolaboradorRodizio = ref(null)
const abrirRodizio = (cod) => {
  codcolaboradorRodizio.value = cod
  dialogRodizio.value = true
}

const dialogCientes = ref(false)

// --- o ponto do período (TASK-316) ---

// O ponto de cada colaborador, do período desta tela
const pontoPorColaborador = computed(() => {
  const p = sPonto.periodo
  if (!p || p.periodo.codperiodo !== codperiodo.value) return {}
  return Object.fromEntries(p.colaboradores.map((c) => [c.codcolaborador, c]))
})
const temPonto = computed(() => !!periodo.value?.ponto)
const ponto = (c) => pontoPorColaborador.value[c.codcolaborador] || null

// Os da aba, para os cards do ponto somados na unidade
const pontosDaAba = computed(() =>
  (unidade.value?.setores || [])
    .flatMap((s) => s.colaboradores)
    .map(ponto)
    .filter(Boolean),
)

const soma = (lista, f) => lista.reduce((t, c) => t + (f(c) || 0), 0)

// a falta do dia e a conta atraso são as horas falta (TASK-375)
const horasFalta = (t) => (t?.faltashoras || 0) + (t?.atrasofolha || 0)

const resumoPonto = computed(() => {
  const l = pontosDaAba.value
  const extras = {}
  for (const c of l) {
    for (const [pct, min] of Object.entries(c.totais.extras || {})) {
      extras[pct] = (extras[pct] || 0) + min
    }
  }
  const decidir = {}
  for (const c of l) {
    for (const s of Object.values(c.semanas || {})) {
      for (const d of s.decidir) decidir[d.tipo] = (decidir[d.tipo] || 0) + 1
    }
  }
  const comBanco = l.filter((c) => c.banco)
  return {
    pendencias: soma(l, (c) => c.pendencias),
    impares: soma(l, (c) => c.totais.impares),
    decidir,
    banco: comBanco.length ? soma(comBanco, (c) => c.banco.saldo) : null,
    estemes: soma(comBanco, (c) => c.banco.estemes),
    mespassado: comBanco.some((c) => c.banco.mespassado !== null)
      ? soma(comBanco, (c) => c.banco.mespassado)
      : null,
    extra: soma(l, (c) => c.totais.extra),
    extras: Object.entries(extras)
      .filter(([, min]) => min > 0)
      .sort(([a], [b]) => Number(a) - Number(b)),
    faltas: soma(l, (c) => horasFalta(c.totais)),
    dsrhoras: soma(l, (c) => c.totais.dsrhoras),
  }
})

const NOMES_DECIDIR = {
  compensacao: ['domingo ou feriado', 'domingos ou feriados'],
  diaria: ['diária', 'diárias'],
}
const textoDecidir = (tipo, n) => `${n} ${NOMES_DECIDIR[tipo]?.[n === 1 ? 0 : 1] || tipo}`

// As somas do setor nas colunas do ponto
const somaSetor = (st, campo) => {
  const l = st.colaboradores.map(ponto).filter(Boolean)
  if (campo === 'banco') {
    const b = l.filter((c) => c.banco)
    return b.length ? soma(b, (c) => c.banco.saldo) : null
  }
  if (campo === 'extra') return soma(l, (c) => c.totais.extra)
  return soma(l, (c) => horasFalta(c.totais))
}

// O que o ponto achou na semana, embaixo das folgas: falta e DSR descontado em vermelho,
// os limites da lei e o que falta decidir em laranja, atestado em roxo
const achados = (c, i) => {
  const s = ponto(c)?.semanas?.[dados.value.semanas[i].inicio]
  if (!s) return []
  const ret = []
  for (const d of s.faltas) ret.push({ texto: `falta ${textoDia(d)}`, cls: 'text-negative' })
  for (const d of s.turnos) {
    ret.push({ texto: `falta de turno ${textoDia(d)}`, cls: 'text-negative' })
  }
  if (s.dsr === 'desconta') ret.push({ texto: 'DSR descontado', cls: 'text-negative' })
  for (const a of s.avisos || []) {
    ret.push({ texto: `${a.nome.toLowerCase()} ${textoDia(a.data)}`, cls: 'text-orange-8' })
  }
  for (const d of s.impares) {
    ret.push({ texto: `batida ímpar ${textoDia(d)}`, cls: 'text-orange-8', alerta: true })
  }
  for (const d of s.decidir.filter((x) => x.tipo === 'compensacao')) {
    ret.push({ texto: `Paga ou Folga ${textoDia(d.data)}`, cls: 'text-orange-8', alerta: true })
  }
  for (const d of s.decidir.filter((x) => x.tipo === 'diaria')) {
    ret.push({ texto: `decidir a diária ${textoDia(d.data)}`, cls: 'text-orange-8', alerta: true })
  }
  for (const d of s.atestados) ret.push({ texto: `atestado ${textoDia(d)}`, cls: 'text-purple-8' })
  return ret
}

const rotaColaborador = (c) => ({
  name: 'escalaColaborador',
  params: { codcolaborador: c.codcolaborador, codperiodo: codperiodo.value },
})

// --- espelhos, relatório do contador, AEJ, fechar e reabrir o ponto ---

const espelhos = (u) =>
  abrirPdf(
    api,
    `v1/ponto/periodo/${codperiodo.value}/unidade/${u.codunidadenegocio}/espelho`,
    {},
    { title: `Espelhos de ponto · ${u.descricao}` },
  )

// a mesma escolha da filial (o empregador) serve aos dois: 'contador' ou 'aej'
const dialogFilial = ref(false)
const escolha = ref('contador')
const escolherFilial = (para) => {
  escolha.value = para
  dialogFilial.value = true
}

const filialEscolhida = (f) => {
  if (escolha.value === 'aej') {
    sPonto.baixarAej(codperiodo.value, f.codfilial)
    return
  }
  abrirPdf(
    api,
    `v1/ponto/periodo/${codperiodo.value}/relatorio/${f.codfilial}`,
    {},
    { title: `Ponto para o contador · ${f.filial}` },
  )
}

// Por que o ponto do período ainda não fecha; null quando fecha (o servidor confere de novo)
const naoFecha = computed(() => {
  const p = periodo.value
  if (!p) return null
  if (p.fim >= hoje()) return `O ponto só fecha depois do dia ${formataData(p.fim, 0)}`
  if (!p.anteriorfechado) return 'Feche antes o ponto do período anterior'
  // fecha com todos os que batem ponto fechados, um a um (TASK-379)
  const abertos = Object.values(pontoPorColaborador.value)
    .filter((c) => c.bateponto && !c.fechado)
    .map((c) => c.fantasia || c.pessoa)
  if (abertos.length) return `Falta fechar o ponto de ${textoNomes(abertos)}`
  return null
})

const naoReabre = computed(() =>
  periodo.value?.seguintefechado ? 'Reabra antes o ponto do período seguinte' : null,
)

const fechar = () => {
  $q.dialog({
    title: 'Fechar o ponto do período',
    message:
      'Fechado, nada do período muda: batida, abono, DSR e as decisões do dia. ' +
      'O RH reabre para corrigir.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Fechar o ponto', color: 'primary', flat: true },
  }).onOk(async () => {
    if (await sPonto.fechar(codperiodo.value)) carregar()
  })
}

const reabrir = () => {
  $q.dialog({
    title: 'Reabrir o ponto do período',
    message: 'Os colaboradores continuam fechados: reabra o ponto de quem precisar corrigir.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Reabrir', color: 'primary', flat: true },
  }).onOk(async () => {
    if (await sPonto.reabrir(codperiodo.value)) carregar()
  })
}

watch(codperiodo, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Ponto e Escala</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <CabecalhoEscala
            :titulo="titulo"
            :subtitulo="subtitulo"
            :anterior="anterior"
            :proximo="proximo"
          >
            <template v-if="temPonto && unidade?.podeeditar">
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="print"
                @click="espelhos(unidade)"
              >
                <q-tooltip>Espelhos de ponto de {{ unidade.descricao }}</q-tooltip>
              </q-btn>
            </template>
            <template v-if="temPonto && sPonto.periodo?.rh">
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="summarize"
                @click="escolherFilial('contador')"
              >
                <q-tooltip>Relatório do contador</q-tooltip>
              </q-btn>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="gavel"
                :loading="sPonto.baixando"
                @click="escolherFilial('aej')"
              >
                <q-tooltip>AEJ da Portaria 671, assinado com o certificado da filial</q-tooltip>
              </q-btn>
              <q-btn
                v-if="periodo.fechado"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="lock_open"
                :disable="sPonto.salvando || !!naoReabre"
                @click="reabrir()"
              >
                <q-tooltip>{{ naoReabre || 'Reabrir o ponto do período' }}</q-tooltip>
              </q-btn>
              <q-btn
                v-else
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="lock"
                :disable="sPonto.salvando || !!naoFecha"
                @click="fechar()"
              >
                <q-tooltip>{{ naoFecha || 'Fechar o ponto do período' }}</q-tooltip>
              </q-btn>
            </template>
          </CabecalhoEscala>

          <div v-if="!dados && sEscala.carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <template v-else-if="dados">
            <AbasUnidade
              v-if="dados.unidades.length"
              :model-value="codunidade"
              :unidades="dados.unidades"
              @update:model-value="escolher"
            />

            <!-- RESUMO -->
            <div class="row q-col-gutter-md q-mb-md">
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Rascunho</div>
                  <div
                    class="text-h6"
                    :class="resumo.rascunho.length ? 'text-orange-8' : 'text-green-7'"
                  >
                    {{ rascunhoTexto }}
                  </div>
                  <div class="text-caption text-grey-7">{{ rascunhoComplemento }}</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card
                  bordered
                  flat
                  class="q-py-sm text-center full-height cursor-pointer"
                  @click="dialogCientes = true"
                >
                  <div class="text-caption text-grey-7">Ciente pendente</div>
                  <div class="text-h6" :class="cientePendente.length ? 'text-orange-8' : ''">
                    {{ cientePendente.length }}
                  </div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoNomes(cientePendente) }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Folgas a compensar</div>
                  <div class="text-h6" :class="resumo.acompensar ? 'text-orange-8' : ''">
                    {{ resumo.acompensar }}
                  </div>
                  <div class="text-caption text-grey-7">no período</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Diárias no período</div>
                  <div class="text-h6">{{ resumo.diarias }}</div>
                  <div class="text-caption text-grey-7">
                    R$ {{ formataNumero(resumo.diariasvalor) }}
                  </div>
                </q-card>
              </div>
            </div>

            <!-- PONTO: os mesmos cards do colaborador, somados na unidade da aba -->
            <div v-if="temPonto" class="row q-col-gutter-md q-mb-md">
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Falta decidir</div>
                  <div class="text-h6" :class="resumoPonto.pendencias ? 'text-orange-8' : ''">
                    {{ resumoPonto.pendencias }}
                  </div>
                  <div v-if="resumoPonto.impares" class="text-caption text-grey-7">
                    {{ resumoPonto.impares }}
                    {{ resumoPonto.impares === 1 ? 'batida ímpar' : 'batidas ímpares' }}
                  </div>
                  <div
                    v-for="(n, tipo) in resumoPonto.decidir"
                    :key="tipo"
                    class="text-caption text-grey-7"
                  >
                    {{ textoDecidir(tipo, n) }}
                  </div>
                  <div v-if="!resumoPonto.pendencias" class="text-caption text-grey-7">
                    nada pendente
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Banco de horas</div>
                  <div class="text-h6" :class="corSaldo(resumoPonto.banco)">
                    {{ formataSaldo(resumoPonto.banco) }}
                  </div>
                  <template v-if="resumoPonto.banco !== null">
                    <div class="text-caption text-grey-7">
                      {{ formataSaldo(resumoPonto.estemes) }} este mês
                    </div>
                    <div v-if="resumoPonto.mespassado !== null" class="text-caption text-grey-7">
                      {{ formataSaldo(resumoPonto.mespassado) }} mês passado
                    </div>
                  </template>
                  <div v-else class="text-caption text-grey-7">ninguém com banco</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Hora extra</div>
                  <div class="text-h6" :class="resumoPonto.extra ? 'text-blue-8' : ''">
                    {{ formataHora(resumoPonto.extra) }}
                  </div>
                  <div
                    v-for="[pct, min] in resumoPonto.extras"
                    :key="pct"
                    class="text-caption text-grey-7"
                  >
                    {{ formataHora(min) }} {{ pct }}%
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Horas falta</div>
                  <div class="text-h6" :class="resumoPonto.faltas ? 'text-negative' : ''">
                    {{ formataHora(resumoPonto.faltas) }}
                  </div>
                  <div v-if="resumoPonto.dsrhoras" class="text-caption text-grey-7">
                    desconta {{ formataHora(resumoPonto.dsrhoras) }} DSR
                  </div>
                </q-card>
              </div>
            </div>

            <MgEmptyState v-if="!dados.unidades.length" icon="event_busy">
              Nenhum colaborador com setor no período do RH
            </MgEmptyState>

            <!-- A UNIDADE DA ABA -->
            <q-card
              v-for="u in dados.unidades.filter((x) => x === unidade)"
              :key="u.codunidadenegocio"
              bordered
              flat
              class="q-mb-md"
            >
              <q-item-label header class="row items-center no-wrap">
                <span>
                  {{ u.descricao }}
                  <span class="text-caption text-grey-7 q-ml-sm">
                    {{ u.abresabado ? 'abre sábado' : 'não abre sábado' }}
                  </span>
                </span>
                <q-space />
                <template v-if="u.podeeditar">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="delete"
                    @click="excluirUnidade(u)"
                  >
                    <q-tooltip>Apagar rascunho</q-tooltip>
                  </q-btn>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="auto_fix_high"
                    @click="montarUnidade(u)"
                  >
                    <q-tooltip>Montar rascunho</q-tooltip>
                  </q-btn>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="publish"
                    @click="publicarUnidade(u)"
                  >
                    <q-tooltip>Publicar</q-tooltip>
                  </q-btn>
                </template>
              </q-item-label>

              <q-markup-table flat wrap-cells separator="cell">
                <thead>
                  <tr>
                    <th class="text-left">Colaborador</th>
                    <th v-for="(s, i) in dados.semanas" :key="s.inicio" class="text-left">
                      <router-link :to="rotaSemana(s.inicio)" class="text-primary">
                        {{ textoSemana(s.inicio) }}
                        <q-icon name="chevron_right" />
                      </router-link>
                      <div v-if="s.de > s.inicio" class="text-caption text-grey-6">
                        do dia {{ s.de.slice(8, 10) }}
                      </div>
                      <div
                        v-else-if="s.ate < somaDias(s.inicio, 6)"
                        class="text-caption text-grey-6"
                      >
                        até o dia {{ s.ate.slice(8, 10) }}
                      </div>
                      <div v-if="u.situacao[i] === 'R'">
                        <q-badge color="orange-8" label="rascunho" />
                      </div>
                      <div v-else-if="u.situacao[i] === null" class="text-caption text-grey-6">
                        sem escala
                      </div>
                      <div v-for="f in s.feriados" :key="f.data" class="text-caption text-red-6">
                        {{ f.feriado }} {{ formataData(f.data, 0) }}
                      </div>
                    </th>
                    <th class="text-center">Folgas</th>
                    <template v-if="temPonto">
                      <th class="text-right">Banco</th>
                      <th class="text-right">Extra</th>
                      <th class="text-right">Horas falta</th>
                    </template>
                    <th class="text-center">Ciente</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="st in u.setores" :key="st.codsetor">
                    <tr class="bg-grey-1">
                      <td class="text-weight-medium">
                        <q-icon name="circle" size="10px" :color="st.cor" class="q-mr-xs" />
                        {{ st.setor }}
                      </td>
                      <td v-for="(n, i) in st.folgas" :key="i" class="text-grey-7">
                        {{ n }} {{ n === 1 ? 'folga' : 'folgas' }}
                      </td>
                      <td></td>
                      <template v-if="temPonto">
                        <td class="text-right text-grey-7 text-no-wrap">
                          {{ formataSaldo(somaSetor(st, 'banco')) }}
                        </td>
                        <td class="text-right text-grey-7 text-no-wrap">
                          {{ somaSetor(st, 'extra') ? formataHora(somaSetor(st, 'extra')) : '—' }}
                        </td>
                        <td class="text-right text-grey-7 text-no-wrap">
                          {{ somaSetor(st, 'faltas') ? formataHora(somaSetor(st, 'faltas')) : '—' }}
                        </td>
                      </template>
                      <td></td>
                    </tr>
                    <tr v-for="c in st.colaboradores" :key="c.codcolaborador">
                      <td>
                        <div class="row items-center no-wrap">
                          <div class="col">
                            <div>
                              <router-link :to="rotaColaborador(c)" class="text-primary">
                                {{ c.nome }}
                              </router-link>
                              <q-icon
                                v-if="ponto(c)?.bateponto && ponto(c).fechado"
                                name="lock"
                                size="14px"
                                color="grey-6"
                                class="q-ml-xs"
                              >
                                <q-tooltip>Ponto fechado</q-tooltip>
                              </q-icon>
                            </div>
                            <div class="text-caption text-grey-7">{{ c.cargo }}</div>
                          </div>
                          <q-btn
                            flat
                            dense
                            round
                            size="sm"
                            color="grey-7"
                            icon="sync"
                            @click="abrirRodizio(c.codcolaborador)"
                          >
                            <q-tooltip>Rodízio{{ c.grupo ? ' · ' + c.grupo : '' }}</q-tooltip>
                          </q-btn>
                        </div>
                      </td>
                      <td v-for="(cel, i) in c.semanas" :key="i" :class="corCelula(cel)">
                        <router-link
                          :to="rotaSemana(dados.semanas[i].inicio)"
                          class="block"
                          style="color: inherit; text-decoration: none"
                        >
                          <q-badge
                            v-if="cel.afastamento"
                            color="purple-5"
                            :label="cel.afastamento"
                          />
                          <span v-else-if="!cel.montada" class="text-grey-5">—</span>
                          <span v-else-if="cel.fixo" class="text-caption text-grey-6">
                            {{ cel.folgas.map((f) => f.texto.slice(0, 3)).join(' e ') }}
                          </span>
                          <template v-else>
                            <!-- a linha quebra entre uma folga e outra, nunca no meio de uma -->
                            <span v-if="cel.folgas.length" class="text-body1">
                              <span
                                v-for="(p, j) in pedacosFolgas(cel)"
                                :key="j"
                                class="inline-block text-no-wrap q-mr-xs"
                              >
                                {{ p }}
                              </span>
                            </span>
                            <span v-else class="text-body1">sem folga</span>
                            <q-icon
                              v-if="cel.alerta"
                              name="warning"
                              color="orange-8"
                              class="q-ml-xs"
                            >
                              <q-tooltip>Sem folga de segunda a sábado nesta semana</q-tooltip>
                            </q-icon>
                          </template>
                          <div
                            v-for="(a, k) in achados(c, i)"
                            :key="k"
                            class="text-caption text-no-wrap"
                            :class="a.cls"
                          >
                            <q-icon v-if="a.alerta" name="warning" size="13px" />
                            {{ a.texto }}
                          </div>
                        </router-link>
                      </td>
                      <td class="text-center text-no-wrap">
                        <span :class="c.tiradas < c.devidas ? 'text-orange-8' : ''">
                          {{ c.tiradas }} de {{ c.devidas }}
                        </span>
                      </td>
                      <template v-if="temPonto">
                        <td
                          class="text-right text-no-wrap"
                          :class="ponto(c)?.banco ? corSaldo(ponto(c).banco.saldo) : 'text-grey-5'"
                        >
                          {{ ponto(c)?.banco ? formataSaldo(ponto(c).banco.saldo) : '—' }}
                        </td>
                        <td
                          class="text-right text-no-wrap"
                          :class="ponto(c)?.totais.extra ? 'text-blue-8' : 'text-grey-5'"
                        >
                          {{ ponto(c)?.totais.extra ? formataHora(ponto(c).totais.extra) : '—' }}
                        </td>
                        <td
                          class="text-right text-no-wrap"
                          :class="horasFalta(ponto(c)?.totais) ? 'text-negative' : 'text-grey-5'"
                        >
                          {{
                            horasFalta(ponto(c)?.totais)
                              ? formataHora(horasFalta(ponto(c).totais))
                              : '—'
                          }}
                        </td>
                      </template>
                      <td class="text-center">
                        <q-icon v-if="c.ciente === 'ok'" name="check" color="green-6" size="20px" />
                        <span v-else-if="c.ciente === 'pendente'" class="text-orange-8">
                          pendente
                        </span>
                      </td>
                    </tr>
                  </template>
                </tbody>
              </q-markup-table>
            </q-card>
            <div v-if="temPonto" class="text-caption text-grey-7 q-mb-md">
              Banco, Extra e Horas falta contados até ontem. Embaixo das folgas, o que o ponto achou
              na semana: <span class="text-negative">falta e DSR descontado</span>,
              <span class="text-orange-8">o que falta decidir e os limites da lei</span>,
              <span class="text-purple-8">atestado</span>. Toque na semana para abrir a semana; no
              nome, para abrir o colaborador.
            </div>
          </template>
        </div>

        <DialogRodizio
          v-model="dialogRodizio"
          :codcolaborador="codcolaboradorRodizio"
          @alterou="carregar"
        />
        <DialogCientesPendentes
          v-model="dialogCientes"
          :semanas="dados?.semanas.map((s) => s.inicio) || []"
          :codunidadenegocio="codunidade"
        />
        <DialogMontarMes
          v-if="codperiodo"
          v-model="dialogMontar"
          :unidade="unidadeMontar"
          :codperiodo="codperiodo"
          :semanas="dados?.semanas.map((s) => s.inicio) || []"
          @montado="montado"
        />
        <DialogExcluirMes
          v-if="codperiodo"
          v-model="dialogExcluir"
          :unidade="unidadeExcluir"
          :codperiodo="codperiodo"
          :semanas="dados?.semanas.map((s) => s.inicio) || []"
          @excluido="excluido"
        />
        <DialogFilialPonto
          v-if="codperiodo"
          v-model="dialogFilial"
          :codperiodo="codperiodo"
          :titulo="escolha === 'aej' ? 'AEJ' : 'Relatório do contador'"
          :icone="escolha === 'aej' ? 'gavel' : 'summarize'"
          @filial="filialEscolhida"
        />
      </q-page>
    </template>
  </MGLayout>
</template>
