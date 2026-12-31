<script setup>
import MgInput from '@components/MgInput.vue'
import { defineAsyncComponent, ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { certidaoEmissorStore } from 'src/stores/certidao-emissor'

const MGLayout = defineAsyncComponent(() => import('layouts/MGLayout.vue'))

const $q = useQuasar()
const store = certidaoEmissorStore()

const certidaoEmissores = computed(() => store.certidaoEmissores)
const loading = ref(false)
const dialog = ref(false)
const editando = ref(false)
const model = ref({ certidaoemissor: '' })
const filtro = ref({
  certidaoemissor: null,
  inativo: 1,
})

const statusOptions = [
  { label: 'Ativos', value: 1 },
  { label: 'Inativos', value: 2 },
  { label: 'Todos', value: 9 },
]
const pagination = ref({
  rowsPerPage: 0,
})

const columns = [
  {
    name: 'codcertidaoemissor',
    label: 'Código',
    field: 'codcertidaoemissor',
    align: 'left',
    sortable: true,
  },
  {
    name: 'certidaoemissor',
    label: 'Descrição',
    field: 'certidaoemissor',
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
  } catch (error) {
    console.log(error)
    $q.notify({
      type: 'negative',
      message: 'Erro ao carregar certidão emissores',
    })
  } finally {
    loading.value = false
    $q.loadingBar.stop()
  }
}

const carregarMais = async (_index, done) => {
  try {
    await store.index(true)
  } catch (error) {
    console.log(error)
  } finally {
    done()
  }
}

const abrirNovo = () => {
  model.value = { certidaoemissor: '' }
  editando.value = false
  dialog.value = true
}

const abrirEditar = (item) => {
  model.value = { ...item }
  editando.value = true
  dialog.value = true
}

const salvar = async () => {
  if (!model.value.certidaoemissor || model.value.certidaoemissor.trim() === '') {
    $q.notify({
      type: 'warning',
      message: 'Informe a descrição',
    })
    return
  }

  loading.value = true
  try {
    if (editando.value) {
      await store.update(model.value.codcertidaoemissor, model.value)
      $q.notify({
        type: 'positive',
        message: 'Certidão emissor atualizada com sucesso',
      })
    } else {
      await store.store(model.value)
      $q.notify({
        type: 'positive',
        message: 'Certidão emissor criada com sucesso',
      })
    }
    dialog.value = false
  } catch (error) {
    console.log(error)
    $q.notify({
      type: 'negative',
      message: 'Erro ao salvar certidão emissor',
    })
  } finally {
    loading.value = false
  }
}

const toggleInativo = async (item) => {
  loading.value = true
  try {
    if (item.inativo) {
      await store.ativar(item.codcertidaoemissor)
      $q.notify({
        type: 'positive',
        message: 'Certidão emissor ativada com sucesso',
      })
    } else {
      await store.inativar(item.codcertidaoemissor)
      $q.notify({
        type: 'positive',
        message: 'Certidão emissor inativada com sucesso',
      })
    }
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
    message: `Deseja realmente excluir a certidão emissor "${item.certidaoemissor}"?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    loading.value = true
    try {
      await store.destroy(item.codcertidaoemissor)
      $q.notify({
        type: 'positive',
        message: 'Certidão emissor excluída com sucesso',
      })
    } catch (error) {
      console.log(error)
      $q.notify({
        type: 'negative',
        message: 'Erro ao excluir certidão emissor. Verifique se não está em uso.',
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
    <template #tituloPagina>Emissores de Certidões</template>

    <template #content>
      <div class="q-pa-md">
        <q-infinite-scroll @load="carregarMais" :disable="!store.temMaisEmissores" :offset="250">
          <q-table
            :rows="certidaoEmissores"
            :columns="columns"
            row-key="codcertidaoemissor"
            :loading="loading"
            :pagination="pagination"
            hide-pagination
            flat
            bordered
          >
            <template v-slot:body-cell-inativo="props">
              <q-td :props="props">
                <q-chip :color="props.row.inativo ? 'red' : 'green'" text-color="white">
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
                <span>Nenhuma certidão emissor encontrada</span>
              </div>
            </template>
          </q-table>
        </q-infinite-scroll>
      </div>

      <q-dialog v-model="dialog">
        <q-card style="min-width: 400px" class="q-pa-md">
          <q-item-label header class="text-h6"
            >{{ editando ? 'Editar' : 'Nova' }} Certidão Emissor</q-item-label
          >

          <q-separator inset />

          <q-card-section>
            <MgInput
              outlined
              v-model="model.certidaoemissor"
              label="Certidão Emissor"
              maxlength="30"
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
            v-model="filtro.certidaoemissor"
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
            v-model="filtro.inativo"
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
