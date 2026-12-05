<script setup>
// Conciliação do investimento (TASK-301): não há extrato; o saldo que o app do banco mostra é
// digitado e a diferença para o razão é o rendimento. A do portador banco fica no detalhe dele
// (components/conciliacao/ConciliacaoBanco.vue).
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataNumero, formataData } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import { useConciliacaoStore } from 'src/stores/conciliacaoStore'
import { portadorTipoLabel, portadorTipoColor } from 'src/constants/portadorTipo'
import LinhaRazao from 'components/conciliacao/LinhaRazao.vue'

const route = useRoute()
const $q = useQuasar()
const store = useConciliacaoStore()
const { tela, portador, de, ate, carregando, salvando } = storeToRefs(store)

// ---- carregar ----
async function carregar() {
  store.codportador = Number(route.params.codportador)
  await store.carregar()
}
onMounted(carregar)
watch(
  () => route.params.codportador,
  (cod) => cod && carregar(),
)
watch([de, ate], () => {
  if (de.value && ate.value) store.carregar()
})

const linhasRazao = computed(() => (tela.value?.movimentos ?? []).filter((l) => !l.fora))

// ---- saldo do banco ----
const dialogSaldo = ref(false)
const diaSaldo = ref(null)
const saldoBanco = ref(null)

function abrirSaldo() {
  diaSaldo.value = hoje()
  saldoBanco.value = null
  dialogSaldo.value = true
}

async function informarSaldo() {
  if (await store.informarSaldo(diaSaldo.value, Number(saldoBanco.value))) dialogSaldo.value = false
}

function apagarSaldo(s) {
  $q.dialog({
    title: 'Apagar o saldo informado',
    message: `Apagar o saldo de ${formataData(s.dia)}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Apagar', color: 'primary', flat: true },
  }).onOk(() => store.informarSaldo(s.dia, null))
}

function lancarRendimento(s) {
  $q.dialog({
    title: 'Lançar o rendimento',
    message: `Lançar R$ ${formataNumero(s.diferenca)} de rendimento em ${formataData(s.dia)}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Lançar', color: 'primary', flat: true },
  }).onOk(() => store.lancarRendimento(s.dia, s.diferenca))
}

const corValor = (v) => (v < 0 ? 'text-red-8' : 'text-blue-8')
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <template v-if="portador">
        <!-- Cabeçalho -->
        <div class="row items-center no-wrap q-mb-md">
          <q-avatar color="grey-8" text-color="grey-4">{{
            portador.portador.slice(0, 1)
          }}</q-avatar>
          <div class="col q-ml-md overflow-hidden">
            <div class="text-h5 ellipsis">Conciliação · {{ portador.portador }}</div>
            <div class="text-caption text-grey-7 ellipsis">
              <q-badge
                :color="portadorTipoColor(portador.tipo)"
                :label="portadorTipoLabel(portador.tipo)"
                class="q-mr-xs"
              />
              {{ portador.filial ?? 'Sem filial' }}
              <template v-if="portador.vinculado">
                · vinculado a {{ portador.vinculado.portador }}
              </template>
            </div>
          </div>
        </div>

        <!-- Período -->
        <q-card flat bordered class="q-mb-md">
          <q-card-section class="row q-col-gutter-md">
            <div class="col-6 col-sm-3">
              <MgInputData v-model="de" label="De" />
            </div>
            <div class="col-6 col-sm-3">
              <MgInputData v-model="ate" label="Até" />
            </div>
          </q-card-section>
        </q-card>

        <!-- Resumo -->
        <div class="row q-col-gutter-md q-mb-md">
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Lançamentos no período</div>
              <div class="text-h6">{{ tela.resumo.razaoPendente }}</div>
              <div class="text-caption text-grey-7">
                R$ {{ formataNumero(tela.resumo.razaoPendenteValor) }}
              </div>
            </q-card>
          </div>
        </div>

        <div class="row q-col-gutter-md q-mb-md">
          <!-- Saldo do banco -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header class="row items-center no-wrap">
                Saldo do banco
                <q-space />
                <q-btn flat dense round size="sm" color="primary" icon="add" @click="abrirSaldo">
                  <q-tooltip>Informar o saldo do app do banco</q-tooltip>
                </q-btn>
              </q-item-label>
              <MgEmptyState v-if="!tela.saldos.length" icon="account_balance" plain>
                Nenhum saldo informado no período.
              </MgEmptyState>
              <q-list v-else separator>
                <q-item v-for="s in tela.saldos" :key="s.dia">
                  <q-item-section>
                    <q-item-label>R$ {{ formataNumero(s.saldobancario) }}</q-item-label>
                    <q-item-label caption>
                      {{ formataData(s.dia) }} · razão
                      {{ s.saldorazao === null ? '—' : 'R$ ' + formataNumero(s.saldorazao) }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label
                      v-if="s.diferenca !== null"
                      :class="s.diferenca === 0 ? 'text-green-8' : corValor(s.diferenca)"
                    >
                      {{ s.diferenca === 0 ? 'bate' : formataNumero(s.diferenca) }}
                    </q-item-label>
                    <div class="row items-center no-wrap">
                      <q-btn
                        v-if="s.diferenca"
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="savings"
                        :loading="salvando"
                        @click="lancarRendimento(s)"
                      >
                        <q-tooltip>Lançar a diferença como rendimento</q-tooltip>
                      </q-btn>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="delete"
                        @click="apagarSaldo(s)"
                      >
                        <q-tooltip>Apagar o saldo informado</q-tooltip>
                      </q-btn>
                    </div>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Razão -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header class="row items-center no-wrap">
                Razão
                <q-badge rounded color="grey-6" :label="linhasRazao.length" class="q-ml-xs" />
              </q-item-label>
              <MgEmptyState v-if="!linhasRazao.length" icon="receipt_long" plain>
                Nada no razão.
              </MgEmptyState>
              <q-list v-else separator>
                <LinhaRazao v-for="l in linhasRazao" :key="l.codportadormovimento" :l="l" dia="" />
              </q-list>
            </q-card>
          </div>
        </div>
      </template>
    </div>

    <q-inner-loading :showing="carregando" color="primary" />

    <!-- Saldo do banco do investimento -->
    <q-dialog v-model="dialogSaldo">
      <q-card flat style="width: 400px; max-width: 90vw">
        <q-form @submit.prevent="informarSaldo">
          <q-item-label header class="text-h6">Saldo do banco</q-item-label>
          <q-separator inset />
          <q-card-section class="text-caption text-grey-7 q-pb-none">
            O saldo que o app do banco mostra no fim do dia. Fica separado do saldo do razão.
          </q-card-section>
          <q-card-section class="row q-col-gutter-md">
            <div class="col-6">
              <MgInputData
                v-model="diaSaldo"
                label="Dia"
                autofocus
                :rules="[(v) => !!v || 'Obrigatório']"
              />
            </div>
            <div class="col-6">
              <MgInputValor
                v-model="saldoBanco"
                label="Saldo"
                :rules="[(v) => (v !== null && v !== '') || 'Obrigatório']"
              />
            </div>
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Salvar" color="primary" type="submit" :loading="salvando" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>
