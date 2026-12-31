<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import { useTipoTituloStore } from 'src/stores/tipoTituloStore'
import { notifySuccess, notifyError } from '@components/notify'

const $q = useQuasar()
const store = useTipoTituloStore()

const dialog = ref(false)
const isNovo = ref(true)
const saving = ref(false)

const naturezaOptions = [
  { label: 'A Receber', value: 'R' },
  { label: 'A Pagar', value: 'P' },
]

const emptyModel = () => ({
  codtipotitulo: null,
  tipotitulo: '',
  observacoes: '',
  natureza: null,
  movimentaportador: false,
  pagar: false,
  receber: false,
})

const model = ref(emptyModel())

const columns = [
  {
    name: 'codtipotitulo',
    label: '#',
    field: 'codtipotitulo',
    align: 'left',
    format: (v) => '#' + String(v).padStart(8, '0'),
  },
  { name: 'tipotitulo', label: 'Descrição', field: 'tipotitulo', align: 'left' },
  { name: 'direcao', label: 'Direção', field: 'direcao', align: 'center' },
  { name: 'natureza', label: 'Natureza', field: 'natureza', align: 'center' },
  {
    name: 'movimentaportador',
    label: 'Movimenta Portador',
    field: 'movimentaportador',
    align: 'center',
  },
  { name: 'inativo', label: 'Status', field: 'inativo', align: 'center' },
  { name: 'acoes', label: '', field: 'acoes', align: 'right' },
]

const abrirNovo = () => {
  isNovo.value = true
  model.value = emptyModel()
  dialog.value = true
}

const abrirEditar = (row) => {
  isNovo.value = false
  model.value = {
    codtipotitulo: row.codtipotitulo,
    tipotitulo: row.tipotitulo,
    observacoes: row.observacoes || '',
    natureza: row.natureza,
    movimentaportador: !!row.movimentaportador,
    pagar: !!row.pagar,
    receber: !!row.receber,
  }
  dialog.value = true
}

const payload = () => ({
  tipotitulo: model.value.tipotitulo,
  observacoes: model.value.observacoes,
  natureza: model.value.natureza,
  movimentaportador: model.value.movimentaportador,
  pagar: model.value.pagar,
  receber: model.value.receber,
})

const submit = () => (isNovo.value ? criar() : atualizar())

const criar = async () => {
  saving.value = true
  try {
    const { data } = await api.post('v1/tipo-titulo', payload())
    store.upsertLocal(data.data)
    notifySuccess('Tipo de título criado')
    dialog.value = false
  } catch (e) {
    notifyError(e, 'Erro ao criar')
  } finally {
    saving.value = false
  }
}

const atualizar = async () => {
  saving.value = true
  try {
    const { data } = await api.put(`v1/tipo-titulo/${model.value.codtipotitulo}`, payload())
    store.upsertLocal(data.data)
    notifySuccess('Tipo de título atualizado')
    dialog.value = false
  } catch (e) {
    notifyError(e, 'Erro ao atualizar')
  } finally {
    saving.value = false
  }
}

const toggleInativo = async (row) => {
  try {
    const { data } = row.inativo
      ? await api.delete(`v1/tipo-titulo/${row.codtipotitulo}/inativo`)
      : await api.post(`v1/tipo-titulo/${row.codtipotitulo}/inativo`)
    store.upsertLocal(data.data)
    notifySuccess(data.data.inativo ? 'Inativado' : 'Reativado')
  } catch (e) {
    notifyError(e, 'Erro ao alterar status')
  }
}

const excluir = (row) => {
  $q.dialog({
    title: 'Excluir',
    message: `Confirma excluir "${row.tipotitulo}"?`,
    ok: { label: 'Excluir', color: 'red-5', flat: true },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
  }).onOk(async () => {
    try {
      await api.delete(`v1/tipo-titulo/${row.codtipotitulo}`)
      store.removeLocal(row.codtipotitulo)
      notifySuccess('Tipo de título excluído')
    } catch (e) {
      notifyError(e, 'Erro ao excluir')
    }
  })
}

const carregarMais = async (index, done) => {
  await store.fetchItems(false)
  done(!store.hasMore)
}

onMounted(() => {
  store.fetchItems(true)
})
</script>

