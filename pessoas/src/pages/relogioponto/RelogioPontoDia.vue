<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import {
  formataCodigo,
  formataData,
  formataDiaSemana,
  formataPisPasep,
  formataTimestamp,
} from '@components/formatters'
import { hoje, somaDias } from '@components/utils/datas'
import { relogioPontoStore } from 'stores/relogioPonto'
import { pontoStore } from 'stores/ponto'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import DialogRelogioPonto from 'components/relogioponto/DialogRelogioPonto.vue'
import DialogImportarBatidas from 'components/relogioponto/DialogImportarBatidas.vue'
import DialogImportarArquivo from 'components/relogioponto/DialogImportarArquivo.vue'
import DialogAfdRepp from 'components/ponto/DialogAfdRepp.vue'
import DialogSincronizarRelogios from 'components/relogioponto/DialogSincronizarRelogios.vue'
import DialogColaboradoresRelogio from 'components/relogioponto/DialogColaboradoresRelogio.vue'

// Relógios de ponto (TASK-307 e TASK-309): as batidas do dia em cada relógio, por
// pessoa, com a escala do dia ao lado para conferir a folga. A importação também
// roda sozinha a cada 15 minutos; o relógio inativo fica no fim, apagado. O Secullum
// (TASK-86) não se lê pela rede: o RH sobe os arquivos dele, e a batida vem com o número
// do colaborador no ponto no lugar do PIS.

const route = useRoute()
const router = useRouter()
const sRelogio = relogioPontoStore()

const data = computed(() => String(route.params.data || ''))

const dados = computed(() => (sRelogio.dia?.data === data.value ? sRelogio.dia : null))

const titulo = computed(() => {
  if (!data.value) return ''
  const dia = formataDiaSemana(data.value, false)
  return `${dia.charAt(0).toUpperCase()}${dia.slice(1)}, ${formataData(data.value, 0)}`
})

const anterior = computed(() =>
  data.value ? { name: 'relogioPontoDia', params: { data: somaDias(data.value, -1) } } : null,
)
const proximo = computed(() =>
  data.value ? { name: 'relogioPontoDia', params: { data: somaDias(data.value, 1) } } : null,
)

const carregar = () => {
  if (!data.value) {
    router.replace({ name: 'relogioPontoDia', params: { data: hoje() } })
    return
  }
  sRelogio.carregarDia(data.value)
  sPonto.carregarPeriodos()
}

// --- a escala do dia ao lado da batida ---

const textoEscala = (p, relogio) => {
  if (!p.codcolaborador) {
    return relogio?.porarquivo ? 'Número do ponto sem colaborador' : 'PIS sem colaborador'
  }
  if (!p.escala) return 'Sem escala no dia'
  if (p.escala.tipo === 'F') return 'Folga, mas bateu ponto'
  if (p.escala.tipo === 'H') return 'Feriado'
  return 'Trabalha'
}

const corEscala = (p) => {
  if (!p.codcolaborador) return 'text-orange-8'
  if (p.folgacombatida) return 'text-negative'
  return 'text-grey-7'
}

// --- para onde a linha leva ---

// O período do RH (tblperiodo) em que cai o dia (TASK-316)
const sPonto = pontoStore()
const codperiodo = computed(() => {
  const p = (sPonto.periodos || []).find((x) => x.inicio <= data.value && x.fim >= data.value)
  return p ? p.codperiodo : null
})

// Colaborador: a escala e o ponto do período, onde a batida aparece. PIS que casou só
// com a pessoa, sem colaborador: o cadastro dela.
const rotaLinha = (p) => {
  if (p.codcolaborador) {
    return {
      name: 'escalaColaborador',
      params: codperiodo.value
        ? { codcolaborador: p.codcolaborador, codperiodo: codperiodo.value }
        : { codcolaborador: p.codcolaborador },
    }
  }
  if (p.codpessoa) return { name: 'pessoaView', params: { id: p.codpessoa } }
  return undefined
}

// --- janelas ---

const dialogRelogio = ref(false)
const relogioAberto = ref(null)
const dialogImportar = ref(false)
const dialogArquivo = ref(false)
const dialogAfd = ref(false)
// O cadastro dos colaboradores nos relógios, no lugar do Secullum (TASK-358): do
// cabeçalho, todos os relógios ativos da rede; do card, só aquele (TASK-359)
const dialogSincronizar = ref(false)
const relogiosSincronizar = ref([])
// Quem bate em cada relógio (TASK-359)
const dialogColaboradores = ref(false)

const novoRelogio = () => {
  relogioAberto.value = null
  dialogRelogio.value = true
}

const editarRelogio = (r) => {
  relogioAberto.value = r
  dialogRelogio.value = true
}

const colaboradoresRelogio = (r) => {
  relogioAberto.value = r
  dialogColaboradores.value = true
}

