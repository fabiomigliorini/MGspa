<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { ref } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute } from 'vue-router'
import { pessoaStore } from 'stores/pessoa'
import { useAuthStore } from 'src/stores'
import { api } from 'src/services/api'

import SelectGrupoCliente from '@components/MgSelectGrupoCliente.vue'
import SelectFormaPagamento from '@components/MgSelectFormaPagamento.vue'
import MgInputValor from '@components/MgInputValor.vue'

const $q = useQuasar()
const sPessoa = pessoaStore()
const route = useRoute()
const user = useAuthStore()

const modelDialogCliente = ref(false)
const modelEditar = ref([])
const dialogPdfRelatorio = ref(false)
const pdfRelatorioUrl = ref(null)

const editarCliente = () => {
  modelDialogCliente.value = true
  modelEditar.value = {
    credito: sPessoa.item.credito,
    consumidor: sPessoa.item.consumidor,
    creditobloqueado: sPessoa.item.creditobloqueado,
    mensagemvenda: sPessoa.item.mensagemvenda,
    desconto: sPessoa.item.desconto,
    notafiscal: sPessoa.item.notafiscal,
    codgrupocliente: sPessoa.item.GrupoCliente.codgrupocliente,
    toleranciaatraso: sPessoa.item.toleranciaatraso,
    codformapagamento: sPessoa.item.codformapagamento,
  }
}

const salvarCliente = async () => {
  try {
    const ret = await sPessoa.clienteSalvar(route.params.id, modelEditar.value)
    if (ret.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Alterado',
      })
      sPessoa.item = ret.data.data
      modelDialogCliente.value = false
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.message,
    })
  }
}

const abrirTitulosContas = () =>
  window.open(
    `${process.env.CONTAS_URL}/titulo?codpessoa=${sPessoa.item.codpessoa}&status=A`,
    '_blank',
  )

const abrirRelatorio = async () => {
  try {
    const url = 'v1/titulo/relatorio-pdf?codpessoa=' + sPessoa.item.codpessoa
    const response = await api.get(url, { responseType: 'blob' })
    const blob = new Blob([response.data], { type: 'application/pdf' })
    const blobUrl = URL.createObjectURL(blob)
    if ($q.platform.is.android) {
      window.open(blobUrl, '_blank')
    } else {
      pdfRelatorioUrl.value = blobUrl
      dialogPdfRelatorio.value = true
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || 'Erro ao carregar o relatório',
    })
  }
}

const fecharRelatorio = () => {
  if (pdfRelatorioUrl.value) {
    URL.revokeObjectURL(pdfRelatorioUrl.value)
    pdfRelatorioUrl.value = null
  }
  dialogPdfRelatorio.value = false
}
</script>

