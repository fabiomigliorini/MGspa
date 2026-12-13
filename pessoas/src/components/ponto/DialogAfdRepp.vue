<script setup>
import { ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import MgInputData from '@components/MgInputData.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import { hoje, inicioMes, lerDataBr } from '@components/utils/datas'
import { pontoAparelhoStore } from 'stores/pontoAparelho'

// AFD do REP-P (TASK-313): as marcações do aparelho da loja de uma filial no período, no
// leiaute da Portaria 671, assinado com o certificado do desenvolvedor. É o arquivo que a
// fiscalização pede; sai num zip com a assinatura .p7s.

const dialog = defineModel({ type: Boolean, default: false })

const sAparelho = pontoAparelhoStore()
const { baixando } = storeToRefs(sAparelho)

const codfilial = ref(null)
const inicio = ref(null)
const fim = ref(null)

// abre no mês de hoje até hoje
watch(dialog, (aberto) => {
  if (!aberto) return
  inicio.value = inicioMes(hoje())
  fim.value = hoje()
})

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const validaFim = (v) => {
  const f = lerDataBr(v)
  if (!f || !inicio.value) return true
  return f >= inicio.value || 'O fim vem antes do início'
}

const gerar = async () => {
  if (baixando.value) return
  if (await sAparelho.baixarAfd(codfilial.value, inicio.value, fim.value)) dialog.value = false
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="gerar()">
        <q-item-label header class="text-h6">AFD do aparelho da loja</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="text-caption text-grey-7 q-mb-md">
            As batidas no aparelho da loja (REP-P) da filial no período, no arquivo da Portaria 671,
            assinado.
          </div>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgSelectFilial v-model="codfilial" autofocus :rules="[obrigatorio]" />
            </div>
            <div class="col-6">
              <MgInputData v-model="inicio" type="date" label="De" :rules="[obrigatorio]" />
            </div>
            <div class="col-6">
              <MgInputData
                v-model="fim"
                type="date"
                label="Até"
                :rules="[obrigatorio, validaFim]"
              />
            </div>
          </div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Gerar" color="primary" type="submit" :loading="baixando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