const sincronizarTodos = () => {
  relogiosSincronizar.value = (dados.value?.relogios || [])
    .map((r) => r.relogio)
    .filter((r) => !r.porarquivo && !r.inativo)
  dialogSincronizar.value = true
}

const sincronizarRelogio = (r) => {
  relogiosSincronizar.value = [r]
  dialogSincronizar.value = true
}

const importarRelogio = (r) => {
  relogioAberto.value = r
  dialogImportar.value = true
}

const importarArquivo = (r) => {
  relogioAberto.value = r
  dialogArquivo.value = true
}

// O nome na linha: a pessoa, o nome do cadastro do relógio, ou o número que veio
const nomeLinha = (p, relogio) => {
  if (p.pessoa || p.nomerelogio) return p.pessoa || p.nomerelogio
  return relogio.porarquivo ? `Nº ${Number(p.pis)}` : `PIS ${formataPisPasep(p.pis)}`
}

const inativarRelogio = async (r) => {
  if (await sRelogio.inativar(r.codrelogioponto)) carregar()
}

const ativarRelogio = async (r) => {
  if (await sRelogio.ativar(r.codrelogioponto)) carregar()
}

// As batidas sem colaborador de todos os relógios que agora casam com o cadastro (TASK-357)
const religar = async () => {
  if (await sRelogio.religar()) carregar()
}