<template>
  <q-card bordered flat v-if="sPessoa.item.cliente">
    <q-item-label header class="row items-center no-wrap">
      Dados do Cliente e Crédito
      <q-space />
      <q-btn
        flat
        round
        dense
        icon="edit"
        size="sm"
        color="grey-7"
        v-if="user.temPermissao('Financeiro')"
        @click="editarCliente()"
      />
      <q-btn flat round dense icon="list" size="sm" color="grey-7" @click="abrirTitulosContas">
        <q-tooltip>Ver títulos em aberto!</q-tooltip>
      </q-btn>
      <q-btn flat round dense icon="print" size="sm" color="grey-7" @click="abrirRelatorio()">
        <q-tooltip>Relatório de Títulos em aberto!</q-tooltip>
      </q-btn>
    </q-item-label>
    <q-list class="row">
      <q-item class="col-xs-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="person" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ sPessoa.item.consumidor ? 'Sim' : 'Não' }}
          </q-item-label>
          <q-item-label caption>Consumidor Final</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6" v-if="sPessoa.item.GrupoCliente">
        <q-item-section avatar>
          <q-icon name="groups" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ sPessoa.item.GrupoCliente.grupocliente }}
          </q-item-label>
          <q-item-label caption>Grupo Cliente</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="storefront" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ sPessoa.item.vendedor ? 'Sim' : 'Não' }}
          </q-item-label>
          <q-item-label caption>Vendedor</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="receipt" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            <span v-if="sPessoa.item.notafiscal == 0">Tratamento Padrão</span>
            <span v-if="sPessoa.item.notafiscal == 1">Sempre</span>
            <span v-if="sPessoa.item.notafiscal == 2">Somente Fechamento</span>
            <span v-if="sPessoa.item.notafiscal == 9">Nunca</span>
            <span v-if="sPessoa.item.notafiscal == null">Vazio</span>
          </q-item-label>
          <q-item-label caption>Nota Fiscal</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="inventory_2" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ sPessoa.item.fornecedor ? 'Sim' : 'Não' }}
          </q-item-label>
          <q-item-label caption>Fornecedor</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="shopping_cart" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ sPessoa.item.cliente ? 'Sim' : 'Não' }}
          </q-item-label>
          <q-item-label caption>Cliente</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-12" v-if="sPessoa.item.mensagemvenda">
        <q-item-section avatar>
          <q-icon name="chat" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label style="white-space: pre-line">
            {{ sPessoa.item.mensagemvenda }}
          </q-item-label>
          <q-item-label caption>Mensagem de Venda</q-item-label>
        </q-item-section>
      </q-item>
    </q-list>
  </q-card>

  <!-- Dialog Editar Cliente / Crédito -->
  <q-dialog v-model="modelDialogCliente">
    <q-card bordered flat class="column no-wrap">
      <q-form class="col column no-wrap" @submit="salvarCliente()">
        <q-item-label header class="text-h6"> Editar Cliente e Crédito </q-item-label>

        <q-separator inset />

        <q-card-section class="col scroll">
          <MgInput
            outlined
            autogrow
            v-model="modelEditar.mensagemvenda"
            label="Mensagem de Venda"
            type="textarea"
            class="q-mb-md"
            autofocus
          />

          <select-grupo-cliente v-model="modelEditar.codgrupocliente" class="q-mb-md" clearable />

          <div class="row">
            <div class="col-9">
              <select-forma-pagamento
                v-model="modelEditar.codformapagamento"
                class="q-pr-md"
                clearable
              />
            </div>
            <div class="col-3">
              <MgInputValor
                v-model="modelEditar.desconto"
                label="Desconto"
                suffix="%"
                :decimals="1"
                :min="0.1"
                :max="50"
              />
            </div>
          </div>

          <q-toggle outlined v-model="modelEditar.creditobloqueado" label="Crédito Bloqueado" />

          <div class="row" v-if="!modelEditar.creditobloqueado">
            <div class="col-9" v-if="user.temPermissao('Financeiro')">
              <MgInputValor
                v-model="modelEditar.credito"
                label="Limite de Crédito"
                prefix="R$"
                class="q-pr-md"
              />
            </div>
            <div :class="user.temPermissao('Financeiro') ? 'col-3' : 'col-9 q-pr-md'">
              <MgInputValor
                v-model="modelEditar.toleranciaatraso"
                :decimals="0"
                label="Tolerância a Atraso"
                class="q-mb-md"
              >
                <template v-slot:append>
                  <span class="text-caption">Dias</span>
                </template>
              </MgInputValor>
            </div>
          </div>

          <MgSelect
            outlined
            v-model="modelEditar.notafiscal"
            label="Nota Fiscal"
            :options="[
              { label: 'Tratamento Padrão', value: 0 },
              { label: 'Sempre', value: 1 },
              { label: 'Somente Fechamento', value: 2 },
              { label: 'Nunca', value: 9 },
            ]"
            map-options
            emit-value
            clearable
          />

          <q-toggle outlined v-model="modelEditar.consumidor" label="Consumidor Final" />
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <!-- Dialog Relatório PDF -->
  <q-dialog v-model="dialogPdfRelatorio" @hide="fecharRelatorio">
    <q-card bordered flat style="width: 90vw; height: 90vh; max-width: 90vw">
      <q-item-label header class="text-h6 row items-center no-wrap">
        Relatório de Títulos em Aberto
        <q-space />
        <q-btn flat round dense icon="close" size="sm" color="grey-7" v-close-popup />
      </q-item-label>
      <q-card-section class="q-pt-none" style="height: calc(90vh - 80px)">
        <div
          v-if="pdfRelatorioUrl"
          class="rounded-borders"
          style="width: 100%; height: 100%; overflow: hidden"
        >
          <iframe :src="pdfRelatorioUrl" style="width: 100%; height: 100%; border: none"></iframe>
        </div>
      </q-card-section>
    </q-card>
  </q-dialog>
</template>

<style scoped></style>
