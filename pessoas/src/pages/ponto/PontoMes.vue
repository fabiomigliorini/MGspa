<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataTimestamp } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import { pontoStore } from 'stores/ponto'
import { NOMES_MES, formataMinutos } from 'src/utils/escala'
import { formataSaldo, mesAntesDoPonto, mesDoPonto, mesVizinho } from 'src/utils/ponto'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import DialogFilialPonto from 'components/ponto/DialogFilialPonto.vue'
import { abrirPdf } from '@components/abrirPdf'
import { api } from 'src/services/api'

// O mês do ponto (TASK-312), de 26 a 25: todos os colaboradores com os totais e
// as pendências, por unidade. O gerente vê os das unidades da filial dele.

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const sPonto = pontoStore()

const ano = computed(() => (route.params.ano ? String(route.params.ano) : null))
const mes = computed(() => (route.params.mes ? String(route.params.mes) : null))

// Só mostra o que é deste endereço: ao trocar de mês, o anterior some até chegar o novo
const dados = computed(() => {
  const m = sPonto.mes
  if (!m || m.mes.ano !== Number(ano.value) || m.mes.mes !== Number(mes.value)) return null
  return m
})

const titulo = computed(() =>
  mes.value ? `${NOMES_MES[Number(mes.value) - 1]} de ${ano.value}` : 'Ponto',
)

const subtitulo = computed(() => {
  if (!dados.value) return ''
  const m = dados.value.mes
  const partes = [`Ponto de ${formataData(m.inicio, 0)} a ${formataData(m.fim, 0)}`]
  partes.push(m.fechado ? `fechado em ${formataTimestamp(m.fechado)}` : 'aberto')
  return partes.join(' · ')
})

// Antes do início do ponto não tem mês: a seta fica desabilitada
const vizinho = (n) => {
  if (!ano.value) return null
  const v = mesVizinho(ano.value, mes.value, n)
  return mesAntesDoPonto(v, dados.value?.mes.inicioponto) ? null : { name: 'pontoMes', params: v }
}

// --- resumo ---

const colaboradores = computed(() => dados.value?.colaboradores || [])

// O mês só fecha sem batida ímpar e sem nada a decidir
const impares = computed(() => colaboradores.value.reduce((t, c) => t + c.totais.impares, 0))
const decidir = computed(
  () => colaboradores.value.reduce((t, c) => t + c.pendencias, 0) - impares.value,
)
const semPis = computed(() => colaboradores.value.filter((c) => c.sempis))

// Por que o mês ainda não fecha; null quando fecha
const naoFecha = computed(() => {
  if (!dados.value) return null
  if (dados.value.mes.fim >= hoje()) {
    return `O mês só fecha depois do dia ${formataData(dados.value.mes.fim, 0)}`
  }
  if (impares.value || decidir.value) return 'O mês tem batida ímpar ou decisão pendente'
  return null
})

// --- por unidade, na ordem da escala ---

const unidades = computed(() => {
  const ret = []
  for (const c of colaboradores.value) {
    let u = ret[ret.length - 1]
    if (!u || u.codunidadenegocio !== c.codunidadenegocio) {
      u = { codunidadenegocio: c.codunidadenegocio, unidade: c.unidade, colaboradores: [] }
      ret.push(u)
    }
    u.colaboradores.push(c)
  }
  return ret
})

const rotaColaborador = (c) => ({
  name: 'pontoColaborador',
  params: { ano: ano.value, mes: mes.value, codcolaborador: c.codcolaborador },
})

// Trabalhado 120h de 168h · banco +2h · extra 3h · 1 falta · atraso 0h30
const textoTotais = (c) => {
  if (!c.bateponto) return 'Não bate ponto'
  const t = c.totais
  const partes = [`Trabalhado ${formataMinutos(t.trabalhado)} de ${formataMinutos(t.carga)}`]
  if (c.bancohoras) partes.push(`banco ${formataSaldo(t.banco)}`)
  if (t.extra60) partes.push(`extra ${formataMinutos(t.extra60)}`)
  if (t.extra110 + t.dobro) partes.push(`domingo e feriado ${formataMinutos(t.extra110 + t.dobro)}`)
  if (t.faltas) partes.push(t.faltas === 1 ? '1 falta' : `${t.faltas} faltas`)
  if (t.atrasofolha) partes.push(`atraso ${formataMinutos(t.atrasofolha)}`)
  return partes.join(' · ')
}

// --- relatório do contador, AEJ, fechar e reabrir: só o RH ---

// a mesma escolha da filial (o empregador) serve aos dois: 'contador' ou 'aej'
const dialogFilial = ref(false)
const escolha = ref('contador')
const escolherFilial = (para) => {
  escolha.value = para
  dialogFilial.value = true
}

const filialEscolhida = (f) => {
  if (escolha.value === 'aej') {
    sPonto.baixarAej(ano.value, mes.value, f.codfilial)
    return
  }
  abrirPdf(
    api,
    `v1/ponto/${ano.value}/${mes.value}/relatorio/${f.codfilial}`,
    {},
    {
      title: `Ponto para o contador · ${f.filial}`,
    },
  )
}

