<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useNotaFiscalServicoStore } from '../stores/notaFiscalServicoStore'
import { formataNumero, formataMesAno, formataNumeroNota } from '@components/formatters'
import { getNfseStatusColor } from '../constants/notaFiscalServico'
import MgSelect from '@components/MgSelect.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgEmptyState from '@components/MgEmptyState.vue'

// Nota de Serviços do Período (TASK-292, doc-8): por filial e periodo, o total dos negocios de
// servico menos o total das notas de servico ja emitidas. A diferenca vira uma nota sem
// tomador; uma nota compensa a outra, sem marcar qual negocio entrou em qual nota.
const store = useNotaFiscalServicoStore()

const filtros = computed(() => store.consolidado.filtros)
const linhas = computed(() => store.consolidado.linhas)
const loading = computed(() => store.consolidado.loading)

// periodo que cruza meses: uma linha (e uma nota) por mes
const variosMeses = computed(() => new Set(linhas.value.map((l) => l.mes)).size > 1)

const totais = computed(() =>
  linhas.value.reduce(
    (t, l) => ({
      negocios: t.negocios + l.negocios,
      notas: t.notas + l.notas,
      diferenca: t.diferenca + l.diferenca,
    }),
    { negocios: 0, notas: 0, diferenca: 0 },
  ),
)

const chave = (l) => `${l.mes}|${l.codnbs}|${l.codtributacaonacional}`

// janela do Gerar: nasce com a diferenca, o usuario confirma ou troca o valor
const dialogGerar = ref(false)
const linhaGerar = ref(null)
const valorGerar = ref(null)

function abrirGerar(linha) {
  linhaGerar.value = linha
  valorGerar.value = linha.diferenca > 0 ? linha.diferenca : null
  dialogGerar.value = true
}

// gera em digitacao e fica na tela: a nota aparece na linha como link, para enviar la
async function gerar() {
  const nota = await store.gerarConsolidado(linhaGerar.value, valorGerar.value)
  if (nota) {
    dialogGerar.value = false
    store.fetchConsolidado()
  }
}

watch(
  () => [filtros.value.codfilial, filtros.value.inicio, filtros.value.fim],
  () => store.fetchConsolidado(),
)

