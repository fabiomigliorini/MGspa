<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataDiaSemana } from '@components/formatters'
import { somaDias } from '@components/utils/datas'
import { escalaStore } from 'stores/escala'
import { nomeCurto, segundaDaSemana, textoHorario, textoSemana } from 'src/utils/escala'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import DialogDia from 'components/escala/DialogDia.vue'
import DialogDiaria from 'components/escala/DialogDiaria.vue'

// Escala de folgas — o dia (doc-10): quem está em cada unidade, hora a hora.
// Cada linha abre o dia do colaborador (ou a diária).

const route = useRoute()
const sEscala = escalaStore()

const data = computed(() => String(route.params.data || ''))

const dados = computed(() => (sEscala.dia?.data === data.value ? sEscala.dia : null))

const titulo = computed(() => {
  const dia = formataDiaSemana(data.value, false)
  return `${dia.charAt(0).toUpperCase()}${dia.slice(1)}, ${formataData(data.value, 0)}`
})

const subtitulo = computed(() => {
  const partes = [`Semana de ${textoSemana(segundaDaSemana(data.value))}`]
  if (dados.value?.feriado) partes.push(dados.value.feriado)
  return partes.join(' · ')
})

const anterior = computed(() => ({ name: 'escalaDia', params: { data: somaDias(data.value, -1) } }))
const proximo = computed(() => ({ name: 'escalaDia', params: { data: somaDias(data.value, 1) } }))
const voltar = computed(() => ({
  name: 'escalaSemana',
  params: { inicio: segundaDaSemana(data.value) },
}))

const carregar = () => sEscala.carregarDia(data.value)

// --- linha do tempo ---

const paraMinutos = (hhmm) => {
  const [h, m] = String(hhmm).split(':').map(Number)
  return h * 60 + m
}

const todosTrechos = computed(() =>
  (dados.value?.unidades || []).flatMap((u) =>
    u.setores.flatMap((s) => s.pessoas.flatMap((p) => p.trechos)),
  ),
)

const todasBatidas = computed(() =>
  (dados.value?.unidades || []).flatMap((u) =>
    u.setores.flatMap((s) => s.pessoas.flatMap((p) => p.batidas || [])),
  ),
)

// Da hora cheia do primeiro horário à hora cheia depois do último
const limites = (horarios) => {
  const minutos = horarios.map(paraMinutos)
  if (!minutos.length) return null
  const ini = Math.floor(Math.min(...minutos) / 60)
  const fim = Math.ceil(Math.max(...minutos) / 60)
  return { ini, fim: Math.max(fim, ini + 1) }
}

// O previsto na escala; a régua cresce para caber a batida fora dele
const faixa = computed(
  () => limites([...todosTrechos.value.flat(), ...todasBatidas.value]) || { ini: 7, fim: 20 },
)

const horas = computed(() => {
  const lista = []
  for (let h = faixa.value.ini; h < faixa.value.fim; h++) lista.push(h)
  return lista
})

const largura = computed(() => (faixa.value.fim - faixa.value.ini) * 60)

const posicao = (minutos) => ((minutos - faixa.value.ini * 60) / largura.value) * 100

const estiloTrecho = ([ini, fim]) => {
  const a = posicao(paraMinutos(ini))
  const b = posicao(paraMinutos(fim))
  return { left: `${a}%`, width: `${b - a}%`, top: '4px', height: '24px', lineHeight: '24px' }
}

// Largura da régua na tela, medida no cabeçalho (todas as linhas têm a mesma)
const larguraRegua = ref(0)
const pxPorHora = computed(() => (larguraRegua.value / largura.value) * 60)

// O texto da barra é o que cabe nela: o horário inteiro, só o início ou nada
// (o horário inteiro está na janela do dia). Larguras medidas no text-caption.
const textoTrecho = ([ini, fim]) => {
  if (!larguraRegua.value) return `${ini}–${fim}`
  const px = ((paraMinutos(fim) - paraMinutos(ini)) / 60) * pxPorHora.value
  if (px >= 86) return `${ini}–${fim}`
  if (px >= 40) return ini
  return ''
}

const estiloHora = (h) => ({ left: `${posicao(h * 60)}%`, width: `${100 / horas.value.length}%` })

// Régua estreita: a hora aparece de duas em duas, ou de três em três, para não encavalar
const passoHora = computed(() =>
  larguraRegua.value ? Math.max(1, Math.ceil(30 / pxPorHora.value)) : 1,
)
const mostraHora = (h) => h % passoHora.value === 0

// Quem está na loja: se o número de dois dígitos não cabe, vai só nas horas do cabeçalho;
// o 0 e o 1 (em laranja) vão em todas, para não esconder hora com a loja vazia
const mostraNaLoja = (h, n) =>
  n !== null && (!larguraRegua.value || pxPorHora.value >= 18 || mostraHora(h) || n <= 1)

// Marquinha de cada batida do relógio sobre a régua
const estiloBatida = (hora) => ({
  left: `calc(${posicao(paraMinutos(hora))}% - 1px)`,
  top: 0,
  bottom: 0,
  width: '3px',
  borderRadius: '2px',
  boxShadow: '0 0 0 1px white',
})

