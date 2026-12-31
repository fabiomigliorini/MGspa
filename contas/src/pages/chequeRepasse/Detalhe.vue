<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import { notifySuccess, notifyError } from '@components/notify'
import { formataNumero, formataData, formataCodigo, formataDataIso } from '@components/formatters'
import { chequeStatusLabel, chequeStatusColor } from 'src/constants/chequeStatus'
import { abrirPdf } from '@components/abrirPdf'
import MgInputData from '@components/MgInputData.vue'
import MgSelectChequeMotivoDevolucao from '@components/MgSelectChequeMotivoDevolucao.vue'

const route = useRoute()
const $q = useQuasar()

const codchequerepasse = computed(() => Number(route.params.codchequerepasse))
const repasse = ref(null)
const carregando = ref(false)
const processando = ref(false)

const cheques = computed(() =>
  (repasse.value?.cheque_repasse_cheque_s || []).map((pivot) => ({
    ...pivot.cheque,
    codchequerepassecheque: pivot.codchequerepassecheque,
    compensacao: pivot.compensacao,
  })),
)

const totalCheques = computed(() =>
  cheques.value.reduce((soma, c) => soma + Number(c.valor || 0), 0),
)

// === Devolução de cheque ===
const devDialog = ref(false)
const devSalvando = ref(false)
const devModel = ref({
  codchequerepassecheque: null,
  codcheque: null,
  codchequemotivodevolucao: null,
  data: formataDataIso(new Date()),
  observacoes: '',
})

function abrirDevolucao(row) {
  devModel.value = {
    codchequerepassecheque: row.codchequerepassecheque,
    codcheque: row.codcheque,
    codchequemotivodevolucao: null,
    data: formataDataIso(new Date()),
    observacoes: '',
  }
  devDialog.value = true
}

async function confirmarDevolucao() {
  devSalvando.value = true
  try {
    await api.post(
      `v1/cheque-repasse/${codchequerepasse.value}/cheque/${devModel.value.codchequerepassecheque}/devolver`,
      {
        codchequemotivodevolucao: devModel.value.codchequemotivodevolucao,
        data: devModel.value.data,
        observacoes: devModel.value.observacoes,
      },
    )
    notifySuccess('Cheque devolvido')
    devDialog.value = false
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao devolver cheque')
  } finally {
    devSalvando.value = false
  }
}

async function carregar() {
  carregando.value = true
  try {
    const { data } = await api.get(`v1/cheque-repasse/${codchequerepasse.value}`)
    repasse.value = data
  } catch (e) {
    notifyError(e, 'Erro ao carregar repasse')
  } finally {
    carregando.value = false
  }
}

const toggleInativo = () => {
  if (repasse.value.inativo) {
    reativar()
    return
  }
  $q.dialog({
    title: 'Inativar repasse',
    message:
      'Inativar este repasse devolve os cheques ainda "Repassados" para "À Repassar". Confirma?',
    ok: { label: 'Confirmar', color: 'primary', flat: true },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
  }).onOk(inativar)
}

async function inativar() {
  processando.value = true
  try {
    const { data } = await api.post(`v1/cheque-repasse/${codchequerepasse.value}/inativo`)
    repasse.value = data
    notifySuccess('Repasse inativado')
  } catch (e) {
    notifyError(e, 'Erro ao inativar repasse')
  } finally {
    processando.value = false
  }
}

async function reativar() {
  processando.value = true
  try {
    const { data } = await api.delete(`v1/cheque-repasse/${codchequerepasse.value}/inativo`)
    repasse.value = data
    notifySuccess('Repasse reativado')
  } catch (e) {
    notifyError(e, 'Erro ao reativar repasse')
  } finally {
    processando.value = false
  }
}

function imprimirBordero() {
  abrirPdf(
    api,
    `v1/cheque-repasse/${codchequerepasse.value}/pdf`,
    {},
    { title: 'Borderô de Repasse' },
  )
}

