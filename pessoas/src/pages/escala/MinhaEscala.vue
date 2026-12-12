<script setup>
import { computed, onMounted, ref } from 'vue'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataDiaSemana, formataTimestamp } from '@components/formatters'
import { diasEntre, hoje } from '@components/utils/datas'
import { escalaStore } from 'stores/escala'
import { NOMES_MES, segundaDaSemana, textoDia, textoHorario, textoSemana } from 'src/utils/escala'
import DialogCiente from 'components/escala/DialogCiente.vue'
import { abrirPdf } from '@components/abrirPdf'
import { api } from 'src/services/api'
import { pontoStore } from 'stores/ponto'
import { mesDoPonto } from 'src/utils/ponto'
import PontoColaborador from 'components/ponto/PontoColaborador.vue'
import DialogCientePonto from 'components/ponto/DialogCientePonto.vue'

// Minha escala (doc-10, fase 3): o colaborador vê as próximas semanas
// publicadas e dá o ciente da publicação e de cada mudança.

const sEscala = escalaStore()

const painel = ref(null)
const carregando = ref(false)
const dialogCiente = ref(false)
const codescalaciente = ref(null)

const carregar = async () => {
  carregando.value = true
  painel.value = await sEscala.meuPainel()
  carregando.value = false
  if (painel.value && !painel.value.semcolaborador) carregarPonto()
}

// --- meu ponto (TASK-312): o mês corrente, só leitura, e o ciente do espelho ---

const sPonto = pontoStore()
const ponto = ref(null)
const mesPonto = mesDoPonto(hoje())
const dialogCientePonto = ref(false)
const codpontociente = ref(null)

const carregarPonto = async () => {
  ponto.value = await sPonto.carregarMeu(mesPonto.ano, String(mesPonto.mes).padStart(2, '0'))
}

const cientesPonto = computed(() => ponto.value?.cientespendentes || [])

const assinarPonto = (cod) => {
  codpontociente.value = cod
  dialogCientePonto.value = true
}

const espelho = () =>
  abrirPdf(
    api,
    `v1/ponto/meu/${ponto.value.mes.ano}/${String(ponto.value.mes.mes).padStart(2, '0')}/espelho`,
    {},
    { title: 'Meu espelho de ponto' },
  )

const pendentes = computed(() => (painel.value?.cientes || []).filter((c) => !c.assinado))

// o card Ciente conta os da escala e os do espelho do ponto
const faltaAssinar = computed(() => pendentes.value.length + cientesPonto.value.length)

// O ciente é por semana: o botão de assinar fica no card da semana dele
const cienteDaSemana = (s) => pendentes.value.find((c) => c.inicio === s.inicio)

const esta = segundaDaSemana(hoje())

const tituloSemana = (s) => {
  if (s.inicio === esta) return `Esta semana · ${textoSemana(s.inicio)}`
  if (diasEntre(esta, s.inicio) === 7) return `Próxima semana · ${textoSemana(s.inicio)}`
  return textoSemana(s.inicio)
}

// Cargo · setor · unidade; setor e unidade às vezes têm o mesmo nome ("Renascer")
const ondeTrabalha = computed(() => {
  const p = painel.value || {}
  return [...new Set([p.cargo, p.setor, p.unidade].filter(Boolean))].join(' · ')
})

const nomeMes = computed(() =>
  painel.value?.mes ? NOMES_MES[Number(painel.value.mes.slice(5, 7)) - 1].toLowerCase() : '',
)

const diasAteFolga = computed(() => {
  const f = painel.value?.proximafolga
  if (!f) return null
  const n = diasEntre(hoje(), f)
  if (n === 0) return 'hoje'
  if (n === 1) return 'amanhã'
  return `daqui a ${n} dias`
})

const assinar = (cod) => {
  codescalaciente.value = cod
  dialogCiente.value = true
}

const classeDia = (d) => {
  if (d.afastamento) return 'bg-purple-1'
  if (d.tipo === 'F' || d.tipo === 'H') return 'bg-green-1'
  return ''
}

