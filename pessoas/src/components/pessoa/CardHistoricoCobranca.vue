<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, onMounted, watch } from 'vue'
import { useQuasar, debounce } from 'quasar'
import { useRoute } from 'vue-router'
import { pessoaStore } from 'stores/pessoa'
import { useAuthStore } from '@components/auth/authStore'
import { tempoRelativo } from '@components/formatters'
import { temMais } from '@components/utils/paginacao'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'

import { notifyError } from '@components/notify'
const $q = useQuasar()
const sPessoa = pessoaStore()
const route = useRoute()
const user = useAuthStore()
const dialogEditarHistorico = ref(false)
const modelCobrancaHistorico = ref([])
const cobrancaNova = ref(false)
const HistoricosCobranca = ref([])
const pagina = ref(1)
// se a rolagem ainda tem o que buscar
const temMaisHistorico = ref(false)
// a última busca pedida: resposta de uma anterior é descartada
let ultimoPedido = 0

const buscarCobrancas = debounce(async () => {
  const pedido = ++ultimoPedido
  temMaisHistorico.value = false
  try {
    const ret = await sPessoa.getCobrancaHistorico(route.params.id, { page: 1 })
    if (pedido !== ultimoPedido) return
    HistoricosCobranca.value = ret.data.data
    pagina.value = 1
    temMaisHistorico.value = temMais(ret.data)
  } catch (error) {
    console.log(error)
  }
}, 500)

const scrollHistorico = async (index, done) => {
  const pedido = ++ultimoPedido
  $q.loadingBar.start()
  try {
    const ret = await sPessoa.getCobrancaHistorico(route.params.id, { page: pagina.value + 1 })
    if (pedido !== ultimoPedido) return
    HistoricosCobranca.value.push(...ret.data.data)
    pagina.value++
    temMaisHistorico.value = temMais(ret.data)
  } catch (error) {
    console.log(error)
    if (pedido === ultimoPedido) temMaisHistorico.value = false
  } finally {
    $q.loadingBar.stop()
    done()
  }
}

const novaCobranca = async () => {
  const ret = await sPessoa.novoHistoricoCobranca(
    route.params.id,
    modelCobrancaHistorico.value.historico,
  )
  if (ret.data.data) {
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: 'Histórico criado!',
    })
    buscarCobrancas()
    dialogEditarHistorico.value = false
  } else {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'warning',
      message: 'Erro, tente novamente',
    })
  }
}

const editarHistorico = (codcobrancahistorico, historico) => {
  cobrancaNova.value = false
  dialogEditarHistorico.value = true
  modelCobrancaHistorico.value = {
    historico: historico,
    codcobrancahistorico: codcobrancahistorico,
  }
}

const deletarHistorico = (codcobrancahistorico) => {
  $q.dialog({
    title: 'Excluir Histórico',
    message: 'Tem certeza que deseja excluir esse histórico de cobrança?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sPessoa.deletaCobrancaHistorico(route.params.id, codcobrancahistorico)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Histórico excluido!',
      })
      buscarCobrancas()
    } catch (error) {
      notifyError(error)
    }
  })
}

const salvarHistorico = async () => {
  try {
    const ret = await sPessoa.salvarHistoricoCobranca(
      route.params.id,
      modelCobrancaHistorico.value.codcobrancahistorico,
      modelCobrancaHistorico.value,
    )
    if (ret.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Histórico alterado',
      })
      dialogEditarHistorico.value = false
      const i = HistoricosCobranca.value.findIndex(
        (item) => item.codcobrancahistorico === modelCobrancaHistorico.value.codcobrancahistorico,
      )
      HistoricosCobranca.value[i] = ret.data.data
    }
  } catch (error) {
    notifyError(error)
  }
}

const submit = () => {
  cobrancaNova.value ? novaCobranca() : salvarHistorico()
}

onMounted(() => {
  buscarCobrancas()
})

watch(
  () => route.params.id,
  (novoId) => {
    if (novoId) {
      buscarCobrancas()
    }
  },
)
</script>

<template>
  <!-- Dialog Editar Histórico -->
  <q-dialog v-model="dialogEditarHistorico">
    <q-card bordered flat style="width: 600px; max-width: 90vw">
      <q-form @submit="submit()">
        <q-item-label header class="text-h6">
          <template v-if="cobrancaNova">Novo Histórico de Cobrança</template>
          <template v-else>Editar Histórico de Cobrança</template>
        </q-item-label>

        <q-separator inset />

        <q-card-section>
          <MgInput
            outlined
            v-model="modelCobrancaHistorico.historico"
            autofocus
            autogrow
            type="textarea"
            input-style="min-height: 5em"
            label="Histórico"
            :rules="[(val) => (val && val.length > 0) || 'Histórico obrigatório']"
          />
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <q-infinite-scroll @load="scrollHistorico" :disable="!temMaisHistorico">
    <q-card bordered flat>
      <q-item-label header class="row items-center no-wrap">
        Histórico de Cobrança
        <q-space />
        <q-btn
          flat
          round
          dense
          icon="add"
          size="sm"
          color="primary"
          v-if="user.temPermissao('Publico')"
          @click="
            ;((dialogEditarHistorico = true), (modelCobrancaHistorico = {}), (cobrancaNova = true))
          "
        />
      </q-item-label>

      <q-list separator v-if="HistoricosCobranca?.length > 0">
        <template
          v-for="historico in HistoricosCobranca"
          v-bind:key="historico.codcobrancahistorico"
        >
          <q-item>
            <q-item-section avatar>
              <q-btn dense round flat icon="history" color="primary" />
            </q-item-section>

            <q-item-section>
              <q-item-label style="white-space: pre-wrap">
                {{ historico.historico }}

                <!-- INFO -->
                <MgInfoCriacao :registro="historico" />
              </q-item-label>

              <q-item-label caption>
                {{ tempoRelativo(historico.criacao) }}
              </q-item-label>
            </q-item-section>

            <q-item-section side>
              <q-item-label caption v-if="user.temPermissao('Publico')">
                <!-- EDITAR -->
                <q-btn
                  flat
                  dense
                  round
                  icon="edit"
                  size="sm"
                  color="grey-7"
                  @click="editarHistorico(historico.codcobrancahistorico, historico.historico)"
                >
                  <q-tooltip>Editar</q-tooltip>
                </q-btn>

                <!-- EXCLUIR -->
                <q-btn
                  flat
                  dense
                  round
                  icon="delete"
                  size="sm"
                  color="grey-7"
                  @click="deletarHistorico(historico.codcobrancahistorico)"
                >
                  <q-tooltip>Excluir</q-tooltip>
                </q-btn>
              </q-item-label>
            </q-item-section>
          </q-item>
        </template>
      </q-list>
      <div v-else class="q-pa-md text-center text-grey">Nenhum histórico de cobrança</div>
    </q-card>
  </q-infinite-scroll>
</template>

<style scoped></style>
