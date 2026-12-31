<script setup>
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import { formataData, formataTimestamp } from '@components/formatters'
import { escalaStore } from 'stores/escala'
import {
  nomeCurto,
  diasDeVinda,
  siglaDiaSemana,
  textoDia,
  textoDiasGrupo,
  textoNosDias,
  textoSemana,
  textoVem,
} from 'src/utils/escala'
import DialogGrupo from 'components/escala/DialogGrupo.vue'

// Tela do grupo de rodízio (TASK-314, doc-10), aberta pela janela do rodízio: o resumo do
// grupo, o extrato das semanas (duas voltas para trás e até duas para frente, as já montadas),
// a fila da próxima semana e as trocas autorizadas. As configurações do grupo (dias, quantos
// vêm em cada dia, ordem e quem reveza) se alteram só aqui, pelo lápis do cabeçalho.

const route = useRoute()
const router = useRouter()
const sEscala = escalaStore()

const dados = ref(null)
const carregando = ref(false)
const dialogGrupo = ref(false)

const codescalagrupo = computed(() => Number(route.params.codescalagrupo))
const grupo = computed(() => dados.value?.grupo ?? null)

const carregar = async () => {
  carregando.value = true
  dados.value = await sEscala.grupo(codescalagrupo.value)
  carregando.value = false
}

// A seta volta para a escala do mês, na unidade do grupo
const voltar = computed(() =>
  grupo.value
    ? { name: 'escalaMes', params: { codunidade: grupo.value.codunidadenegocio } }
    : { name: 'escala' },
)

// "Depósito" já diz a unidade; "Vendas" não
const setorUnidade = computed(() =>
  !grupo.value.unidade || grupo.value.setor.includes(grupo.value.unidade)
    ? grupo.value.setor
    : `${grupo.value.setor} · ${grupo.value.unidade}`,
)

const rotaSemana = (inicio) => ({
  name: 'escalaSemana',
  params: {
    codunidade: grupo.value.codunidadenegocio,
    ano: inicio.slice(0, 4),
    mes: inicio.slice(5, 7),
    dia: inicio.slice(8, 10),
  },
})

const plural = (n, um, varios) => (n === 1 ? `1 ${um}` : `${n} ${varios}`)

// --- extrato ---

const comNumero = computed(() =>
  Object.keys(grupo.value?.vem || {})
    .map(Number)
    .sort((a, b) => a - b),
)
// "veio sáb" só no dia em que vêm poucos
const vinda = computed(() => diasDeVinda(grupo.value?.vem, grupo.value?.membros.length ?? 0))
const veio = (cel) =>
  vinda.value
    .filter((d) => cel.tipos?.[d - 1] === 'T')
    .map(siglaDiaSemana)
    .join(' e ')

const classeColuna = (s) => [s.atual ? 'bg-blue-1' : '', s.situacao === 'R' ? 'text-grey-6' : '']

const legendaSemana = (s) => {
  if (s.atual) return 'esta semana'
  if (s.situacao === 'R') return 'rascunho'
  if (!s.situacao) return 'sem escala'
  return ''
}

// --- fila ---

const vemNaFila = (f) => (f.vem || []).filter((d) => vinda.value.includes(d))
const textoFila = (f) => {
  if (vemNaFila(f).length) return `vem ${textoNosDias(vemNaFila(f))} · folga ${textoDia(f.data)}`
  if (f.data) return `folga ${textoDia(f.data)}`
  return f.afastamento || 'sem folga'
}

// --- grupo ---

const salvou = (ret) => {
  if (ret === null) {
    router.push(voltar.value)
    return
  }
  carregar()
}

