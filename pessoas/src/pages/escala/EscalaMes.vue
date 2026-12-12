<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataNumero } from '@components/formatters'
import { hoje, somaDias, somaMeses } from '@components/utils/datas'
import { escalaStore } from 'stores/escala'
import { NOMES_MES, textoSemana } from 'src/utils/escala'
import { useUnidadeEscala } from 'src/composables/useUnidadeEscala'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import AbasUnidade from 'components/escala/AbasUnidade.vue'
import DialogRodizio from 'components/escala/DialogRodizio.vue'
import DialogCientesPendentes from 'components/escala/DialogCientesPendentes.vue'
import DialogMontarMes from 'components/escala/DialogMontarMes.vue'
import DialogExcluirMes from 'components/escala/DialogExcluirMes.vue'

// Escala de folgas — o mês (doc-10): uma aba por unidade, uma coluna por semana
// (a semana é do mês do seu sábado), as folgas de cada um, o domingo junto: 5x2 são duas.
// Daqui se navega para a semana, e da semana para o dia, sem sair da aba.

const route = useRoute()
const $q = useQuasar()
const sEscala = escalaStore()

// /escala/{codunidade}/{ano}/{mes}; sem o mês no endereço, o de hoje
const mesAtual = computed(() => {
  const m = `${route.params.ano || ''}-${route.params.mes || ''}`
  return /^\d{4}-(0[1-9]|1[0-2])$/.test(m) ? m : hoje().slice(0, 7)
})
const ano = computed(() => Number(mesAtual.value.slice(0, 4)))
const mes = computed(() => Number(mesAtual.value.slice(5, 7)))

const dados = computed(() => (sEscala.mes?.mes === mesAtual.value ? sEscala.mes : null))

const { codunidade, unidade, escolher, rotaMes, rotaSemana } = useUnidadeEscala(
  () => dados.value?.unidades,
  'mes',
  mesAtual,
)

const titulo = computed(() => `${NOMES_MES[mes.value - 1]} de ${ano.value}`)
const anterior = computed(() => rotaMes(somaMeses(mesAtual.value + '-01', -1).slice(0, 7)))
const proximo = computed(() => rotaMes(somaMeses(mesAtual.value + '-01', 1).slice(0, 7)))

const carregar = () => sEscala.carregarMes(ano.value, mes.value)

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
      `Publica as semanas em rascunho do mês em ${u.descricao}. Cada colaborador passa a ver ` +
      'a escala no Meu Painel e é pedido o ciente dele.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Publicar', flat: true },
  }).onOk(async () => {
    const ret = await sEscala.publicarMes(u.codunidadenegocio, ano.value, mes.value)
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
  if (cel.folgas.some((f) => f.passou && f.confirmada === false)) return 'text-red-6'
  return ''
}

const dialogRodizio = ref(false)
const codcolaboradorRodizio = ref(null)
const abrirRodizio = (cod) => {
  codcolaboradorRodizio.value = cod
  dialogRodizio.value = true
}

const dialogCientes = ref(false)

watch(mesAtual, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Escala de Folgas</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <CabecalhoEscala
            :titulo="titulo"
            :subtitulo="`Semanas com o sábado em ${NOMES_MES[mes - 1].toLowerCase()}`"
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
                  <div class="text-caption text-grey-7">no mês</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Diárias no mês</div>
                  <div class="text-h6">{{ resumo.diarias }}</div>
                  <div class="text-caption text-grey-7">
                    R$ {{ formataNumero(resumo.diariasvalor) }}
                  </div>
                </q-card>
              </div>
            </div>

            <MgEmptyState v-if="!dados.unidades.length" icon="event_busy">
              Nenhum colaborador com setor no período do RH neste mês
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
                      <td colspan="2"></td>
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
                        v-for="(cel, i) in c.semanas"
                        :key="i"
                        class="cursor-pointer"
                        :class="corCelula(cel)"
                        @click="$router.push(rotaSemana(dados.semanas[i].inicio))"
                      >
                        <q-badge v-if="cel.afastamento" color="purple-5" :label="cel.afastamento" />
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
                          <q-icon v-if="cel.alerta" name="warning" color="orange-8" class="q-ml-xs">
                            <q-tooltip>Sem folga de segunda a sábado nesta semana</q-tooltip>
                          </q-icon>
                        </template>
                      </td>
                      <td class="text-center text-no-wrap">
                        <span :class="c.tiradas < c.devidas ? 'text-orange-8' : ''">
                          {{ c.tiradas }} de {{ c.devidas }}
                        </span>
                      </td>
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
          @assinou="carregar"
        />
        <DialogMontarMes
          v-model="dialogMontar"
          :unidade="unidadeMontar"
          :ano="ano"
          :mes="mes"
          :semanas="dados?.semanas.map((s) => s.inicio) || []"
          @montado="montado"
        />
        <DialogExcluirMes
          v-model="dialogExcluir"
          :unidade="unidadeExcluir"
          :ano="ano"
          :mes="mes"
          :semanas="dados?.semanas.map((s) => s.inicio) || []"
          @excluido="excluido"
        />
      </q-page>
    </template>
  </MGLayout>
</template>