onMounted(carregar)
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Minha escala</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 700px; margin: auto">
          <div v-if="!painel && carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <MgEmptyState v-else-if="painel?.semcolaborador" icon="person_off">
            Você não tem cadastro de colaborador.
          </MgEmptyState>

          <template v-else-if="painel">
            <!-- CABEÇALHO -->
            <div class="row items-center no-wrap q-mb-md">
              <q-avatar color="primary" text-color="white">
                {{ (painel.nome || '?').charAt(0) }}
              </q-avatar>
              <div class="col q-ml-md overflow-hidden">
                <div class="text-h5 ellipsis">{{ painel.nome }}</div>
                <div class="text-caption text-grey-7 ellipsis">
                  {{ ondeTrabalha }}
                </div>
              </div>
            </div>

            <!-- RESUMO -->
            <div class="row q-col-gutter-md q-mb-md">
              <div class="col-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Próxima folga</div>
                  <div class="text-h6 text-green-7">
                    {{ painel.proximafolga ? textoDia(painel.proximafolga) : '—' }}
                  </div>
                  <div class="text-caption text-grey-7">{{ diasAteFolga || 'não publicada' }}</div>
                </q-card>
              </div>
              <div class="col-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Folgas em {{ nomeMes }}</div>
                  <div class="text-h6">{{ painel.tiradas }} de {{ painel.devidas }}</div>
                  <div class="text-caption text-grey-7">com os domingos</div>
                </q-card>
              </div>
              <div class="col-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Ciente</div>
                  <div class="text-h6" :class="faltaAssinar ? 'text-orange-8' : 'text-green-7'">
                    {{ faltaAssinar ? `Falta ${faltaAssinar}` : 'Em dia' }}
                  </div>
                  <div class="text-caption text-grey-7">
                    {{ faltaAssinar ? 'assinar' : 'tudo assinado' }}
                  </div>
                </q-card>
              </div>
            </div>

            <!-- SEMANAS -->
            <q-card v-for="s in painel.semanas" :key="s.inicio" bordered flat class="q-mb-md">
              <q-item-label header class="row items-center no-wrap">
                {{ tituloSemana(s) }}
                <q-space />
                <q-badge
                  v-if="s.mudou"
                  color="orange-8"
                  :label="`mudou em ${formataData(s.mudou, 0)}`"
                />
                <q-btn
                  v-if="cienteDaSemana(s)"
                  unelevated
                  no-caps
                  size="sm"
                  color="orange-8"
                  icon="draw"
                  label="Assinar"
                  class="q-ml-sm"
                  @click="assinar(cienteDaSemana(s).codescalaciente)"
                />
              </q-item-label>
              <div v-if="!s.publicada" class="q-px-md q-pb-md text-grey-7">
                Ainda não publicada.
              </div>
              <q-list v-else separator>
                <q-item v-for="d in s.dias" :key="d.data" :class="classeDia(d)">
                  <q-item-section avatar style="min-width: 48px">
                    <div class="text-caption text-grey-7">{{ formataDiaSemana(d.data) }}</div>
                    <div class="text-h6">{{ d.data.slice(8, 10) }}</div>
                  </q-item-section>
                  <q-item-section>
                    <q-item-label v-if="d.afastamento" class="text-purple-8">
                      {{ d.afastamento }}
                    </q-item-label>
                    <q-item-label
                      v-else-if="d.tipo === 'F'"
                      class="text-green-8 text-weight-medium"
                    >
                      Folga
                    </q-item-label>
                    <q-item-label
                      v-else-if="d.tipo === 'H'"
                      class="text-green-8 text-weight-medium"
                    >
                      Feriado
                    </q-item-label>
                    <q-item-label v-else-if="d.tipo === 'T'">{{
                      textoHorario(d.horario) || 'Trabalha, sem horário'
                    }}</q-item-label>
                    <q-item-label v-else class="text-grey-6">Sem escala</q-item-label>
                    <q-item-label caption v-if="d.motivo || (d.tipo === 'T' && d.onde)">
                      {{ d.motivo || d.onde }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side v-if="d.mudou">
                    <q-badge color="orange-8" label="mudou" />
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>

            <!-- CIENTES -->
            <q-card v-if="painel.cientes.length" bordered flat class="q-mb-md">
              <q-item-label header>Meus cientes</q-item-label>
              <q-list separator>
                <q-item
                  v-for="c in painel.cientes"
                  :key="c.codescalaciente"
                  clickable
                  @click="assinar(c.codescalaciente)"
                >
                  <q-item-section avatar>
                    <q-icon
                      :name="c.assinado ? 'check' : 'schedule'"
                      :color="c.assinado ? 'green-6' : 'orange-8'"
                    />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis-2-lines">{{ c.descricao }}</q-item-label>
                    <q-item-label caption>
                      <template v-if="c.assinado"
                        >Assinado em {{ formataTimestamp(c.assinado) }}</template
                      >
                      <template v-else>Falta assinar</template>
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>

            <!-- MEU PONTO: o mês corrente, só leitura -->
            <template v-if="ponto?.colaborador.bateponto">
              <div class="row items-center no-wrap q-mt-lg q-mb-md">
                <div class="col">
                  <div class="text-h6">Meu ponto</div>
                  <div class="text-caption text-grey-7">
                    de {{ formataData(ponto.mes.inicio, 0) }} a {{ formataData(ponto.mes.fim, 0) }}
                  </div>
                </div>
                <q-btn flat dense round size="sm" color="grey-7" icon="print" @click="espelho()">
                  <q-tooltip>Espelho de ponto em PDF</q-tooltip>
                </q-btn>
              </div>

              <q-card v-if="cientesPonto.length" bordered flat class="q-mb-md">
                <q-item-label header>Ciente do espelho</q-item-label>
                <q-list separator>
                  <q-item
                    v-for="c in cientesPonto"
                    :key="c.codpontociente"
                    clickable
                    @click="assinarPonto(c.codpontociente)"
                  >
                    <q-item-section avatar>
                      <q-icon name="draw" color="orange-8" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ c.descricao }}</q-item-label>
                      <q-item-label caption>Falta assinar</q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <q-btn
                        unelevated
                        no-caps
                        size="sm"
                        color="orange-8"
                        icon="draw"
                        label="Assinar"
                      />
                    </q-item-section>
                  </q-item>
                </q-list>
              </q-card>

              <PontoColaborador :ponto="ponto" @ciente="assinarPonto" />
            </template>
          </template>
        </div>

        <DialogCientePonto
          v-model="dialogCientePonto"
          :codpontociente="codpontociente"
          meu
          @assinou="carregarPonto"
        />

        <DialogCiente
          v-model="dialogCiente"
          :codescalaciente="codescalaciente"
          @assinou="carregar"
        />
      </q-page>
    </template>
  </MGLayout>
</template>
