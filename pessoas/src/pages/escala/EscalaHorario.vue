<script setup>
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import { computed, onMounted, ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { escalaStore } from 'stores/escala'
import {
  avisosHorario,
  DIAS_GRUPO,
  faixaHorario,
  formataMinutos,
  intervalosHorario,
  minutosHorario,
  nomeCurto,
  textoHorario,
} from 'src/utils/escala'
import { useUnidadeEscala } from 'src/composables/useUnidadeEscala'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import AbasUnidade from 'components/escala/AbasUnidade.vue'
import DialogHorarioPadrao from 'components/escala/DialogHorarioPadrao.vue'
import DialogCopiarHorario from 'components/escala/DialogCopiarHorario.vue'
import DialogRodizio from 'components/escala/DialogRodizio.vue'
import DialogHorarioLoja from 'components/escala/DialogHorarioLoja.vue'

// Horário padrão (doc-10): o que o rascunho da escala usa, colaborador por colaborador, numa
// unidade (uma aba) e num dia da semana, na régua da tela do dia. Clicar na pessoa abre a janela
// dos seis dias dela; o copiar leva o horário dela para colegas da unidade.

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const sEscala = escalaStore()

// No celular cada pessoa ocupa duas linhas: nome, total e copiar em cima, a barra embaixo
const celular = computed(() => $q.screen.lt.sm)

// /escala/{codunidade}/horario/{diasemana}: 1 (segunda) a 6 (sábado)
const diasemana = computed(() => Number(route.params.diasemana) || 1)

const dados = ref(null)
const carregando = ref(false)

const { codunidade, unidade, escolher, rotaMes, rotaHorario } = useUnidadeEscala(
  () => dados.value?.unidades,
  'horario',
  diasemana,
)

const NOMES = [
  'Segunda-feira',
  'Terça-feira',
  'Quarta-feira',
  'Quinta-feira',
  'Sexta-feira',
  'Sábado',
]
const titulo = computed(() => NOMES[diasemana.value - 1])

const anterior = computed(() => (diasemana.value > 1 ? rotaHorario(diasemana.value - 1) : null))
const proximo = computed(() => (diasemana.value < 6 ? rotaHorario(diasemana.value + 1) : null))
// o mês da escala é o período do RH: sem ele, o de hoje
const voltar = computed(() => rotaMes(null))

const opcoesDia = DIAS_GRUPO.map((d) => ({ value: d.value, label: d.label.slice(0, 3) }))
const trocarDia = (d) => router.replace(rotaHorario(d))

const carregar = async () => {
  carregando.value = true
  dados.value = await sEscala.horarios()
  carregando.value = false
}

// --- linha do tempo ---

const paraMinutos = (hhmm) => {
  const [h, m] = String(hhmm).split(':').map(Number)
  return h * 60 + m
}

const trechos = (p) => p.dias?.[diasemana.value] || []

const pessoasDaAba = computed(() => (unidade.value?.setores || []).flatMap((s) => s.pessoas))

// O horário padrão da loja tem o formato do da pessoa ({ 1: [...], …, 6: [...] }): a linha da loja
// usa as mesmas barras, intervalos e total
const loja = computed(() => ({ dias: unidade.value?.loja || {} }))

// Sábado de quem não abre todo sábado: o horário vale quando abrir, na tela do dia
const lojaFechada = computed(() => diasemana.value === 6 && !unidade.value?.abresabado)

// Da hora cheia do primeiro horário do dia à hora cheia depois do último, na unidade
const faixa = computed(() =>
  faixaHorario([...trechos(loja.value), ...pessoasDaAba.value.flatMap(trechos)]),
)

const horas = computed(() => {
  const lista = []
  for (let h = faixa.value.ini; h < faixa.value.fim; h++) lista.push(h)
  return lista
})

const largura = computed(() => (faixa.value.fim - faixa.value.ini) * 60)

const posicao = (minutos) => ((minutos - faixa.value.ini * 60) / largura.value) * 100

const estiloFaixa = (a, b) => ({
  left: `${posicao(a)}%`,
  width: `${posicao(b) - posicao(a)}%`,
  top: '4px',
  height: '24px',
  lineHeight: '24px',
})

const estiloTrecho = ([ini, fim]) => estiloFaixa(paraMinutos(ini), paraMinutos(fim))

// Largura da régua na tela, medida no cabeçalho (todas as linhas têm a mesma)
const larguraRegua = ref(0)
const pxPorHora = computed(() => (larguraRegua.value / largura.value) * 60)

// O texto da barra é o que cabe nela: o horário inteiro, só o início ou nada
const textoTrecho = ([ini, fim]) => {
  if (!larguraRegua.value) return `${ini}–${fim}`
  const px = ((paraMinutos(fim) - paraMinutos(ini)) / 60) * pxPorHora.value
  if (px >= 86) return `${ini}–${fim}`
  if (px >= 40) return ini
  return ''
}

// O espaço entre um trecho e o seguinte, com o intervalo escrito se couber
const intervalos = (p) => {
  const t = trechos(p)
  return t.slice(1).flatMap((prox, i) => {
    const a = paraMinutos(t[i][1])
    const b = paraMinutos(prox[0])
    if (b <= a) return []
    const minutos = intervalosHorario([t[i], prox])[0]
    const px = ((b - a) / 60) * pxPorHora.value
    const texto = !larguraRegua.value || px >= 28 ? formataMinutos(minutos) : ''
    return [{ i, a, b, minutos, texto }]
  })
}

const estiloHora = (h) => ({ left: `${posicao(h * 60)}%`, width: `${100 / horas.value.length}%` })

// Régua estreita: a hora aparece de duas em duas, ou de três em três, para não encavalar
const passoHora = computed(() =>
  larguraRegua.value ? Math.max(1, Math.ceil(30 / pxPorHora.value)) : 1,
)
const mostraHora = (h) => h % passoHora.value === 0

// Quantos estão na unidade no meio de cada hora, pelo horário padrão do dia
const naLoja = computed(() => {
  if (!pessoasDaAba.value.some((p) => trechos(p).length)) return horas.value.map(() => null)
  return horas.value.map((h) => {
    const meio = h * 60 + 30
    return pessoasDaAba.value.filter((p) =>
      trechos(p).some(([a, b]) => paraMinutos(a) <= meio && paraMinutos(b) > meio),
    ).length
  })
})

// O número de dois dígitos que não cabe vai só nas horas do cabeçalho; o 0 e o 1 (em laranja)
// vão em todas, para não esconder hora com a loja vazia
const mostraNaLoja = (h, n) =>
  n !== null && (!larguraRegua.value || pxPorHora.value >= 18 || mostraHora(h) || n <= 1)

// --- avisos: os mesmos da janela do horário e da célula da escala ---

const avisos = (p) => avisosHorario(trechos(p))

const trechoAmarelo = (p, t) =>
  avisos(p).includes('Mais de 5h30 sem intervalo') && minutosHorario([t]) > 330

const intervaloAmarelo = (p, iv) =>
  avisos(p).includes('Almoço menor que 1 h') ||
  (avisos(p).includes('Almoço maior que 2 h') && iv.minutos > 120)

const total = (p) => (trechos(p).length ? formataMinutos(minutosHorario(trechos(p))) : '')

// --- resumo, da unidade da aba ---

const nomes = (filtro) => pessoasDaAba.value.filter(filtro).map((p) => nomeCurto(p.nome))

const textoNomes = (lista) => {
  if (!lista.length) return 'ninguém'
  if (lista.length <= 3) return lista.join(', ').replace(/, ([^,]*)$/, ' e $1')
  return lista.slice(0, 2).join(', ') + ` e mais ${lista.length - 2}`
}

const comHorario = computed(() => nomes((p) => trechos(p).length))
const semHorario = computed(() => nomes((p) => !trechos(p).length))
const comAviso = computed(() => nomes((p) => avisos(p).length))

// --- janelas ---

const aberta = ref(null)
const dialogHorario = ref(false)
const dialogCopiar = ref(false)
const dialogRodizio = ref(false)
const dialogLoja = ref(false)

const editarLoja = () => {
  if (unidade.value?.podeeditar) dialogLoja.value = true
}

const editar = (p) => {
  if (!unidade.value?.podeeditar) return
  aberta.value = p
  dialogHorario.value = true
}

// Sem trecho em nenhum dia: não há o que copiar
const semNenhum = (p) => DIAS_GRUPO.every((d) => !p.dias?.[d.value]?.length)

const copiar = (p) => {
  aberta.value = p
  dialogCopiar.value = true
}

// O mesmo rodízio da semana e do mês: o grupo, a fila e o botão de criar ou alterar o grupo
// O dia da aba é dia de folga do grupo de rodízio da pessoa: o botão do rodízio fica azul
const diaRodizio = (p) => (p.grupodias || []).includes(diasemana.value)
const tooltipRodizio = (p) => {
  if (!p.grupo) return 'Rodízio'
  if (!diaRodizio(p)) return `Rodízio · ${p.grupo}`
  return `Rodízio · ${p.grupo} · ${titulo.value.toLowerCase()} é dia de folga do grupo`
}
const rodizio = (p) => {
  aberta.value = p
  dialogRodizio.value = true
}

onMounted(carregar)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Horário Padrão</span>
    </template>

    <template #botaoVoltar>
      <MgBotaoVoltar :para="voltar" />
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <CabecalhoEscala
            :titulo="titulo"
            subtitulo="Horário padrão de cada colaborador"
            :anterior="anterior"
            :proximo="proximo"
          >
            <q-btn-toggle
              :model-value="diasemana"
              :options="opcoesDia"
              no-caps
              unelevated
              size="sm"
              color="grey-2"
              text-color="grey-8"
              toggle-color="primary"
              @update:model-value="trocarDia"
            />
          </CabecalhoEscala>

          <div v-if="!dados && carregando" class="q-pa-xl flex flex-center">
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
              <div class="col-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Com horário</div>
                  <div class="text-h6">{{ comHorario.length }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoNomes(comHorario) }}
                  </div>
                </q-card>
              </div>
              <div class="col-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Sem horário</div>
                  <div class="text-h6" :class="semHorario.length ? 'text-orange-8' : ''">
                    {{ semHorario.length }}
                  </div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoNomes(semHorario) }}
                  </div>
                </q-card>
              </div>
              <div class="col-4">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Com aviso</div>
                  <div class="text-h6" :class="comAviso.length ? 'text-orange-8' : ''">
                    {{ comAviso.length }}
                  </div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoNomes(comAviso) }}
                  </div>
                </q-card>
              </div>
            </div>

            <MgEmptyState v-if="!dados.unidades.length" icon="event_busy">
              Nenhum colaborador nas unidades
            </MgEmptyState>

            <!-- A UNIDADE DA ABA -->
            <q-card
              v-for="u in dados.unidades.filter((x) => x === unidade)"
              :key="u.codunidadenegocio"
              bordered
              flat
              class="q-mb-md"
            >
              <q-item-label header>{{ u.descricao }}</q-item-label>

              <div class="q-px-md q-pb-md">
                <!-- horas e quantos estão na loja -->
                <div class="row items-end" :class="celular ? '' : 'no-wrap'">
                  <div class="text-caption text-grey-7" :class="celular ? 'col-12' : 'col-3'">
                    Na unidade
                  </div>
                  <div
                    class="relative-position"
                    :class="celular ? 'col-12' : 'col'"
                    style="height: 36px"
                  >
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
                        :class="naLoja[i] !== null && naLoja[i] <= 1 ? 'text-orange-8' : ''"
                      >
                        {{ mostraNaLoja(h, naLoja[i]) ? naLoja[i] : '' }}
                      </div>
                    </div>
                  </div>
                  <div v-if="!celular" class="col-auto" style="width: 64px"></div>
                </div>

                <!-- o horário padrão da loja no dia da semana -->
                <div
                  class="row items-center q-py-xs"
                  :class="[celular ? '' : 'no-wrap', u.podeeditar ? 'cursor-pointer' : '']"
                  @click="editarLoja()"
                >
                  <div class="q-pr-sm overflow-hidden" :class="celular ? 'col' : 'col-3'">
                    <div class="text-weight-medium">Horário da unidade</div>
                    <div class="text-caption text-grey-7 ellipsis">
                      <template v-if="lojaFechada">não abre todo sábado</template>
                      <template v-else-if="diasemana === 6">abre todo sábado</template>
                      <template v-else>horário padrão</template>
                    </div>
                  </div>
                  <div
                    class="relative-position bg-grey-1 rounded-borders"
                    :class="celular ? 'col-12 q-mt-xs' : 'col'"
                    :style="{ height: '32px', order: celular ? 1 : 0 }"
                  >
                    <div
                      v-if="!trechos(loja).length"
                      class="absolute-full flex flex-center text-caption text-grey-6"
                    >
                      Sem horário
                    </div>
                    <div
                      v-for="iv in intervalos(loja)"
                      :key="'i' + iv.i"
                      class="absolute rounded-borders text-caption text-center ellipsis text-grey-7"
                      :style="estiloFaixa(iv.a, iv.b)"
                    >
                      {{ iv.texto }}
                    </div>
                    <div
                      v-for="(t, i) in trechos(loja)"
                      :key="i"
                      class="absolute rounded-borders text-caption text-center ellipsis"
                      :class="lojaFechada ? 'bg-grey-4 text-grey-8' : 'bg-grey-8 text-white'"
                      :style="estiloTrecho(t)"
                    >
                      {{ textoTrecho(t) }}
                    </div>
                    <q-tooltip v-if="trechos(loja).length">
                      {{ textoHorario(trechos(loja)) }}
                      <template v-if="lojaFechada"
                        >· vale no sábado em que a unidade abrir</template
                      >
                    </q-tooltip>
                  </div>
                  <div
                    class="col-auto text-right text-caption text-grey-8 ellipsis"
                    style="width: 64px"
                  >
                    {{ total(loja) }}
                  </div>
                </div>

                <template v-for="s in u.setores" :key="s.codsetor">
                  <div class="text-weight-medium q-mt-sm">
                    <q-icon name="circle" size="10px" :color="s.cor" class="q-mr-xs" />
                    {{ s.setor }}
                  </div>
                  <div
                    v-for="p in s.pessoas"
                    :key="p.codcolaborador"
                    class="row items-center q-py-xs"
                    :class="[celular ? '' : 'no-wrap', u.podeeditar ? 'cursor-pointer' : '']"
                    @click="editar(p)"
                  >
                    <div
                      class="row items-center no-wrap q-pr-sm"
                      :class="celular ? 'col' : 'col-3'"
                    >
                      <div class="col" :class="celular ? 'row items-center no-wrap' : ''">
                        <div class="ellipsis" :class="celular ? 'col-shrink' : ''">
                          <router-link
                            :to="{ name: 'pessoaView', params: { id: p.codpessoa } }"
                            class="text-primary"
                            @click.stop
                          >
                            {{ p.nome }}
                          </router-link>
                        </div>
                        <div
                          class="text-caption text-grey-7 ellipsis"
                          :class="celular ? 'col q-ml-sm' : ''"
                        >
                          {{ p.cargo }}
                          <q-icon
                            v-if="!celular && avisos(p).length"
                            name="warning"
                            color="orange-8"
                            size="16px"
                          >
                            <q-tooltip>
                              <div v-for="a in avisos(p)" :key="a">{{ a }}</div>
                            </q-tooltip>
                          </q-icon>
                        </div>
                        <!-- no celular o cargo é cortado: o aviso fica fora dele, para não sumir -->
                        <q-icon
                          v-if="celular && avisos(p).length"
                          name="warning"
                          color="orange-8"
                          size="16px"
                          class="col-auto q-ml-xs"
                        >
                          <q-tooltip>
                            <div v-for="a in avisos(p)" :key="a">{{ a }}</div>
                          </q-tooltip>
                        </q-icon>
                      </div>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        :color="diaRodizio(p) ? 'primary' : 'grey-7'"
                        icon="sync"
                        @click.stop="rodizio(p)"
                      >
                        <q-tooltip>{{ tooltipRodizio(p) }}</q-tooltip>
                      </q-btn>
                      <q-btn
                        v-if="u.podeeditar"
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="content_copy"
                        :disable="semNenhum(p)"
                        @click.stop="copiar(p)"
                      >
                        <q-tooltip
                          >Copiar o horário de {{ nomeCurto(p.nome) }} para colegas</q-tooltip
                        >
                      </q-btn>
                    </div>
                    <div
                      class="relative-position bg-grey-1 rounded-borders"
                      :class="celular ? 'col-12 q-mt-xs' : 'col'"
                      :style="{ height: '32px', order: celular ? 1 : 0 }"
                    >
                      <div
                        v-if="!trechos(p).length"
                        class="absolute-full flex flex-center text-caption text-grey-6"
                      >
                        Sem horário
                      </div>
                      <div
                        v-for="iv in intervalos(p)"
                        :key="'i' + iv.i"
                        class="absolute rounded-borders text-caption text-center ellipsis"
                        :class="
                          intervaloAmarelo(p, iv) ? 'bg-yellow-4 text-grey-10' : 'text-grey-7'
                        "
                        :style="estiloFaixa(iv.a, iv.b)"
                      >
                        {{ iv.texto }}
                      </div>
                      <div
                        v-for="(t, i) in trechos(p)"
                        :key="i"
                        class="absolute rounded-borders text-caption text-center ellipsis"
                        :class="
                          trechoAmarelo(p, t)
                            ? 'bg-yellow-6 text-grey-10'
                            : 'text-white bg-' + s.cor
                        "
                        :style="estiloTrecho(t)"
                      >
                        {{ textoTrecho(t) }}
                      </div>
                      <q-tooltip v-if="trechos(p).length">
                        {{ textoHorario(trechos(p)) }}
                      </q-tooltip>
                    </div>
                    <div
                      class="col-auto text-right text-caption text-grey-8 ellipsis"
                      style="width: 64px"
                    >
                      {{ total(p) }}
                    </div>
                  </div>
                </template>
              </div>
            </q-card>
          </template>
        </div>

        <DialogHorarioPadrao
          v-model="dialogHorario"
          :codcolaborador="aberta?.codcolaborador || 0"
          :dias="aberta?.dias"
          :nome="aberta?.nome || ''"
          @salvou="carregar"
        />
        <DialogCopiarHorario
          v-model="dialogCopiar"
          :codcolaborador="aberta?.codcolaborador || 0"
          :dias="aberta?.dias"
          @copiou="carregar"
        />
        <DialogHorarioLoja
          v-if="unidade"
          v-model="dialogLoja"
          :codunidadenegocio="unidade.codunidadenegocio"
          :descricao="unidade.descricao"
          :dias="unidade.loja"
          :abresabado="unidade.abresabado"
          @salvou="carregar"
        />
        <DialogRodizio
          v-model="dialogRodizio"
          :codcolaborador="aberta?.codcolaborador || null"
          @alterou="carregar"
        />
      </q-page>
    </template>
  </MGLayout>
</template>
