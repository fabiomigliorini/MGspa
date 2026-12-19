<script setup>
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { empresaStore } from 'src/stores/empresa'
import { formataMesAno, formataPercentual } from '@components/formatters'
import { hoje, inicioMes, somaMeses } from '@components/utils/datas'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'

// Percentuais do Simples por mes da filial (TASK-280): informados uma vez por mes, a nota
// de servico puxa pela filial e pelo mes da competencia. Na tela Empresas (TASK-298) e' uma
// linha do detalhe da filial com o ultimo mes; os outros ficam na janela do historico.
const props = defineProps({
  codfilial: { type: Number, required: true },
})

const $q = useQuasar()
const sEmpresa = empresaStore()
const lista = ref([])
// A lista vem do mes mais recente para o mais antigo
const ultimo = computed(() => lista.value[0])
const dialogHistorico = ref(false)

function mensagemErro(error, fallback) {
  const errors = error?.response?.data?.errors
  if (errors) return Object.values(errors).flat().join('\n')
  return error?.response?.data?.message || fallback
}

const carregar = async () => {
  try {
    lista.value = await sEmpresa.simplesListar(props.codfilial)
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: mensagemErro(error, 'Erro ao carregar os percentuais do Simples'),
    })
  }
}

watch(() => props.codfilial, carregar, { immediate: true })

// ==================== DIALOG ====================

const dialog = ref(false)
const salvando = ref(false)
const codfilialsimples = ref(null)
const model = ref({})

// A competencia se digita como MM/AAAA; a API recebe o 1o dia do mes ('AAAA-MM-01')
const paraMesAno = (data) => (data ? data.substring(5, 7) + '/' + data.substring(0, 4) : null)
const paraCompetencia = (mes) => mes.substring(3, 7) + '-' + mes.substring(0, 2) + '-01'
const mesValido = (v) => /^(0[1-9]|1[0-2])\/\d{4}$/.test(v || '') || 'Informe o mês (MM/AAAA)'
const positivo = (v) => Number(v) > 0 || 'Informe o percentual'
// No Simples o ISS e' uma fatia do DAS: nunca passa do % total de tributos
const issAteTributos = (v) =>
  !(
    Number(model.value.tributospercentual) > 0 && Number(v) > Number(model.value.tributospercentual)
  ) || 'Não pode passar dos Tributos'

// Novo mes: o seguinte ao ultimo cadastrado (a lista vem do mais recente); sem nenhum, o atual
const abrirNovo = () => {
  const ultimo = lista.value[0]?.competencia
  codfilialsimples.value = null
  model.value = {
    mes: paraMesAno(ultimo ? somaMeses(ultimo, 1) : inicioMes(hoje())),
    tributospercentual: null,
    issaliquota: null,
  }
  dialog.value = true
}

const abrirEditar = (item) => {
  codfilialsimples.value = item.codfilialsimples
  model.value = {
    mes: paraMesAno(item.competencia),
    tributospercentual: item.tributospercentual,
    issaliquota: item.issaliquota,
  }
  dialog.value = true
}

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  const novo = !codfilialsimples.value
  const dados = {
    competencia: paraCompetencia(model.value.mes),
    tributospercentual: model.value.tributospercentual,
    issaliquota: model.value.issaliquota,
  }
  try {
    if (novo) {
      await sEmpresa.simplesCriar(props.codfilial, dados)
    } else {
      await sEmpresa.simplesAtualizar(props.codfilial, codfilialsimples.value, dados)
    }
    await carregar()
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: novo ? 'Percentuais cadastrados!' : 'Percentuais alterados!',
    })
    dialog.value = false
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: mensagemErro(error, 'Erro ao salvar os percentuais'),
      multiLine: true,
    })
  } finally {
    salvando.value = false
  }
}

const excluir = (item) => {
  $q.dialog({
    title: 'Excluir',
    message: `Excluir os percentuais do Simples de ${formataMesAno(item.competencia)}?`,
    cancel: true,
  }).onOk(async () => {
    try {
      await sEmpresa.simplesExcluir(props.codfilial, item.codfilialsimples)
      await carregar()
      $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Excluído!' })
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: mensagemErro(error, 'Erro ao excluir os percentuais'),
      })
    }
  })
}
</script>

<template>
  <!-- Dialog novo/editar mes -->
  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">
        <template v-if="codfilialsimples">Editar Mês do Simples</template>
        <template v-else>Novo Mês do Simples</template>
      </q-item-label>

      <q-form @submit.prevent="salvar">
        <q-separator inset />

        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="model.mes"
                label="Competência"
                mask="##/####"
                inputmode="numeric"
                hint="MM/AAAA"
                autofocus
                :rules="[mesValido]"
              />
            </div>
            <div class="col-6">
              <MgInputValor
                v-model="model.tributospercentual"
                label="Tributos"
                suffix="%"
                :min="0"
                :max="99.99"
                hint="Aprox. do Simples"
                :rules="[positivo]"
              />
            </div>
            <div class="col-6">
              <MgInputValor
                v-model="model.issaliquota"
                label="Alíquota ISS"
                suffix="%"
                :min="0"
                :max="5"
                hint="Efetiva no Simples"
                :rules="[positivo, issAteTributos]"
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
            :loading="salvando"
            :disable="salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <!-- Historico: todos os meses, com editar e excluir -->
  <q-dialog v-model="dialogHistorico">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">Histórico do Simples</q-item-label>

      <q-separator inset />

      <q-list v-if="lista.length" separator class="col scroll">
        <q-item v-for="item in lista" :key="item.codfilialsimples">
          <q-item-section avatar>
            <q-icon name="percent" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ formataMesAno(item.competencia) }}</q-item-label>
            <q-item-label caption>
              Tributos {{ formataPercentual(item.tributospercentual) }} · ISS
              {{ formataPercentual(item.issaliquota) }}
            </q-item-label>
          </q-item-section>
          <q-item-section side>
            <div class="row items-center no-wrap">
              <MgInfoCriacao :registro="item" />
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="edit"
                @click="abrirEditar(item)"
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>
              <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluir(item)">
                <q-tooltip>Excluir</q-tooltip>
              </q-btn>
            </div>
          </q-item-section>
        </q-item>
      </q-list>
      <q-card-section v-else class="text-grey-7">Nenhum mês cadastrado.</q-card-section>

      <q-separator inset />

      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <!-- Linha do detalhe da filial: o ultimo mes -->
  <q-item>
    <q-item-section avatar>
      <q-icon name="percent" color="grey-6" />
    </q-item-section>
    <q-item-section>
      <template v-if="ultimo">
        <q-item-label>Simples {{ formataMesAno(ultimo.competencia) }}</q-item-label>
        <q-item-label caption>
          Tributos {{ formataPercentual(ultimo.tributospercentual) }} · ISS
          {{ formataPercentual(ultimo.issaliquota) }}
        </q-item-label>
      </template>
      <template v-else>
        <q-item-label>Simples</q-item-label>
        <q-item-label caption>
          Nenhum mês cadastrado: a nota de serviço fica com os percentuais em branco.
        </q-item-label>
      </template>
    </q-item-section>
    <q-item-section side>
      <div class="row items-center no-wrap">
        <q-btn
          v-if="lista.length"
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="history"
          @click="dialogHistorico = true"
        >
          <q-tooltip>Histórico do Simples</q-tooltip>
        </q-btn>
        <q-btn flat dense round size="sm" color="primary" icon="add" @click="abrirNovo">
          <q-tooltip>Novo mês do Simples</q-tooltip>
        </q-btn>
      </div>
    </q-item-section>
  </q-item>
</template>