onMounted(carregar)
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <q-inner-loading :showing="carregando">
        <q-spinner-dots color="primary" size="40px" />
      </q-inner-loading>

      <template v-if="repasse">
        <!-- Cabeçalho: situação, título e resumo; borderô e inativar à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar
              icon="move_up"
              :color="repasse.inativo ? 'orange-7' : 'green-6'"
              text-color="white"
            />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">
                Repasse {{ formataCodigo(repasse.codchequerepasse) }}
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <q-btn flat dense round size="sm" color="grey-7" icon="print" @click="imprimirBordero">
              <q-tooltip>Borderô</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              :icon="repasse.inativo ? 'play_arrow' : 'pause'"
              :loading="processando"
              @click="toggleInativo"
            >
              <q-tooltip>{{ repasse.inativo ? 'Reativar' : 'Inativar' }}</q-tooltip>
            </q-btn>
          </div>
        </div>

        <!-- Resumo -->
        <div class="row q-col-gutter-md q-mb-md">
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Portador</div>
              <div class="text-h6 text-grey-8 ellipsis">{{ repasse.portador?.portador }}</div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Data</div>
              <div class="text-h6 text-grey-8">{{ formataData(repasse.data) }}</div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Situação</div>
              <div class="q-mt-xs">
                <q-badge
                  :color="repasse.inativo ? 'orange-7' : 'green-6'"
                  :label="repasse.inativo ? 'Inativo' : 'Ativo'"
                />
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Total</div>
              <div class="text-h6 text-weight-bold">R$ {{ formataNumero(totalCheques) }}</div>
              <div class="text-caption text-grey-7">{{ cheques.length }} cheque(s)</div>
            </q-card>
          </div>
        </div>

        <!-- Observações -->
        <q-card v-if="repasse.observacoes" flat bordered class="q-mb-md">
          <q-item-label header>Observações</q-item-label>
          <q-card-section class="q-pt-none" style="white-space: pre-line">{{
            repasse.observacoes
          }}</q-card-section>
        </q-card>

        <!-- Cheques -->
        <q-card flat bordered>
          <q-item-label header class="row items-center no-wrap">
            Cheques
            <q-badge rounded color="grey-6" :label="cheques.length" class="q-ml-xs" />
          </q-item-label>
          <q-list v-if="cheques.length" separator>
            <q-item v-for="c in cheques" :key="c.codcheque">
              <q-item-section>
                <q-item-label>
                  <router-link
                    :to="{ name: 'cheque-detalhe', params: { codcheque: c.codcheque } }"
                    class="text-primary"
                    style="text-decoration: none"
                    >{{ formataCodigo(c.codcheque) }}</router-link
                  >
                  <q-badge
                    :color="chequeStatusColor(c.indstatus)"
                    :label="chequeStatusLabel(c.indstatus)"
                    class="q-ml-sm"
                  />
                </q-item-label>
                <q-item-label caption>
                  {{ c.banco?.banco ?? c.codbanco }} · Ag. {{ c.agencia }} · {{ c.contacorrente }} ·
                  Nº {{ c.numero }}
                </q-item-label>
                <q-item-label v-if="c.pessoa" caption class="text-weight-medium">
                  {{ c.pessoa.pessoa }}
                </q-item-label>
                <q-item-label
                  v-for="emit in c.cheque_emitente_s"
                  :key="emit.codchequeemitente"
                  caption
                >
                  {{ emit.emitente }}
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <q-item-label class="text-weight-bold">{{ formataNumero(c.valor) }}</q-item-label>
                <q-item-label caption>{{ formataData(c.vencimento) }}</q-item-label>
              </q-item-section>
              <q-item-section v-if="c.indstatus === 2 && !repasse.inativo" side>
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="assignment_return"
                  @click="abrirDevolucao(c)"
                >
                  <q-tooltip>Devolver cheque</q-tooltip>
                </q-btn>
              </q-item-section>
            </q-item>
          </q-list>
          <q-card-section v-else class="text-grey-7">Nenhum cheque neste repasse</q-card-section>
        </q-card>
      </template>
    </div>

    <!-- Dialog de devolução -->
    <q-dialog v-model="devDialog">
      <q-card bordered flat style="width: 440px; max-width: 90vw">
        <q-item-label header class="text-h6">
          Devolver cheque {{ formataCodigo(devModel.codcheque) }}
        </q-item-label>
        <q-form @submit.prevent="confirmarDevolucao">
          <q-separator inset />
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-12">
                <MgSelectChequeMotivoDevolucao
                  v-model="devModel.codchequemotivodevolucao"
                  outlined
                  label="Motivo da devolução"
                  autofocus
                  :rules="[(v) => !!v || 'Selecione o motivo']"
                />
              </div>
              <div class="col-12">
                <MgInputData
                  v-model="devModel.data"
                  label="Data da devolução"
                  :rules="[(v) => !!v || 'Informe a data']"
                />
              </div>
              <div class="col-12">
                <MgInput
                  v-model="devModel.observacoes"
                  outlined
                  type="textarea"
                  label="Observações"
                  maxlength="200"
                  autogrow
                />
              </div>
            </div>
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right" class="text-primary">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Devolver" type="submit" :loading="devSalvando" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>
