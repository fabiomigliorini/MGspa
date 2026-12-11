<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataDiaSemana, formataNumero } from '@components/formatters'
import { somaDias } from '@components/utils/datas'
import { escalaStore } from 'stores/escala'
import {
  NOMES_MES,
  formataMinutos,
  minutosHorario,
  segundaDaSemana,
  textoHorario,
  textoHorarioCurto,
  textoSemana,
} from 'src/utils/escala'
import { useUnidadeEscala } from 'src/composables/useUnidadeEscala'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import AbasUnidade from 'components/escala/AbasUnidade.vue'
import DialogDia from 'components/escala/DialogDia.vue'
import DialogRodizio from 'components/escala/DialogRodizio.vue'
import DialogDiaria from 'components/escala/DialogDiaria.vue'
import DialogCientesPendentes from 'components/escala/DialogCientesPendentes.vue'

// Escala de folgas — a semana (doc-10): uma aba por unidade, o horário de cada um,
// dia a dia, de segunda a domingo. Cada célula abre o dia do colaborador.

const route = useRoute()
const $q = useQuasar()
const sEscala = escalaStore()

// /escala/{codunidade}/{ano}/{mes}/{dia}/semana: a semana do dia, de segunda a domingo
const inicio = computed(
  () => segundaDaSemana(`${route.params.ano}-${route.params.mes}-${route.params.dia}`) || '',
)

const dados = computed(() => (sEscala.semana?.inicio === inicio.value ? sEscala.semana : null))

const { codunidade, unidade, escolher, rotaMes, rotaSemana, rotaDia } = useUnidadeEscala(
  () => dados.value?.unidades,
  'semana',
  inicio,
)

const titulo = computed(() => `Semana de ${textoSemana(inicio.value)}`)
const anterior = computed(() => rotaSemana(somaDias(inicio.value, -7)))
const proximo = computed(() => rotaSemana(somaDias(inicio.value, 7)))
// a semana é do mês do seu sábado
const mesDaSemana = computed(() => somaDias(inicio.value, 5).slice(0, 7))
const voltar = computed(() => rotaMes(mesDaSemana.value))
const trilha = computed(() => [
  {
    label: `${NOMES_MES[Number(mesDaSemana.value.slice(5, 7)) - 1]} de ${mesDaSemana.value.slice(0, 4)}`,
    to: voltar.value,
  },
])

const carregar = () => inicio.value && sEscala.carregarSemana(inicio.value)

// --- resumo, da unidade da aba ---

const resumo = computed(
  () =>
    unidade.value?.resumo || { cientependente: [], diarias: 0, diariasvalor: 0, abaixocarga: [] },
)

const situacao = computed(() => {
  const semana = unidade.value?.semana
  if (semana?.status === 'P')
    return {
      texto: 'Publicada',
      cor: 'text-green-7',
      complemento: `em ${formataData(semana.publicacao, 0)}`,
    }
  if (semana?.status === 'R')
    // a convenção pede a escala com 10 dias de antecedência
    return {
      texto: 'Rascunho',
      cor: 'text-orange-8',
      complemento: `publicar até ${formataData(somaDias(inicio.value, -10), 0)}`,
    }
  return { texto: 'Sem escala', cor: 'text-grey-7', complemento: 'nada montado' }
})

const textoNomes = (nomes) => {
  if (!nomes.length) return 'ninguém'
  if (nomes.length <= 3) return nomes.join(', ').replace(/, ([^,]*)$/, ' e $1')
  return nomes.slice(0, 2).join(', ') + ` e mais ${nomes.length - 2}`
}

// --- apagar, montar e publicar, por unidade ---

const excluirUnidade = (u) => {
  $q.dialog({
    title: 'Apagar rascunho',
    message: `Apaga o rascunho de ${u.descricao} nesta semana, com tudo o que foi mudado à mão nele. A semana fica sem escala.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Apagar', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sEscala.excluirSemana(u.semana.codescalasemana)) carregar()
  })
}

const montarUnidade = (u) => {
  if (!u.semana) {
    sEscala.montarSemana(u.codunidadenegocio, inicio.value).then((r) => r && carregar())
    return
  }
  $q.dialog({
    title: 'Refazer o rascunho',
    message: `Apaga o rascunho de ${u.descricao} nesta semana e monta de novo pelo rodízio e pelo horário padrão. O que foi mudado à mão se perde.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Refazer', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sEscala.montarSemana(u.codunidadenegocio, inicio.value, true)) carregar()
  })
}