watch(data, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Relógios de Ponto</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <CabecalhoEscala
            :titulo="titulo"
            subtitulo="Batidas dos relógios e dos dispositivos"
            :anterior="anterior"
            :proximo="proximo"
          >
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="download"
              @click="dialogAfd = true"
            >
              <q-tooltip>AFD dos dispositivos</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="sync"
              @click="sincronizarTodos()"
            >
              <q-tooltip>Sincronizar os colaboradores com os relógios</q-tooltip>
            </q-btn>
            <q-btn flat dense round size="sm" color="primary" icon="add" @click="novoRelogio()">
              <q-tooltip>Novo relógio</q-tooltip>
            </q-btn>
          </CabecalhoEscala>

          <div v-if="!dados && sRelogio.carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <template v-else-if="dados">
            <!-- RESUMO -->
            <div class="row q-col-gutter-md q-mb-md">
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Bateram ponto</div>
                  <div class="text-h6">{{ dados.resumo.pessoas }}</div>
                  <div class="text-caption text-grey-7">pessoas</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Batidas</div>
                  <div class="text-h6">{{ dados.resumo.batidas }}</div>
                  <div class="text-caption text-grey-7">no dia</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height relative-position">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="sync_problem"
                    class="absolute-top-right q-ma-xs"
                    :loading="sRelogio.salvando"
                    @click="religar()"
                  >
                    <q-tooltip>Reprocessar batidas com erro</q-tooltip>
                  </q-btn>
                  <div class="text-caption text-grey-7">Sem colaborador</div>
                  <div class="text-h6" :class="dados.resumo.semcolaborador ? 'text-orange-8' : ''">
                    {{ dados.resumo.semcolaborador }}
                  </div>
                  <div class="text-caption text-grey-7">não casou com ninguém</div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Folga com batida</div>
                  <div class="text-h6" :class="dados.resumo.folgacombatida ? 'text-negative' : ''">
                    {{ dados.resumo.folgacombatida }}
                  </div>
                  <div class="text-caption text-grey-7">na escala de folga</div>
                </q-card>
              </div>
            </div>

            <MgEmptyState v-if="!dados.relogios.length" icon="schedule">
              Nenhum relógio cadastrado
            </MgEmptyState>

            <!-- RELÓGIOS -->
            <q-card
              v-for="r in dados.relogios"
              :key="r.relogio.codrelogioponto"
              bordered
              flat
              class="q-mb-md"
            >
              <q-item-label
                header
                class="row items-center no-wrap"
                :class="r.relogio.inativo ? 'text-grey-5' : ''"
              >
                <div class="col overflow-hidden">
                  <div class="ellipsis">{{ r.relogio.relogioponto }}</div>
                  <div class="text-caption text-grey-7 ellipsis">
                    <template v-if="r.relogio.inativo">
                      Inativo desde {{ formataData(r.relogio.inativo) }} ·
                    </template>
                    {{ r.relogio.unidade }} · {{ r.relogio.nomemodelo }} ·
                    <template v-if="r.relogio.endereco">{{ r.relogio.endereco }} ·</template>
                    <template v-if="r.relogio.ultimaleitura">
                      importado em {{ formataTimestamp(r.relogio.ultimaleitura) }}
                    </template>
                    <template v-else>nunca importado</template>
                  </div>
                </div>
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="edit"
                  @click="editarRelogio(r.relogio)"
                >
                  <q-tooltip>Alterar o relógio</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="!r.relogio.porarquivo"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="groups"
                  @click="colaboradoresRelogio(r.relogio)"
                >
                  <q-tooltip>Colaboradores do relógio</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="!r.relogio.porarquivo"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="sync"
                  :disable="!!r.relogio.inativo"
                  @click="sincronizarRelogio(r.relogio)"
                >
                  <q-tooltip>
                    {{
                      r.relogio.inativo
                        ? 'Relógio inativo'
                        : 'Sincronizar os colaboradores com o relógio'
                    }}
                  </q-tooltip>
                </q-btn>
                <q-btn
                  v-if="r.relogio.porarquivo"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="upload_file"
                  :disable="!!r.relogio.inativo"
                  @click="importarArquivo(r.relogio)"
                >
                  <q-tooltip>
                    {{ r.relogio.inativo ? 'Relógio inativo' : 'Importar os arquivos do Secullum' }}
                  </q-tooltip>
                </q-btn>
                <q-btn
                  v-else
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="cloud_download"
                  :disable="!!r.relogio.inativo"
                  @click="importarRelogio(r.relogio)"
                >
                  <q-tooltip>
                    {{ r.relogio.inativo ? 'Relógio inativo' : 'Importar batidas' }}
                  </q-tooltip>
                </q-btn>
                <q-btn
                  v-if="!r.relogio.inativo"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="pause"
                  @click="inativarRelogio(r.relogio)"
                >
                  <q-tooltip>Inativar: sai da importação e da confirmação das folgas</q-tooltip>
                </q-btn>
                <q-btn
                  v-else
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="play_arrow"
                  @click="ativarRelogio(r.relogio)"
                >
                  <q-tooltip>Ativar</q-tooltip>
                </q-btn>
              </q-item-label>

              <div v-if="!r.pessoas.length" class="q-px-md q-pb-md text-body2 text-grey-7">
                Nenhuma batida neste dia.
              </div>

              <q-list v-else separator>
                <q-item
                  v-for="p in r.pessoas"
                  :key="`${p.pis}-${p.codcolaborador}`"
                  :to="rotaLinha(p)"
                >
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ nomeLinha(p, r.relogio) }}</q-item-label>
                    <q-item-label caption :class="corEscala(p)">
                      {{ textoEscala(p, r.relogio) }}
                      <template v-if="!p.codpessoa && p.nomerelogio">
                        · PIS {{ formataPisPasep(p.pis) }}, nome do cadastro do relógio
                      </template>
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side class="text-body2 text-grey-9">
                    {{ p.horas.join(' · ') }}
                  </q-item-section>
                  <q-item-section v-if="p.codcolaborador" side>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="person"
                      :to="{ name: 'pessoaView', params: { id: p.codpessoa } }"
                    >
                      <q-tooltip>Cadastro da pessoa</q-tooltip>
                    </q-btn>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>

            <!-- DISPOSITIVOS: o ponto batido no Negócios (REP-P, TASK-313) -->
            <q-card
              v-for="a in dados.aparelhos"
              :key="`dispositivo${a.coddispositivoperfil}`"
              bordered
              flat
              class="q-mb-md"
            >
              <q-item-label header>
                <div class="ellipsis">{{ a.apelido || formataCodigo(a.coddispositivoperfil) }}</div>
                <div class="text-caption text-grey-7 ellipsis">Dispositivo · {{ a.filial }}</div>
              </q-item-label>

              <q-list separator>
                <q-item v-for="p in a.pessoas" :key="p.codcolaborador" :to="rotaLinha(p)">
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ p.pessoa }}</q-item-label>
                    <q-item-label caption :class="corEscala(p)">{{ textoEscala(p) }}</q-item-label>
                  </q-item-section>
                  <q-item-section side class="text-body2 text-grey-9">
                    {{ p.horas.join(' · ') }}
                  </q-item-section>
                  <q-item-section side>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="person"
                      :to="{ name: 'pessoaView', params: { id: p.codpessoa } }"
                    >
                      <q-tooltip>Cadastro da pessoa</q-tooltip>
                    </q-btn>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </template>

          <DialogRelogioPonto
            v-model="dialogRelogio"
            :relogio="relogioAberto"
            @salvo="carregar()"
          />
          <DialogImportarBatidas
            v-model="dialogImportar"
            :relogio="relogioAberto"
            @importado="carregar()"
          />
          <DialogImportarArquivo
            v-model="dialogArquivo"
            :relogio="relogioAberto"
            @importado="carregar()"
          />
          <DialogAfdRepp v-model="dialogAfd" />
          <DialogSincronizarRelogios v-model="dialogSincronizar" :relogios="relogiosSincronizar" />
          <DialogColaboradoresRelogio v-model="dialogColaboradores" :relogio="relogioAberto" />
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
