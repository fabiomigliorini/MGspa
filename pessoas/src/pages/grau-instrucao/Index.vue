<script setup>
import MgInput from '@components/MgInput.vue'
import { defineAsyncComponent, ref, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { grauInstrucaoStore } from 'src/stores/grau-instrucao'

const MGLayout = defineAsyncComponent(() => import('layouts/MGLayout.vue'))

const $q = useQuasar()
const store = grauInstrucaoStore()

const grausInstrucao = ref([])
const loading = ref(false)
const dialog = ref(false)
const editando = ref(false)
const model = ref({ grauinstrucao: '' })
const filtro = ref({
  grauinstrucao: null,
  status: 'ativos',
})

const statusOptions = [
  { label: 'Ativos', value: 'ativos' },
  { label: 'Inativos', value: 'inativos' },
  { label: 'Todos', value: 'todos' },
]
const pagination = ref({
  rowsPerPage: 0,
})

const columns = [
  {
    name: 'codgrauinstrucao',
    label: 'Código',
    field: 'codgrauinstrucao',
    align: 'left',
    sortable: true,
  },
  {
    name: 'grauinstrucao',
    label: 'Descrição',
    field: 'grauinstrucao',
    align: 'left',
    sortable: true,
  },
  {
    name: 'inativo',
    label: 'Status',
    field: 'inativo',
    align: 'center',
  },
  {
    name: 'acoes',
    label: 'Ações',
    field: 'acoes',
    align: 'center',
  },
]

const buscar = async () => {
  loading.value = true
  $q.loadingBar.start()
  try {
    store.filtro = filtro.value
    await store.index()
    grausInstrucao.value = store.grausInstrucao
  } catch (error) {
    console.log(error)
    $q.notify({
      type: 'negative',
      message: 'Erro ao carregar graus de instrução',
    })
  } finally {
    loading.value = false
    $q.loadingBar.stop()
  }
}

const abrirNovo = () => {
  model.value = { grauinstrucao: '' }
  editando.value = false
  dialog.value = true
}

const abrirEditar = (item) => {
  model.value = { ...item }
  editando.value = true
  dialog.value = true
}

const salvar = async () => {
  if (!model.value.grauinstrucao || model.value.grauinstrucao.trim() === '') {
    $q.notify({
      type: 'warning',
      message: 'Informe a descrição',
    })
    return
  }

  loading.value = true
  try {
    if (editando.value) {
      await store.update(model.value.codgrauinstrucao, model.value)
      $q.notify({
        type: 'positive',
        message: 'Grau de instrução atualizado com sucesso',
      })
    } else {
      await store.store(model.value)
      $q.notify({
        type: 'positive',
        message: 'Grau de instrução criado com sucesso',
      })
    }
    grausInstrucao.value = store.grausInstrucao
    dialog.value = false
  } catch (error) {
    console.log(error)
    $q.notify({
      type: 'negative',
      message: 'Erro ao salvar grau de instrução',
    })
  } finally {
    loading.value = false
  }
}

const toggleInativo = async (item) => {
  loading.value = true
  try {
    if (item.inativo) {
      await store.ativar(item.codgrauinstrucao)
      $q.notify({
        type: 'positive',
        message: 'Grau de instrução ativado com sucesso',
      })
    } else {
      await store.inativar(item.codgrauinstrucao)
      $q.notify({
        type: 'positive',
        message: 'Grau de instrução inativado com sucesso',
      })
    }
    grausInstrucao.value = store.grausInstrucao
  } catch (error) {
    console.log(error)
    $q.notify({
      type: 'negative',
      message: 'Erro ao alterar status',
    })
  } finally {
    loading.value = false
  }
}

const excluir = (item) => {
  $q.dialog({
    title: 'Confirmar exclusão',
    message: `Deseja realmente excluir o grau de instrução "${item.grauinstrucao}"?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    loading.value = true
    try {
      await store.destroy(item.codgrauinstrucao)
      grausInstrucao.value = store.grausInstrucao
      $q.notify({
        type: 'positive',
        message: 'Grau de instrução excluído com sucesso',
      })
    } catch (error) {
      console.log(error)
      $q.notify({
        type: 'negative',
        message: 'Erro ao excluir grau de instrução. Verifique se não está em uso.',
      })
    } finally {
      loading.value = false
    }
  })
}

onMounted(() => {
  buscar()
})
</script>

<template>
  <MGLayout drawer>
    <template #tituloPagina> Graus de Instrução </template>

    <template #content>
      <div class="q-pa-md">
        <q-table
          :rows="grausInstrucao"
          :columns="columns"
          row-key="codgrauinstrucao"
          :loading="loading"
          :pagination="pagination"
          hide-pagination
          flat
          bordered
        >
          <template v-slot:body-cell-inativo="props">
            <q-td :props="props">
              <q-chip :color="props.row.inativo ? 'red' : 'green'" text-color="white" dense>
                {{ props.row.inativo ? 'Inativo' : 'Ativo' }}
              </q-chip>
            </q-td>
          </template>

          <template v-slot:body-cell-acoes="props">
            <q-td :props="props">
              <q-btn
                flat
                round
                dense
                size="sm"
                icon="edit"
                color="grey-7"
                @click="abrirEditar(props.row)"
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>
              <q-btn
                flat
                round
                dense
                size="sm"
                :icon="props.row.inativo ? 'play_arrow' : 'pause'"
                color="grey-7"
                @click="toggleInativo(props.row)"
              >
                <q-tooltip>{{ props.row.inativo ? 'Ativar' : 'Inativar' }}</q-tooltip>
              </q-btn>
              <q-btn
                flat
                round
                dense
                size="sm"
                icon="delete"
                color="grey-7"
                @click="excluir(props.row)"
              >
                <q-tooltip>Excluir</q-tooltip>
              </q-btn>
            </q-td>
          </template>

          <template v-slot:no-data>
            <div class="full-width row flex-center q-gutter-sm">
              <q-icon size="2em" name="sentiment_dissatisfied" />
              <span>Nenhum grau de instrução encontrado</span>
            </div>
          </template>
        </q-table>
      </div>

      <q-dialog v-model="dialog">
        <q-card style="min-width: 350px">
          <q-item-label header class="text-h6"
            >{{ editando ? 'Editar' : 'Novo' }} Grau de Instrução</q-item-label
          >

          <q-separator inset />

          <q-card-section>
            <MgInput
              outlined
              v-model="model.grauinstrucao"
              label="Descrição"
              autofocus
              @keyup.enter="salvar"
            />
          </q-card-section>

          <q-separator inset />

          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Salvar" color="primary" @click="salvar" :loading="loading" />
          </q-card-actions>
        </q-card>
      </q-dialog>

      <q-page-sticky position="bottom-right" :offset="[18, 18]">
        <q-fab icon="add" color="accent" @click="abrirNovo" />
      </q-page-sticky>
    </template>

    <template #drawer>
      <div class="q-pa-none q-pt-sm">
        <q-card flat>
          <q-list>
            <q-item-label header>
              Filtros
              <q-btn icon="replay" @click="buscar()" flat dense round color="grey-7" no-caps />
            </q-item-label>
          </q-list>
        </q-card>
        <div class="q-pa-md q-gutter-md">
          <MgInput
            outlined
            v-model="filtro.grauinstrucao"
            label="Buscar"
            @change="buscar"
            clearable
          >
            <template v-slot:prepend>
              <q-icon name="search" />
            </template>
          </MgInput>

          <q-select
            outlined
            v-model="filtro.status"
            :options="statusOptions"
            label="Status"
            emit-value
            map-options
            @update:model-value="buscar"
          />
        </div>
      </div>
    </template>
  </MGLayout>
</template>