const publicarUnidade = (u) => {
  $q.dialog({
    title: 'Publicar',
    message: `Publicar a semana de ${u.descricao}? Cada colaborador passa a ver a escala e é pedido o ciente dele.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Publicar', flat: true },
  }).onOk(async () => {
    if (await sEscala.publicarSemana(u.semana.codescalasemana)) carregar()
  })
}

// --- abertura especial (sábado de quem não abre, domingo) ---

const fimDeSemanaFechado = (u, i) => (i === 5 && !u.abresabado) || i === 6

const alternarAbertura = async (u, data) => {
  const ret = u.aberturas.includes(data)
    ? await sEscala.fechar(u.codunidadenegocio, data)
    : await sEscala.abrir(u.codunidadenegocio, data)
  if (ret) carregar()
}

// --- células ---

const classeCelula = (cel, i) => {
  if (cel.afastamento) return 'bg-purple-1 text-purple-8'
  if (!cel.codescaladia) return 'text-grey-5'
  if (cel.tipo === 'F')
    return i === 6 ? 'text-grey-5' : 'bg-green-1 text-green-8 text-weight-medium'
  if (cel.tipo === 'H') return 'bg-blue-grey-1 text-blue-grey-8'
  return ''
}

const minutosDiaria = (d) => minutosHorario(d.horario)

// --- janelas ---

const dialogDia = ref(false)
const diaAberto = ref({ codcolaborador: null, data: null })
const abrirDia = (codcolaborador, data) => {
  diaAberto.value = { codcolaborador, data }
  dialogDia.value = true
}

const dialogRodizio = ref(false)
const codcolaboradorRodizio = ref(null)
const abrirRodizio = (cod) => {
  codcolaboradorRodizio.value = cod
  dialogRodizio.value = true
}

const dialogDiaria = ref(false)
const diariaAberta = ref(null)
const inicialDiaria = ref({})
const abrirDiaria = (diaria) => {
  diariaAberta.value = diaria
  dialogDiaria.value = true
}
const novaDiaria = (u) => {
  diariaAberta.value = null
  inicialDiaria.value = { data: somaDias(inicio.value, 5), codunidadenegocio: u.codunidadenegocio }
  dialogDiaria.value = true
}

const dialogCientes = ref(false)

watch(inicio, carregar)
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
            :trilha="trilha"
            :anterior="anterior"
            :proximo="proximo"
          />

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
                  <div class="text-caption text-grey-7">Situação</div>
                  <div class="text-h6" :class="situacao.cor">{{ situacao.texto }}</div>
                  <div class="text-caption text-grey-7">{{ situacao.complemento }}</div>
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
                  <div class="text-h6" :class="resumo.cientependente.length ? 'text-orange-8' : ''">
                    {{ resumo.cientependente.length }}
                  </div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoNomes(resumo.cientependente) }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Diárias</div>
                  <div class="text-h6">{{ resumo.diarias }}</div>
                  <div class="text-caption text-grey-7">
                    R$ {{ formataNumero(resumo.diariasvalor) }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Abaixo da carga</div>
                  <div class="text-h6" :class="resumo.abaixocarga.length ? 'text-orange-8' : ''">
                    {{ resumo.abaixocarga.length }}
                  </div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ resumo.abaixocarga[0] || 'todos na carga' }}
                    <q-tooltip v-if="resumo.abaixocarga.length > 1">
                      <div v-for="t in resumo.abaixocarga" :key="t">{{ t }}</div>
                    </q-tooltip>
                  </div>
                </q-card>
              </div>
            </div>

            <MgEmptyState v-if="!dados.unidades.length" icon="event_busy">
              Nenhum colaborador com setor no período do RH nesta semana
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
                    {{ u.abresabado ? 'abre sábado' : 'não abre sábado' }} ·
                    <template v-if="u.semana?.status === 'P'">publicada</template>
                    <template v-else-if="u.semana?.status === 'R'">rascunho</template>
                    <template v-else>sem escala</template>
                  </span>
                </span>
                <q-space />
                <template v-if="u.podeeditar">
                  <q-btn
                    v-if="u.semana?.status === 'R'"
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
                    v-if="!u.semana || u.semana.status === 'R'"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="auto_fix_high"
                    @click="montarUnidade(u)"
                  >
                    <q-tooltip>{{ u.semana ? 'Refazer o rascunho' : 'Montar rascunho' }}</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-if="u.semana?.status === 'R'"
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
                  <q-btn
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
                </template>
              </q-item-label>

              <q-markup-table flat wrap-cells separator="cell">
                <thead>
                  <tr>
                    <th class="text-left">Colaborador</th>
                    <th v-for="(data, i) in dados.datas" :key="data" class="text-center">
                      <router-link :to="rotaDia(data)" class="text-primary text-no-wrap">
                        {{ formataDiaSemana(data) }} {{ data.slice(8, 10) }}
                        <q-icon name="chevron_right" />
                      </router-link>
                      <div v-if="dados.feriados[data]" class="text-caption text-red-6">
                        {{ dados.feriados[data] }}
                      </div>
                      <div v-if="fimDeSemanaFechado(u, i)" class="text-caption">
                        <span v-if="u.abre[i]" class="text-primary">abre neste dia</span>
                        <q-btn
                          v-if="u.podeeditar"
                          flat
                          dense
                          round
                          size="xs"
                          color="grey-7"
                          :icon="u.abre[i] ? 'lock' : 'storefront'"
                          @click="alternarAbertura(u, data)"
                        >
                          <q-tooltip>
                            {{ u.abre[i] ? 'Desfazer a abertura' : 'Abrir a unidade neste dia' }}
                          </q-tooltip>
                        </q-btn>
                      </div>
                    </th>
                    <th class="text-center">Horas</th>
                    <th class="text-center">Ciente</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="st in u.setores" :key="st.codsetor">
                    <tr class="bg-grey-1">
                      <td colspan="10" class="text-weight-medium">
                        <q-icon name="circle" size="10px" :color="st.cor" class="q-mr-xs" />
                        {{ st.setor }}
                      </td>
                    </tr>
                    <tr v-for="c in st.colaboradores" :key="c.codcolaborador">
                      <td>
                        <div class="row items-center no-wrap">
                          <div class="col">
                            <div>
                              <router-link
                                :to="{ name: 'pessoaView', params: { id: c.codpessoa } }"
                                class="text-primary"
                              >
                                {{ c.nome }}
                              </router-link>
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
                      <td
                        v-for="(cel, i) in c.dias"
                        :key="cel.data"
                        class="text-center cursor-pointer"
                        :class="classeCelula(cel, i)"
                        @click="abrirDia(c.codcolaborador, cel.data)"
                      >
                        <template v-if="cel.afastamento">{{ cel.afastamento }}</template>
                        <template v-else-if="!cel.codescaladia">—</template>
                        <template v-else-if="cel.tipo === 'F'">
                          <span v-if="i === 6" class="text-caption">folga</span>
                          <span v-else>Folga</span>
                          <template v-if="cel.passou && i < 6">
                            <q-icon
                              v-if="cel.confirmada === true"
                              name="check"
                              size="14px"
                              class="q-ml-xs"
                            >
                              <q-tooltip>Tirou a folga</q-tooltip>
                            </q-icon>
                            <div
                              v-else-if="cel.confirmada === false"
                              class="text-caption text-red-6"
                            >
                              não tirou
                            </div>
                          </template>
                        </template>
                        <template v-else-if="cel.tipo === 'H'">Feriado</template>
                        <template v-else>
                          <span class="text-no-wrap">{{ textoHorarioCurto(cel.horario) }}</span>
                          <q-tooltip>{{ textoHorario(cel.horario) }}</q-tooltip>
                          <div v-if="cel.onde" class="text-caption">{{ cel.onde }}</div>
                        </template>
                        <div v-if="cel.alterado || cel.avisos.length">
                          <q-icon
                            v-if="cel.avisos.length"
                            name="warning"
                            color="orange-8"
                            size="16px"
                          >
                            <q-tooltip>
                              <div v-for="a in cel.avisos" :key="a">{{ a }}</div>
                            </q-tooltip>
                          </q-icon>
                          <q-icon
                            v-if="cel.alterado"
                            name="edit"
                            size="14px"
                            :color="cel.antecedencia !== null ? 'orange-8' : 'grey-6'"
                            class="q-ml-xs"
                          >
                            <q-tooltip>
                              Alterado depois de publicado
                              <template v-if="cel.antecedencia !== null">
                                com {{ cel.antecedencia }} dias de antecedência
                              </template>
                            </q-tooltip>
                          </q-icon>
                        </div>
                      </td>
                      <td
                        class="text-center text-no-wrap"
                        :class="c.abaixocarga ? 'text-orange-8' : ''"
                      >
                        {{ c.horas || '' }}
                      </td>
                      <td class="text-center">
                        <q-icon v-if="c.ciente === 'ok'" name="check" color="green-6" size="20px" />
                        <span v-else-if="c.ciente === 'pendente'" class="text-orange-8">
                          pendente
                        </span>
                      </td>
                    </tr>
                  </template>

                  <template v-if="u.visitantes.length">
                    <tr class="bg-grey-1">
                      <td colspan="10" class="text-weight-medium">
                        <q-icon name="circle" size="10px" color="grey-5" class="q-mr-xs" />
                        De outras unidades
                      </td>
                    </tr>
                    <tr v-for="v in u.visitantes" :key="v.codcolaborador">
                      <td>
                        <div>
                          <router-link
                            :to="{ name: 'pessoaView', params: { id: v.codpessoa } }"
                            class="text-primary"
                          >
                            {{ v.nome }}
                          </router-link>
                        </div>
                        <div class="text-caption text-grey-7">
                          {{ v.cargo }} · de {{ v.origem }}
                        </div>
                      </td>
                      <td
                        v-for="(cel, i) in v.dias"
                        :key="dados.datas[i]"
                        class="text-center"
                        :class="cel ? 'cursor-pointer' : ''"
                        @click="cel && abrirDia(v.codcolaborador, cel.data)"
                      >
                        <template v-if="cel">
                          <span class="text-no-wrap">{{ textoHorarioCurto(cel.horario) }}</span>
                          <q-tooltip>{{ textoHorario(cel.horario) }}</q-tooltip>
                          <div v-if="cel.setor" class="text-caption">{{ cel.setor }}</div>
                        </template>
                      </td>
                      <td class="text-center text-no-wrap">{{ v.horas }}</td>
                      <td></td>
                    </tr>
                  </template>

                  <template v-if="u.diarias.length">
                    <tr class="bg-grey-1">
                      <td colspan="10" class="text-weight-medium">
                        <q-icon name="circle" size="10px" color="grey-5" class="q-mr-xs" />
                        Diárias
                      </td>
                    </tr>
                    <tr v-for="d in u.diarias" :key="d.coddiaria">
                      <td>
                        <div>
                          <router-link
                            :to="{ name: 'pessoaView', params: { id: d.codpessoa } }"
                            class="text-primary"
                          >
                            {{ d.nome }}
                          </router-link>
                        </div>
                        <div class="text-caption text-grey-7">
                          Diária<template v-if="d.setor"> · {{ d.setor }}</template>
                          <q-icon
                            v-if="d.avisos.length"
                            name="warning"
                            color="orange-8"
                            size="16px"
                          >
                            <q-tooltip>
                              <div v-for="a in d.avisos" :key="a">{{ a }}</div>
                            </q-tooltip>
                          </q-icon>
                        </div>
                      </td>
                      <td
                        v-for="data in dados.datas"
                        :key="data"
                        class="text-center"
                        :class="data === d.data ? 'cursor-pointer' : ''"
                        @click="data === d.data && abrirDiaria(d)"
                      >
                        <template v-if="data === d.data">
                          <span class="text-no-wrap">{{ textoHorarioCurto(d.horario) }}</span>
                          <div class="text-caption text-grey-7">
                            diária R$ {{ formataNumero(d.valorpagar) }}
                            <q-icon v-if="d.codtitulo" name="task_alt" color="green-6" />
                          </div>
                        </template>
                      </td>
                      <td class="text-center">{{ formataMinutos(minutosDiaria(d)) }}</td>
                      <td></td>
                    </tr>
                  </template>

                  <tr>
                    <td class="text-weight-medium">Folgam</td>
                    <td v-for="(n, i) in u.folgam" :key="i" class="text-center">{{ n }}</td>
                    <td colspan="2"></td>
                  </tr>
                  <tr>
                    <td class="text-weight-medium">Trabalham</td>
                    <td v-for="(n, i) in u.trabalham" :key="i" class="text-center">{{ n }}</td>
                    <td colspan="2"></td>
                  </tr>
                </tbody>
              </q-markup-table>
            </q-card>
          </template>
        </div>

        <DialogDia
          v-model="dialogDia"
          :codcolaborador="diaAberto.codcolaborador"
          :data="diaAberto.data"
          @alterou="carregar"
        />
        <DialogRodizio
          v-model="dialogRodizio"
          :codcolaborador="codcolaboradorRodizio"
          @alterou="carregar"
        />
        <DialogDiaria
          v-model="dialogDiaria"
          :diaria="diariaAberta"
          :inicial="inicialDiaria"
          @alterou="carregar"
        />
        <DialogCientesPendentes
          v-model="dialogCientes"
          :semanas="[inicio]"
          :codunidadenegocio="codunidade"
          @assinou="carregar"
        />
      </q-page>
    </template>
  </MGLayout>
</template>