<template>
  <q-page>
    <q-infinite-scroll @load="carregarMais" :offset="250" :disable="!store.hasMore">
      <div class="q-pa-md" style="margin: auto; max-width: 1086px">
        <q-table
          :rows="store.items"
          :columns="columns"
          row-key="codtipotitulo"
          flat
          bordered
          :loading="store.loading"
          hide-pagination
          :rows-per-page-options="[0]"
          :pagination="{ rowsPerPage: 0 }"
          no-data-label="Nenhum tipo de título encontrado"
        >
          <template #body-cell-codtipotitulo="props">
            <q-td :props="props" class="text-grey-7">{{ props.value }}</q-td>
          </template>

          <template #body-cell-tipotitulo="props">
            <q-td
              :props="props"
              class="text-weight-medium text-primary cursor-pointer"
              style="white-space: normal; word-break: break-word; max-width: 10vw"
              @click="abrirEditar(props.row)"
            >
              {{ props.value }}
            </q-td>
          </template>

          <template #body-cell-direcao="props">
            <q-td
              :props="props"
              style="white-space: normal; word-break: break-word; max-width: 10vw"
            >
              <q-badge v-if="props.row.receber" color="green-6">Receber</q-badge>
              <q-badge v-if="props.row.pagar" color="orange-7">Pagar</q-badge>
            </q-td>
          </template>

          <template #body-cell-natureza="props">
            <q-td
              :props="props"
              style="white-space: normal; word-break: break-word; max-width: 10vw"
            >
              <q-badge v-if="props.row.natureza === 'R'" color="green-6">A Receber</q-badge>
              <q-badge v-else color="orange-7">A Pagar</q-badge>
            </q-td>
          </template>

          <template #body-cell-movimentaportador="props">
            <q-td :props="props" class="text-grey-8">
              <q-icon v-if="props.row.movimentaportador" name="done" size="xs" />
            </q-td>
          </template>

          <template #body-cell-inativo="props">
            <q-td :props="props">
              <q-badge v-if="props.row.inativo" color="orange-7">Inativo</q-badge>
              <q-badge v-else color="green-6">Ativo</q-badge>
            </q-td>
          </template>

          <template #body-cell-acoes="props">
            <q-td :props="props">
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="edit"
                @click="abrirEditar(props.row)"
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                :icon="props.row.inativo ? 'play_arrow' : 'pause'"
                @click="toggleInativo(props.row)"
              >
                <q-tooltip>{{ props.row.inativo ? 'Reativar' : 'Inativar' }}</q-tooltip>
              </q-btn>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="delete"
                @click="excluir(props.row)"
              >
                <q-tooltip>Excluir</q-tooltip>
              </q-btn>
            </q-td>
          </template>
        </q-table>
      </div>

      <template #loading>
        <div class="row justify-center q-my-md">
          <q-spinner-dots color="primary" size="32px" />
        </div>
      </template>
    </q-infinite-scroll>

    <q-page-sticky position="bottom-right" :offset="[18, 18]">
      <q-btn fab icon="add" color="primary" @click="abrirNovo">
        <q-tooltip anchor="center left" self="center right">Novo Tipo de Título</q-tooltip>
      </q-btn>
    </q-page-sticky>

    <q-dialog v-model="dialog">
      <q-card bordered flat style="width: 500px; max-width: 90vw">
        <q-item-label header class="text-h6">
          {{ isNovo ? 'Novo tipo de título' : 'Editar tipo de título' }}
        </q-item-label>
        <q-form @submit.prevent="submit">
          <q-separator inset />
          <q-card-section>
            <div class="row q-col-gutter-md">
              <div class="col-12">
                <MgInput
                  v-model="model.tipotitulo"
                  outlined
                  label="Descrição"
                  maxlength="20"
                  autofocus
                  :rules="[(v) => !!v || 'Obrigatório']"
                />
              </div>

              <div class="col-12">
                <q-select
                  v-model="model.natureza"
                  :options="naturezaOptions"
                  emit-value
                  map-options
                  outlined
                  label="Natureza"
                  hint="O sinal com que o título nasce"
                  :rules="[(v) => !!v]"
                />
              </div>

              <div class="col-6">
                <q-checkbox v-model="model.receber" label="Receber" />
              </div>
              <div class="col-6">
                <q-checkbox v-model="model.pagar" label="Pagar" />
              </div>
              <div class="col-12">
                <q-checkbox
                  v-model="model.movimentaportador"
                  label="A implantação movimenta o portador"
                />
              </div>

              <div class="col-12">
                <MgInput
                  v-model="model.observacoes"
                  outlined
                  label="Observações"
                  maxlength="255"
                  type="textarea"
                  autogrow
                />
              </div>
            </div>
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right" class="text-primary">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Salvar" type="submit" :loading="saving" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>