watch(codescalagrupo, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Rodízio</span>
    </template>

    <template #botaoVoltar>
      <MgBotaoVoltar :para="voltar" />
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <div v-if="!dados && carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <MgEmptyState v-else-if="!dados" icon="sync_disabled">
            Grupo de rodízio não encontrado
          </MgEmptyState>

          <template v-else>
            <!-- CABEÇALHO -->
            <div class="row items-center q-mb-md">
              <div class="col-12 col-sm row items-center no-wrap">
                <q-avatar icon="sync" color="primary" text-color="white" />
                <div class="col q-ml-md overflow-hidden">
                  <div class="text-h5 ellipsis">{{ grupo.grupo }}</div>
                  <div class="text-caption text-grey-7 ellipsis">Rodízio · {{ setorUnidade }}</div>
                </div>
              </div>
              <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
                <MgInfoCriacao :registro="grupo" />
                <q-btn
                  v-if="dados.podeeditar"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="edit"
                  @click="dialogGrupo = true"
                >
                  <q-tooltip>Alterar o grupo</q-tooltip>
                </q-btn>
              </div>
            </div>

            <!-- RESUMO -->
            <div class="row q-col-gutter-md q-mb-md">
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm q-px-sm text-center full-height">
                  <div class="text-caption text-grey-7">Dias de folga</div>
                  <div class="text-h6">{{ textoDiasGrupo(grupo.dias) }}</div>
                  <div class="text-caption text-grey-7">na ordem do giro</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm q-px-sm text-center full-height">
                  <div class="text-caption text-grey-7">Vêm</div>
                  <div class="text-h6">{{ textoVem(grupo.vem) || '—' }}</div>
                  <div class="text-caption text-grey-7">
                    <template v-if="comNumero.length">os outros folgam no dia</template>
                    <template v-else>folgas divididas por igual</template>
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm q-px-sm text-center full-height">
                  <div class="text-caption text-grey-7">No grupo</div>
                  <div class="text-h6">{{ grupo.membros.length }}</div>
                  <div class="text-caption text-grey-7">
                    {{ plural(grupo.membros.length, 'colaborador', 'colaboradores') }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm q-px-sm text-center full-height">
                  <div class="text-caption text-grey-7">Uma volta</div>
                  <div class="text-h6">{{ plural(dados.volta, 'semana', 'semanas') }}</div>
                  <div class="text-caption text-grey-7">
                    <template v-if="comNumero.length">uma semana por colaborador</template>
                    <template v-else>cada um passa por todos os dias</template>
                  </div>
                </q-card>
              </div>
            </div>

            <!-- EXTRATO -->
            <q-card bordered flat class="q-mb-md">
              <q-item-label header>
                Como girou
                <div class="text-caption q-mt-xs">
                  Até duas voltas para trás, desde que a escala começou, e o que já está montado
                  para frente
                </div>
              </q-item-label>
              <MgEmptyState v-if="!dados.linhas.length" plain icon="group_off">
                Ninguém no grupo
              </MgEmptyState>
              <div v-else class="q-px-md q-pb-md">
                <q-markup-table flat bordered dense separator="cell">
                  <thead>
                    <tr>
                      <th class="text-left">Colaborador</th>
                      <th
                        v-for="s in dados.semanas"
                        :key="s.inicio"
                        class="text-left text-no-wrap"
                        :class="classeColuna(s)"
                      >
                        <router-link :to="rotaSemana(s.inicio)" class="text-primary">
                          {{ formataData(s.inicio, 0) }}
                        </router-link>
                        <div class="text-caption">{{ legendaSemana(s) }}</div>
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="l in dados.linhas" :key="l.codcolaborador">
                      <td class="text-no-wrap">{{ nomeCurto(l.nome) }}</td>
                      <td
                        v-for="(cel, i) in l.semanas"
                        :key="i"
                        class="text-no-wrap"
                        :class="classeColuna(dados.semanas[i])"
                      >
                        <q-badge v-if="cel.afastamento" color="purple-5" :label="cel.afastamento" />
                        <span v-else-if="!cel.montada" class="text-grey-5">—</span>
                        <template v-else>
                          <div
                            v-if="veio(cel)"
                            class="text-caption"
                            :class="cel.folgas.length ? 'text-primary' : 'text-grey-7'"
                          >
                            veio {{ veio(cel) }}
                            <q-tooltip v-if="!cel.folgas.length">
                              Semana sem folga (convocação): não conta na fila
                            </q-tooltip>
                          </div>
                          <span>{{ cel.folgas.join(' e ') || 'sem folga' }}</span>
                        </template>
                        <q-icon v-if="cel.troca" name="swap_horiz" color="grey-6" class="q-ml-xs">
                          <q-tooltip>Troca autorizada nesta semana</q-tooltip>
                        </q-icon>
                      </td>
                    </tr>
                  </tbody>
                </q-markup-table>
              </div>
            </q-card>

            <div class="row q-col-gutter-md q-mb-md">
              <!-- FILA -->
              <div class="col-12 col-md-6">
                <q-card bordered flat class="full-height">
                  <q-item-label header>
                    Fila da próxima semana · {{ textoSemana(dados.proxima) }}
                  </q-item-label>
                  <q-list v-if="dados.fila.length">
                    <q-item v-for="(f, i) in dados.fila" :key="f.codcolaborador">
                      <q-item-section avatar>
                        <q-avatar size="28px" color="grey-3" text-color="grey-8">
                          {{ i + 1 }}
                        </q-avatar>
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>{{ f.nome }}</q-item-label>
                        <q-item-label caption :class="vemNaFila(f).length ? 'text-primary' : ''">
                          {{ textoFila(f) }}
                        </q-item-label>
                      </q-item-section>
                    </q-item>
                  </q-list>
                  <q-card-section v-else class="text-grey-7">Ninguém na fila</q-card-section>
                </q-card>
              </div>

              <!-- TROCAS -->
              <div class="col-12 col-md-6">
                <q-card bordered flat class="full-height">
                  <q-item-label header class="row items-center no-wrap">
                    Trocas autorizadas
                    <q-badge rounded color="grey-6" :label="dados.trocas.length" class="q-ml-xs" />
                  </q-item-label>
                  <q-list v-if="dados.trocas.length" separator>
                    <q-item v-for="(t, i) in dados.trocas" :key="i">
                      <q-item-section avatar>
                        <q-icon name="swap_horiz" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>
                          {{ nomeCurto(t.nome) }} e {{ nomeCurto(t.troca) }} trocaram a folga na
                          semana de {{ textoSemana(t.semana) }}
                        </q-item-label>
                        <q-item-label caption>
                          {{ t.usuario }}, em {{ formataTimestamp(t.criacao) }}
                          <template v-if="t.motivo">· motivo: {{ t.motivo }}</template>
                        </q-item-label>
                      </q-item-section>
                    </q-item>
                  </q-list>
                  <q-card-section v-else class="text-grey-7">
                    Nenhuma troca no período do extrato
                  </q-card-section>
                </q-card>
              </div>
            </div>
          </template>
        </div>
      </q-page>
    </template>
  </MGLayout>

  <DialogGrupo
    v-model="dialogGrupo"
    :grupo="grupo"
    :colaboradores="dados?.colaboradores || []"
    @salvou="salvou"
  />
</template>