// Quantos estão na unidade no meio de cada hora; fora do previsto da própria unidade, nada
// (a régua é a mesma para todas, mas a loja que fecha às 18h não fica com 0 até as 22h)
const naLoja = (u) => {
  const prevista = limites(u.setores.flatMap((s) => s.pessoas.flatMap((p) => p.trechos)).flat())
  return horas.value.map((h) => {
    if (!prevista || h < prevista.ini || h >= prevista.fim) return null
    const meio = h * 60 + 30
    return u.setores.reduce(
      (total, s) =>
        total +
        s.pessoas.filter((p) =>
          p.trechos.some(([a, b]) => paraMinutos(a) <= meio && paraMinutos(b) > meio),
        ).length,
      0,
    )
  })
}

const totalAfastados = computed(() =>
  (dados.value?.unidades || []).reduce((t, u) => t + u.afastados.length, 0),
)

const textoPorUnidade = (campo) =>
  (dados.value?.unidades || [])
    .filter((u) => (Array.isArray(u[campo]) ? u[campo].length : 0))
    .map((u) => `${u.descricao} ${u[campo].length}`)
    .join(' · ')

const trabalhamPorUnidade = computed(() =>
  (dados.value?.unidades || [])
    .map((u) => ({ u, n: u.setores.reduce((t, s) => t + s.pessoas.length, 0) }))
    .filter((x) => x.n)
    .map((x) => `${x.u.descricao} ${x.n}`)
    .join(' · '),
)

const nomesDiarias = computed(() =>
  (dados.value?.unidades || [])
    .flatMap((u) => u.setores.flatMap((s) => s.pessoas.filter((p) => p.diaria)))
    .map((p) => nomeCurto(p.nome))
    .join(', '),
)

// --- janelas ---

const dialogDia = ref(false)
const codcolaboradorAberto = ref(null)
const dialogDiaria = ref(false)
const diariaAberta = ref(null)
const inicialDiaria = ref({})

const abrir = (p) => {
  if (p.diaria) {
    diariaAberta.value = p.registro
    dialogDiaria.value = true
    return
  }
  codcolaboradorAberto.value = p.codcolaborador
  dialogDia.value = true
}

const abrirFolga = (f) => {
  codcolaboradorAberto.value = f.codcolaborador
  dialogDia.value = true
}

const novaDiaria = (u) => {
  diariaAberta.value = null
  inicialDiaria.value = { data: data.value, codunidadenegocio: u.codunidadenegocio }
  dialogDiaria.value = true
}