onMounted(async () => {
  const filiais = await store.carregarFiliais()
  if (!filtros.value.codfilial && filiais.length > 0) {
    filtros.value.codfilial = filiais[0].codfilial
  } else {
    store.fetchConsolidado()
  }
})
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <q-card flat bordered class="q-mb-md">
        <q-item-label header>Nota de Serviços do Período</q-item-label>
        <q-card-section class="q-pt-none">
          <div class="row q-col-gutter-md">
            <div class="col-12 col-sm-4">
              <MgSelect
                v-model="filtros.codfilial"
                :options="store.filiais"
                label="Filial"
                emit-value
                map-options
                autofocus
              />
            </div>
            <div class="col-6 col-sm-4">
              <MgInputData v-model="filtros.inicio" type="date" label="De" />
            </div>
            <div class="col-6 col-sm-4">
              <MgInputData v-model="filtros.fim" type="date" label="Até" />
            </div>
          </div>
        </q-card-section>
      </q-card>

      <div v-if="loading" class="row justify-center q-py-xl">
        <q-spinner color="primary" size="3em" />
      </div>

      <MgEmptyState v-else-if="linhas.length === 0" icon="receipt">
        Nenhum serviço vendido nem nota de serviço no período.
      </MgEmptyState>

      <q-card v-else flat bordered>
        <q-list separator>
          <q-item v-for="l in linhas" :key="chave(l)">
            <q-item-section>
              <div class="row items-center full-width">
                <!-- Serviço: NBS, com o código de tributação embaixo -->
                <div class="q-px-sm col-12 col-md-5">
                  <div class="text-caption text-weight-medium ellipsis-2-lines">
                    <template v-if="l.semcadastro">
                      Serviço sem NBS ou código de tributação no cadastro do produto
                    </template>
                    <template v-else>{{ l.nbscodigo }} {{ l.nbs }}</template>
                  </div>
                  <div class="text-caption text-grey-7 ellipsis">
                    <template v-if="variosMeses">{{ formataMesAno(l.mes) }} · </template>
                    <template v-if="!l.semcadastro">
                      {{ l.tributacaonacionalcodigo }} {{ l.tributacaonacional }}
                    </template>
                  </div>
                  <!-- em digitação ou não autorizadas: já contam em Notas, mas falta enviar -->
                  <div v-for="n in l.pendentes" :key="n.codnotafiscalservico" class="text-caption">
                    <router-link
                      :to="'/nota-servico/' + n.codnotafiscalservico"
                      class="q-link"
                      :class="'text-' + getNfseStatusColor(n.status)"
                    >
                      <template v-if="n.numero">
                        DPS {{ formataNumeroNota(n.numero) }} - S{{ n.serie }}
                      </template>
                      <template v-else>DPS</template>
                      {{ n.status === 'ERR' ? 'não autorizada' : 'em digitação' }}
                      · R$ {{ formataNumero(n.valor) }}
                    </router-link>
                  </div>
                </div>

                <div class="q-px-sm col-4 col-md-2 text-right">
                  <div class="text-caption">R$ {{ formataNumero(l.negocios) }}</div>
                  <div class="text-caption text-grey-7">Negócios</div>
                </div>
                <div class="q-px-sm col-4 col-md-2 text-right">
                  <div class="text-caption">R$ {{ formataNumero(l.notas) }}</div>
                  <div class="text-caption text-grey-7">Notas</div>
                </div>
                <div class="q-px-sm col-4 col-md-2 text-right">
                  <div class="text-caption text-weight-bold text-primary">
                    R$ {{ formataNumero(l.diferenca) }}
                  </div>
                  <div class="text-caption text-grey-7">Diferença</div>
                </div>
              </div>
            </q-item-section>

            <q-item-section side>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="note_add"
                :disable="l.semcadastro"
                @click="abrirGerar(l)"
              >
                <q-tooltip>Gerar a NFS-e consolidada</q-tooltip>
              </q-btn>
            </q-item-section>
          </q-item>

          <!-- Totais do período: a soma das linhas -->
          <q-item>
            <q-item-section>
              <div class="row items-center full-width">
                <div class="q-px-sm col-12 col-md-5">
                  <div class="text-caption text-weight-bold">Total</div>
                </div>
                <div class="q-px-sm col-4 col-md-2 text-right">
                  <div class="text-caption text-weight-bold">
                    R$ {{ formataNumero(totais.negocios) }}
                  </div>
                  <div class="text-caption text-grey-7">Negócios</div>
                </div>
                <div class="q-px-sm col-4 col-md-2 text-right">
                  <div class="text-caption text-weight-bold">
                    R$ {{ formataNumero(totais.notas) }}
                  </div>
                  <div class="text-caption text-grey-7">Notas</div>
                </div>
                <div class="q-px-sm col-4 col-md-2 text-right">
                  <div class="text-caption text-weight-bold text-primary">
                    R$ {{ formataNumero(totais.diferenca) }}
                  </div>
                  <div class="text-caption text-grey-7">Diferença</div>
                </div>
              </div>
            </q-item-section>
            <!-- mesmo espaço do botão das linhas, para os valores ficarem alinhados -->
            <q-item-section side>
              <q-btn flat dense round size="sm" icon="note_add" class="invisible" />
            </q-item-section>
          </q-item>
        </q-list>
      </q-card>
    </div>

    <q-dialog v-model="dialogGerar">
      <q-card flat style="width: 400px; max-width: 90vw">
        <q-form @submit.prevent="gerar">
          <q-item-label header class="text-h6">Gerar NFS-e consolidada</q-item-label>
          <q-separator inset />
          <q-card-section v-if="linhaGerar" class="text-caption text-grey-7 q-pb-none">
            <template v-if="variosMeses">{{ formataMesAno(linhaGerar.mes) }} · </template>
            {{ linhaGerar.nbscodigo }} {{ linhaGerar.nbs }}
            <br />
            Diferença: R$ {{ formataNumero(linhaGerar.diferenca) }}
          </q-card-section>
          <q-card-section>
            <MgInputValor
              v-model="valorGerar"
              label="Valor da nota *"
              prefix="R$"
              :min="0"
              :rules="[(v) => Number(v) > 0 || 'Informe o valor']"
              autofocus
            />
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn
              flat
              label="Gerar"
              color="primary"
              type="submit"
              :disable="!(Number(valorGerar) > 0)"
              :loading="!!store.consolidado.gerando"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>
