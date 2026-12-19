<script setup>
import { computed, onMounted, ref } from 'vue'
import { useQuasar } from 'quasar'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import { formataData, formataNumero } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import { pontoStore } from 'stores/ponto'

// Convenção coletiva com vigência (TASK-316): vale a de início mais recente até o dia.
// Dá os percentuais da hora extra, do domingo e do feriado, o prazo da folga a mais, os
// meses do banco de horas e o nome que sai no relatório. O dia apurado grava o percentual
// que valeu, então trocar a convenção não muda período fechado. Só o RH altera.

const $q = useQuasar()
const sPonto = pontoStore()

const convencoes = ref(null)

const carregar = async () => {
  convencoes.value = (await sPonto.convencoes()) || []
}

// a que vale hoje: a de início mais recente até hoje
const vigente = computed(
  () => (convencoes.value || []).find((c) => c.inicio <= hoje())?.codconvencao || null,
)

// --- o formulário, o mesmo para criar e alterar ---

const dialog = ref(false)
const cad = ref({})

const abrirNova = () => {
  const ultima = convencoes.value?.[0]
  cad.value = {
    codconvencao: null,
    convencao: ultima?.convencao || '',
    inicio: null,
    percentualextra: ultima?.percentualextra ?? 60,
    percentualdomingo: ultima?.percentualdomingo ?? 110,
    percentualferiado: ultima?.percentualferiado ?? 100,
    prazofolga: ultima?.prazofolga ?? 30,
    mesesbanco: ultima?.mesesbanco ?? 6,
    observacoes: null,
  }
  dialog.value = true
}

const editar = (c) => {
  cad.value = { ...c }
  dialog.value = true
}

const obrigatorio = (v) =>
  (v !== null && v !== undefined && v !== '') || 'Preenchimento obrigatório'

const salvar = async () => {
  const c = cad.value
  const ret = await sPonto.salvarConvencao(c.codconvencao, {
    convencao: c.convencao,
    inicio: c.inicio,
    percentualextra: c.percentualextra,
    percentualdomingo: c.percentualdomingo,
    percentualferiado: c.percentualferiado,
    prazofolga: c.prazofolga,
    mesesbanco: c.mesesbanco,
    observacoes: c.observacoes,
  })
  if (!ret) return
  dialog.value = false
  carregar()
}

const excluir = (c) => {
  $q.dialog({
    title: 'Excluir a convenção',
    message: `Exclui a convenção de ${formataData(c.inicio)}. Período fechado não muda.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'negative', flat: true },
  }).onOk(async () => {
    if (await sPonto.excluirConvencao(c.codconvencao)) carregar()
  })
}

onMounted(carregar)
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Convenção coletiva</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 760px; margin: auto">
          <div v-if="!convencoes" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <q-card v-else bordered flat class="q-mb-md">
            <q-item-label header class="row items-center no-wrap">
              Convenções, a mais nova em cima
              <q-space />
              <q-btn flat dense round size="sm" color="primary" icon="add" @click="abrirNova()">
                <q-tooltip>Nova convenção</q-tooltip>
              </q-btn>
            </q-item-label>

            <MgEmptyState v-if="!convencoes.length" icon="gavel">
              Nenhuma convenção cadastrada
            </MgEmptyState>

            <q-list separator>
              <q-item v-for="c in convencoes" :key="c.codconvencao">
                <q-item-section avatar>
                  <q-icon name="gavel" :color="c.codconvencao === vigente ? 'primary' : 'grey-6'" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ c.convencao }}
                    <q-badge
                      v-if="c.codconvencao === vigente"
                      color="primary"
                      label="vale hoje"
                      class="q-ml-xs"
                    />
                    <q-badge
                      v-else-if="c.inicio > hoje()"
                      color="orange-8"
                      label="futura"
                      class="q-ml-xs"
                    />
                  </q-item-label>
                  <q-item-label caption>A partir de {{ formataData(c.inicio) }}</q-item-label>
                  <q-item-label caption>
                    Extra {{ formataNumero(c.percentualextra, 0) }}% · domingo
                    {{ formataNumero(c.percentualdomingo, 0) }}% · feriado
                    {{ formataNumero(c.percentualferiado, 0) }}%
                  </q-item-label>
                  <q-item-label caption>
                    Folga a mais em até {{ c.prazofolga }} dias · banco de {{ c.mesesbanco }}
                    {{ c.mesesbanco === 1 ? 'mês' : 'meses' }}
                  </q-item-label>
                  <q-item-label v-if="c.observacoes" caption class="text-grey-8">
                    {{ c.observacoes }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side top>
                  <div class="row no-wrap items-center">
                    <MgInfoCriacao :registro="c" />
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="delete"
                      @click="excluir(c)"
                    >
                      <q-tooltip>Excluir</q-tooltip>
                    </q-btn>
                    <q-btn flat dense round size="sm" color="grey-7" icon="edit" @click="editar(c)">
                      <q-tooltip>Alterar</q-tooltip>
                    </q-btn>
                  </div>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>

          <div class="text-caption text-grey-7">
            Vale a convenção de início mais recente até o dia. O dia apurado grava o percentual que
            valeu: trocar a convenção não muda período com o ponto fechado.
          </div>
        </div>

        <q-dialog v-model="dialog">
          <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw">
            <q-form class="col column no-wrap" @submit.prevent="salvar()">
              <q-item-label header class="text-h6">
                {{ cad.codconvencao ? 'Alterar a convenção' : 'Nova convenção' }}
              </q-item-label>
              <q-separator inset />
              <q-card-section class="col scroll">
                <div class="row q-col-gutter-md">
                  <div class="col-12 col-sm-8">
                    <MgInput
                      v-model="cad.convencao"
                      label="Nome no relatório"
                      maxlength="150"
                      autofocus
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-12 col-sm-4">
                    <MgInputData
                      v-model="cad.inicio"
                      type="date"
                      label="Vale a partir de"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-4">
                    <MgInputValor
                      v-model="cad.percentualextra"
                      label="Hora extra"
                      suffix="%"
                      :decimals="0"
                      :min="50"
                      :max="999"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-4">
                    <MgInputValor
                      v-model="cad.percentualdomingo"
                      label="Domingo"
                      suffix="%"
                      :decimals="0"
                      :min="0"
                      :max="999"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-4">
                    <MgInputValor
                      v-model="cad.percentualferiado"
                      label="Feriado"
                      suffix="%"
                      :decimals="0"
                      :min="0"
                      :max="999"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-6">
                    <MgInputValor
                      v-model="cad.prazofolga"
                      label="Prazo da folga a mais"
                      suffix="dias"
                      :decimals="0"
                      :min="1"
                      :max="365"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-6">
                    <MgInputValor
                      v-model="cad.mesesbanco"
                      label="Banco de horas"
                      suffix="meses"
                      :decimals="0"
                      :min="1"
                      :max="24"
                      :rules="[obrigatorio]"
                    />
                  </div>
                  <div class="col-12">
                    <MgInput
                      v-model="cad.observacoes"
                      type="textarea"
                      autogrow
                      label="Observações"
                      maxlength="2000"
                    />
                  </div>
                </div>
              </q-card-section>
              <q-separator inset />
              <q-card-actions align="right">
                <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
                <q-btn
                  flat
                  label="Salvar"
                  color="primary"
                  type="submit"
                  :loading="sPonto.salvando"
                  :disable="sPonto.salvando"
                />
              </q-card-actions>
            </q-form>
          </q-card>
        </q-dialog>
      </q-page>
    </template>
  </MGLayout>
</template>