const fechar = () => {
  $q.dialog({
    title: 'Fechar o mês do ponto',
    message:
      'Fechado, nada do mês muda: batida, abono, DSR e as decisões do dia. O RH reabre para corrigir.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Fechar o mês', color: 'primary', flat: true },
  }).onOk(async () => {
    if (await sPonto.fechar(ano.value, mes.value)) carregar()
  })
}

const reabrir = () => {
  $q.dialog({
    title: 'Reabrir o mês do ponto',
    message: 'Reaberto, a apuração volta a ser calculada na hora, e o relatório sai de novo.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Reabrir', color: 'primary', flat: true },
  }).onOk(async () => {
    if (await sPonto.reabrir(ano.value, mes.value)) carregar()
  })
}

const carregar = () => {
  if (!ano.value || !mes.value) {
    const m = mesDoPonto(hoje())
    router.replace({ name: 'pontoMes', params: mesVizinho(m.ano, m.mes, 0) })
    return
  }
  sPonto.carregarMes(ano.value, mes.value)
}

watch(() => route.fullPath, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Ponto</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <CabecalhoEscala
            :titulo="titulo"
            :subtitulo="subtitulo"
            :anterior="vizinho(-1)"
            :proximo="vizinho(1)"
          >
            <template v-if="dados?.rh">
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="print"
                :disable="!dados.mes.fechado"
                @click="escolherFilial('contador')"
              >
                <q-tooltip>
                  {{
                    dados.mes.fechado
                      ? 'Relatório do contador'
                      : 'Relatório do contador: sai com o mês fechado'
                  }}
                </q-tooltip>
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
                v-if="dados.mes.fechado"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="lock_open"
                :disable="sPonto.salvando"
                @click="reabrir()"
              >
                <q-tooltip>Reabrir o mês</q-tooltip>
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
                <q-tooltip>{{ naoFecha || 'Fechar o mês' }}</q-tooltip>
              </q-btn>
            </template>
          </CabecalhoEscala>

          <div v-if="!dados && sPonto.carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <template v-else-if="dados">
            <!-- RESUMO -->
            <div class="row q-col-gutter-md q-mb-md">
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Situação</div>
                  <div class="text-h6" :class="dados.mes.fechado ? 'text-positive' : ''">
                    {{ dados.mes.fechado ? 'Fechado' : 'Aberto' }}
                  </div>
                  <div class="text-caption text-grey-7">
                    {{ colaboradores.length }} colaboradores
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Batidas ímpares</div>
                  <div class="text-h6" :class="impares ? 'text-negative' : ''">{{ impares }}</div>
                  <div class="text-caption text-grey-7">falta entrada ou saída</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Falta decidir</div>
                  <div class="text-h6" :class="decidir ? 'text-orange-8' : ''">{{ decidir }}</div>
                  <div class="text-caption text-grey-7">domingo e feriado, diária, DSR</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Sem PIS</div>
                  <div class="text-h6" :class="semPis.length ? 'text-orange-8' : ''">
                    {{ semPis.length }}
                  </div>
                  <div class="text-caption text-grey-7">batem ponto sem o PIS no cadastro</div>
                </q-card>
              </div>
            </div>

            <!-- SEM PIS: a batida do relógio não casa com ninguém -->
            <q-card v-if="semPis.length" bordered flat class="q-mb-md">
              <q-item-label header>Batem ponto e estão sem PIS no cadastro</q-item-label>
              <q-list separator>
                <q-item
                  v-for="c in semPis"
                  :key="c.codcolaborador"
                  :to="{ name: 'pessoaView', params: { id: c.codpessoa } }"
                >
                  <q-item-section avatar>
                    <q-icon name="badge" color="orange-8" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ c.fantasia }}</q-item-label>
                    <q-item-label caption>{{ c.unidade }} · {{ c.cargo }}</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>

            <MgEmptyState v-if="!colaboradores.length" icon="schedule">
              Nenhum colaborador no mês
            </MgEmptyState>

            <!-- UNIDADES -->
            <q-card v-for="u in unidades" :key="u.codunidadenegocio" bordered flat class="q-mb-md">
              <q-item-label header class="row items-center no-wrap">
                {{ u.unidade }}
                <q-badge rounded color="grey-6" :label="u.colaboradores.length" class="q-ml-xs" />
              </q-item-label>
              <q-list separator>
                <q-item
                  v-for="c in u.colaboradores"
                  :key="c.codcolaborador"
                  :to="rotaColaborador(c)"
                >
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ c.fantasia }}</q-item-label>
                    <q-item-label caption class="ellipsis">
                      {{ [c.cargo, c.setor].filter(Boolean).join(' · ') }}
                    </q-item-label>
                    <q-item-label caption :class="c.bateponto ? '' : 'text-grey-5'">
                      {{ textoTotais(c) }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section v-if="c.pendencias" side>
                    <q-badge
                      color="orange-8"
                      :label="c.pendencias === 1 ? '1 pendência' : `${c.pendencias} pendências`"
                    />
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </template>

          <DialogFilialPonto
            v-if="ano"
            v-model="dialogFilial"
            :ano="ano"
            :mes="mes"
            :titulo="escolha === 'aej' ? 'AEJ' : 'Relatório do contador'"
            :icone="escolha === 'aej' ? 'gavel' : 'print'"
            @filial="filialEscolhida"
          />
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