watch(data, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Escala de Folgas</span>
    </template>

    <template #botaoVoltar>
      <q-btn flat dense round :to="voltar" icon="arrow_back" aria-label="Voltar" />
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <CabecalhoEscala
            :titulo="titulo"
            :subtitulo="subtitulo"
            :anterior="anterior"
            :proximo="proximo"
          />

          <div v-if="!dados && sEscala.carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <template v-else-if="dados">
            <!-- RESUMO -->
            <div class="row q-col-gutter-md q-mb-md">
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Trabalham</div>
                  <div class="text-h6">{{ dados.resumo.trabalham }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ trabalhamPorUnidade || 'ninguém' }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Folgam</div>
                  <div class="text-h6">{{ dados.resumo.folgam }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoPorUnidade('folgam') || 'ninguém' }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Diárias</div>
                  <div class="text-h6">{{ dados.resumo.diarias }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ nomesDiarias || 'nenhuma' }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Afastados</div>
                  <div class="text-h6">{{ totalAfastados }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoPorUnidade('afastados') || 'ninguém' }}
                  </div>
                </q-card>
              </div>
            </div>

            <MgEmptyState v-if="!dados.unidades.length" icon="event_busy">
              Ninguém na escala neste dia
            </MgEmptyState>

            <!-- UNIDADES -->
            <q-card
              v-for="u in dados.unidades"
              :key="u.codunidadenegocio"
              bordered
              flat
              class="q-mb-md"
            >
              <q-item-label header class="row items-center no-wrap">
                <span>
                  {{ u.descricao }}
                  <span class="text-caption text-grey-7 q-ml-sm">
                    {{ u.abre ? 'abre' : 'fechada' }} ·
                    <template v-if="u.semana?.status === 'P'">publicada</template>
                    <template v-else-if="u.semana?.status === 'R'">rascunho</template>
                    <template v-else>sem escala</template>
                  </span>
                </span>
                <q-space />
                <q-btn
                  v-if="u.podeeditar"
                  flat
                  dense
                  round
                  size="sm"
                  color="primary"
                  icon="add"
                  @click="novaDiaria(u)"
                >
                  <q-tooltip>Lançar diária</q-tooltip>
                </q-btn>
              </q-item-label>

              <div class="q-px-md q-pb-md">
                <!-- horas e quantos estão na loja -->
                <div class="row items-end no-wrap">
                  <div class="col-4 col-sm-3 text-caption text-grey-7">Na loja</div>
                  <div class="col relative-position" style="height: 36px">
                    <q-resize-observer @resize="(t) => (larguraRegua = t.width)" />
                    <div
                      v-for="(h, i) in horas"
                      :key="h"
                      class="absolute text-center text-caption"
                      :style="{ ...estiloHora(h), top: 0 }"
                    >
                      <div class="text-grey-7" :class="mostraHora(h) ? '' : 'invisible'">
                        {{ String(h).padStart(2, '0') }}h
                      </div>
                      <div
                        class="text-weight-medium"
                        :class="naLoja(u)[i] !== null && naLoja(u)[i] <= 1 ? 'text-orange-8' : ''"
                      >
                        {{ mostraNaLoja(h, naLoja(u)[i]) ? naLoja(u)[i] : '' }}
                      </div>
                    </div>
                  </div>
                  <div class="col-auto" style="width: 48px"></div>
                </div>

                <template v-for="s in u.setores" :key="s.codsetor">
                  <div class="text-weight-medium q-mt-sm">
                    <q-icon name="circle" size="10px" :color="s.cor" class="q-mr-xs" />
                    {{ s.setor }}
                  </div>
                  <div
                    v-for="p in s.pessoas"
                    :key="p.coddiaria ? 'd' + p.coddiaria : p.codcolaborador"
                    class="row items-center no-wrap cursor-pointer q-py-xs"
                    @click="abrir(p)"
                  >
                    <div class="col-4 col-sm-3 overflow-hidden q-pr-sm">
                      <div class="ellipsis">{{ p.nome }}</div>
                      <div class="text-caption text-grey-7 ellipsis">
                        {{ p.cargo }}
                        <template v-if="p.origem">· de {{ p.origem }}</template>
                        <q-icon
                          v-if="p.registro?.avisos.length"
                          name="warning"
                          color="orange-8"
                          size="16px"
                        >
                          <q-tooltip>
                            <div v-for="a in p.registro.avisos" :key="a">{{ a }}</div>
                          </q-tooltip>
                        </q-icon>
                        <q-icon v-if="p.batidaimpar" name="warning" color="orange-8" size="16px">
                          <q-tooltip>
                            {{ p.batidas.length }} batidas: falta uma entrada ou saída
                          </q-tooltip>
                        </q-icon>
                      </div>
                    </div>
                    <div
                      class="col relative-position bg-grey-1 rounded-borders"
                      style="height: 32px"
                    >
                      <div
                        v-for="(t, i) in p.trechos"
                        :key="i"
                        class="absolute rounded-borders text-white text-caption text-center ellipsis"
                        :class="'bg-' + (p.diaria ? 'grey-6' : s.cor)"
                        :style="estiloTrecho(t)"
                      >
                        {{ textoTrecho(t) }}
                      </div>
                      <div
                        v-for="(b, i) in p.batidas"
                        :key="'b' + i"
                        class="absolute bg-grey-10"
                        :style="estiloBatida(b)"
                      />
                      <q-tooltip>
                        <div>{{ textoHorario(p.trechos) }}</div>
                        <div v-if="p.batidas.length">Batidas: {{ p.batidas.join(' · ') }}</div>
                      </q-tooltip>
                    </div>
                    <div class="col-auto text-right text-caption text-grey-8" style="width: 48px">
                      {{ p.total }}
                    </div>
                  </div>
                </template>

                <q-separator
                  v-if="u.folgam.length || u.fora.length || u.afastados.length"
                  class="q-my-md"
                />
                <div v-if="u.folgam.length" class="text-body2">
                  <span class="text-grey-7">Folgam: </span>
                  <template v-for="(f, i) in u.folgam" :key="f.codescaladia">
                    <span class="cursor-pointer" @click="abrirFolga(f)">
                      {{ nomeCurto(f.nome) }} ({{ f.tipo === 'H' ? 'feriado' : f.setor }})<q-icon
                        v-if="f.tipo === 'F' && f.batidas.length"
                        name="warning"
                        color="orange-8"
                        size="16px"
                        class="q-ml-xs"
                      >
                        <q-tooltip>Bateu ponto na folga: {{ f.batidas.join(' · ') }}</q-tooltip>
                      </q-icon></span
                    ><template v-if="i < u.folgam.length - 1">, </template>
                  </template>
                </div>
                <div v-if="u.fora.length" class="text-body2">
                  <span class="text-grey-7">Em outra unidade:</span>
                  {{ u.fora.map((f) => `${nomeCurto(f.nome)}, no ${f.unidade}`).join('; ') }}
                </div>
                <div v-if="u.afastados.length" class="text-body2">
                  <span class="text-grey-7">Afastados:</span>
                  {{ u.afastados.map((a) => `${nomeCurto(a.nome)} (${a.motivo})`).join(', ') }}
                </div>
              </div>
            </q-card>
          </template>
        </div>

        <DialogDia
          v-model="dialogDia"
          :codcolaborador="codcolaboradorAberto"
          :data="data"
          @alterou="carregar"
        />
        <DialogDiaria
          v-model="dialogDiaria"
          :diaria="diariaAberta"
          :inicial="inicialDiaria"
          @alterou="carregar"
        />
      </q-page>
    </template>
  </MGLayout>
</template>
