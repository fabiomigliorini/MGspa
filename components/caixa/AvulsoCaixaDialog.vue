<script setup>
// Ajuste (doc-4, redefinição do dinheiro): acerto do saldo do portador, sem contraparte; é
// movimento do portador, não pagamento. Cai no período da tela, com a data dentro dele (do início
// ao fim; aberto, até agora), e só se cancela, com justificativa. Data, valor (foco nele, com o
// sinal: negativo sai) e o motivo.
import { ref, computed, watch } from 'vue'
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgInputData from '@components/MgInputData.vue'
import { formataTimestampIso } from '@components/formatters'
import { periodoStore, limitePeriodo, dentroDoPeriodo } from '@components/stores/periodoStore'

const store = periodoStore()
const periodo = computed(() => store.periodo)
const noPeriodo = () => dentroDoPeriodo(periodo.value, form.value.transacao)
const vazio = () => ({
  valor: null,
  observacoes: '',
  transacao: formataTimestampIso(limitePeriodo(periodo.value)),
})
const form = ref(vazio())

watch(
  () => store.dialogAvulso,
  (aberto) => {
    if (aberto) form.value = vazio()
  },
)

async function salvar() {
  const f = form.value
  const ok = await store.ajustar({
    valor: f.valor,
    observacoes: f.observacoes,
    transacao: f.transacao,
  })
  if (ok) store.dialogAvulso = false
}
</script>

<template>
  <q-dialog v-model="store.dialogAvulso">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">Ajuste</q-item-label>
        <q-separator inset />
        <q-card-section class="text-caption text-grey-7 q-pb-none">
          Acerto do saldo, sem contraparte. Pagamento, vale e venda não são ajuste. Valor negativo é
          saída.
        </q-card-section>
        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInputData
                v-model="form.transacao"
                type="timestamp"
                default-time="now"
                label="Data"
                :rules="[(v) => !!v, noPeriodo]"
              />
            </div>
            <div class="col-12">
              <MgInputValor
                v-model="form.valor"
                label="Valor"
                prefix="R$"
                autofocus
                :rules="[(v) => !!Number(v) || 'Informe o valor']"
                lazy-rules
              />
            </div>
            <div class="col-12">
              <MgInput
                v-model="form.observacoes"
                label="Motivo do ajuste"
                maxlength="300"
                :rules="[(v) => (v || '').trim().length >= 3]"
                lazy-rules
              />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Lançar" color="primary" type="submit" :loading="store.salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
