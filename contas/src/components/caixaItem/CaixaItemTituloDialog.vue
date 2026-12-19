<script setup>
// Gerar o título a pagar ao parceiro pela conta corrente da maquineta (TASK-305). O valor sugere
// o saldo no fim do período da tela e é o débito cheio na conta; a comissão (% do cadastro da
// maquineta, ou em R$: um recalcula o outro) desconta e os outros (taxa de fechamento, com a
// descrição) somam ou descontam: o título sai por valor − comissão + outros, tudo gravado no
// próprio débito, sem ajuste. Vencimento sugerido = a data do título + o prazo do cadastro;
// no passado vale, com aviso (é o boleto que o parceiro mandou). A data é a do fechamento do
// parceiro (sugere o fim do período da tela): é onde o débito cai no extrato e a transação e o
// número do título. O título nasce em aberto, sem portador, com o parceiro, a filial e a conta
// contábil da maquineta, e é pago pelo caminho normal do contas.
import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import { formataNumero } from '@components/formatters'
import { hoje, agora } from '@components/utils/datas'
import { useCaixaItemStore } from 'src/stores/caixaItemStore'

const store = useCaixaItemStore()
const { item, conta, tituloDialog, tituloModel, salvando } = storeToRefs(store)

const centavos = (v) => Math.round(v * 100) / 100

// a comissão em R$ segue o % (e o valor); digitada em R$, o % é que se recalcula
function mudouValor(v) {
  tituloModel.value.valor = v
  const p = tituloModel.value.percentual
  if (v && p !== null) tituloModel.value.comissao = centavos((v * p) / 100)
}
function mudouPercentual(p) {
  tituloModel.value.percentual = p
  const v = tituloModel.value.valor
  tituloModel.value.comissao = v && p !== null ? centavos((v * p) / 100) : null
}
function mudouComissao(c) {
  tituloModel.value.comissao = c
  const v = tituloModel.value.valor
  tituloModel.value.percentual = v && c !== null ? centavos((c / v) * 100) : null
}

const valorTitulo = computed(() =>
  centavos(
    (tituloModel.value.valor || 0) -
      (tituloModel.value.comissao || 0) +
      (tituloModel.value.outros || 0),
  ),
)
const vencido = computed(
  () => !!tituloModel.value.vencimento && tituloModel.value.vencimento.slice(0, 10) < hoje(),
)

// lê o valor do form (ISO), não o texto que o MgInputData passa às rules
const naoFuturo = () =>
  !tituloModel.value.transacao || tituloModel.value.transacao <= agora() || 'Não pode ser no futuro'
const tituloPositivo = () => valorTitulo.value > 0 || 'A comissão e os outros passam do valor'
</script>

<template>
  <q-dialog v-model="tituloDialog">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">Gerar título a pagar</q-item-label>
      <q-form class="col column no-wrap" @submit.prevent="store.gerarTitulo">
        <q-separator inset />
        <q-card-section class="text-caption text-grey-7 q-pb-none">
          Para {{ item?.pessoa }} ({{ item?.filial }}, {{ item?.contacontabil }}). Saldo do período:
          R$ {{ formataNumero(conta?.saldofinal ?? 0) }}.
        </q-card-section>
        <q-card-section class="col scroll">
          <!-- os valores na coluna da direita, como uma conta: valor − comissão ± outros = título -->
          <div class="row q-col-gutter-md">
            <div class="col-6 offset-6">
              <MgInputValor
                :model-value="tituloModel.valor"
                label="Valor"
                autofocus
                hide-bottom-space
                :rules="[(v) => v > 0 || 'Informe o valor']"
                lazy-rules
                @update:model-value="mudouValor"
              />
            </div>
            <div class="col-6">
              <MgInputValor
                :model-value="tituloModel.percentual"
                label="Comissão"
                suffix="%"
                :min="0"
                :max="100"
                @update:model-value="mudouPercentual"
              />
            </div>
            <div class="col-6">
              <MgInputValor
                :model-value="tituloModel.comissao"
                label="(−) Comissão"
                prefix="R$"
                :min="0"
                @update:model-value="mudouComissao"
              />
            </div>
            <div class="col-6">
              <MgInput
                v-model="tituloModel.outrosdescricao"
                label="O que é"
                maxlength="100"
                hide-bottom-space
                :rules="[(v) => !tituloModel.outros || !!(v || '').trim() || 'Diga o que é']"
              />
            </div>
            <div class="col-6">
              <MgInputValor v-model="tituloModel.outros" label="(±) Outros" prefix="R$" />
            </div>
            <div class="col-6 offset-6">
              <q-separator />
              <q-field
                :model-value="valorTitulo"
                label="(=) Valor do título"
                stack-label
                borderless
                hide-bottom-space
                :rules="[tituloPositivo]"
              >
                <template #control>
                  <div class="full-width text-right text-h6 text-primary">
                    R$ {{ formataNumero(valorTitulo) }}
                  </div>
                </template>
              </q-field>
            </div>
          </div>
          <q-separator class="q-my-md" />
          <div class="row q-col-gutter-md">
            <div class="col-12 col-sm-6">
              <MgInputData
                v-model="tituloModel.vencimento"
                label="Vencimento"
                :rules="[(v) => !!v || 'Obrigatório']"
              />
              <div v-if="vencido" class="text-caption text-orange-9 row no-wrap items-center">
                <q-icon name="warning" size="xs" class="q-mr-xs" />
                O vencimento já passou
              </div>
            </div>
            <div class="col-12 col-sm-6">
              <MgInputData
                v-model="tituloModel.transacao"
                type="timestamp"
                default-time="keep"
                label="Data do fechamento"
                :rules="[(v) => !!v || 'Obrigatório', naoFuturo]"
              />
            </div>
            <div class="col-12">
              <MgInput v-model="tituloModel.observacoes" label="Observação" maxlength="200" />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Gerar título" color="primary" type="submit" :loading="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
