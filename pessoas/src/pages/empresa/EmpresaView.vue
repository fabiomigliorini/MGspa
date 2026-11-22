<script setup>
import MgInput from '@components/MgInput.vue'
import { formataCodigo, formataTimestamp } from '@components/formatters'
import { ref, onMounted, defineAsyncComponent, computed } from 'vue'
import { empresaStore } from 'src/stores/empresa'
import { useQuasar } from 'quasar'
import { useRoute, useRouter } from 'vue-router'

const MGLayout = defineAsyncComponent(() => import('layouts/MGLayout.vue'))

const sEmpresa = empresaStore()
const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const loading = ref(false)
const filtroFilial = ref('')

const buscarFiliais = async () => {
  sEmpresa.filtroFilial.filial = filtroFilial.value
  await sEmpresa.buscarFiliais(route.params.codempresa)
}

const modoEmissaoLabel = computed(() => {
  const modos = {
    1: 'Normal',
    9: 'Offline',
  }
  return modos[sEmpresa.item.modoemissaonfce] || '-'
})

const contingenciaFormatada = computed(() => {
  if (!sEmpresa.item.contingenciadata) return '-'
  return formataTimestamp(sEmpresa.item.contingenciadata)
})

const criacaoFormatada = computed(() => {
  if (!sEmpresa.item.criacao) return '-'
  return formataTimestamp(sEmpresa.item.criacao)
})

const alteracaoFormatada = computed(() => {
  if (!sEmpresa.item.alteracao) return '-'
  return formataTimestamp(sEmpresa.item.alteracao)
})

const carregarEmpresa = async () => {
  loading.value = true
  try {
    await sEmpresa.get(route.params.codempresa)
  } catch (error) {
    console.log(error)
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: 'Erro ao carregar empresa',
    })
    router.push('/empresa')
  } finally {
    loading.value = false
  }
}

const confirmarExclusao = () => {
  if (sEmpresa.filiais.length > 0) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: 'Não é possível excluir uma empresa que possui filiais. Exclua as filiais primeiro.',
    })
    return
  }

  $q.dialog({
    title: 'Confirmar Exclusão',
    message: `Para excluir a empresa "${sEmpresa.item.empresa}", digite EXCLUIR abaixo:`,
    prompt: {
      model: '',
      type: 'text',
      isValid: (val) => val === 'EXCLUIR',
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sEmpresa.removerEmpresa(sEmpresa.item.codempresa)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'check',
        message: 'Empresa excluída com sucesso!',
      })
      router.push('/empresa')
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response?.data?.message || 'Erro ao excluir empresa',
      })
    }
  })
}

onMounted(() => {
  carregarEmpresa()
  buscarFiliais()
})
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Detalhes da Empresa</span>
    </template>

    <template #botaoVoltar>
      <q-btn flat dense round to="/empresa" icon="arrow_back" aria-label="Voltar" />
    </template>

    <template #content>
      <q-page>
        <div
          v-if="!loading && sEmpresa.item.codempresa"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- Cabeçalho: ícone, código e nome da empresa -->
          <div class="row items-center no-wrap q-mb-md">
            <q-avatar color="grey-8" text-color="grey-4" icon="business" />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">
                #{{ sEmpresa.item.codempresa }} {{ sEmpresa.item.empresa }}
              </div>
            </div>
          </div>

          <div class="row q-col-gutter-md">
            <!-- COLUNA PRINCIPAL -->
            <div class="col-xs-12 col-md-8">
              <!-- CARD DETALHES -->
              <q-card bordered flat>
                <q-item-label header class="row items-center no-wrap">
                  Detalhes da Empresa
                  <q-space />
                  <q-btn
                    flat
                    round
                    dense
                    icon="edit"
                    size="sm"
                    color="grey-7"
                    :to="'/empresa/' + sEmpresa.item.codempresa + '/editar'"
                  >
                    <q-tooltip>Editar</q-tooltip>
                  </q-btn>
                  <q-btn
                    flat
                    round
                    dense
                    icon="delete"
                    size="sm"
                    color="grey-7"
                    @click="confirmarExclusao"
                  >
                    <q-tooltip>Excluir</q-tooltip>
                  </q-btn>
                  <q-btn flat round dense icon="info" size="sm" color="grey-7">
                    <q-tooltip>
                      <div>Criado em: {{ criacaoFormatada }}</div>
                      <div>Alterado em: {{ alteracaoFormatada }}</div>
                    </q-tooltip>
                  </q-btn>
                </q-item-label>

                <q-list class="row">
                  <q-item class="col-12 col-sm-6">
                    <q-item-section avatar>
                      <q-icon name="tag" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ formataCodigo(sEmpresa.item.codempresa) }}</q-item-label>
                      <q-item-label caption>Código</q-item-label>
                    </q-item-section>
                  </q-item>

                  <q-item class="col-12 col-sm-6">
                    <q-item-section avatar>
                      <q-icon name="receipt_long" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>
                        <q-badge
                          :color="sEmpresa.item.modoemissaonfce === 1 ? 'green' : 'orange'"
                          :label="modoEmissaoLabel"
                        />
                      </q-item-label>
                      <q-item-label caption>Modo Emissão NFCe</q-item-label>
                    </q-item-section>
                  </q-item>

                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.item.contingenciadata">
                    <q-item-section avatar>
                      <q-icon name="schedule" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ contingenciaFormatada }}</q-item-label>
                      <q-item-label caption>Data de Contingência</q-item-label>
                    </q-item-section>
                  </q-item>

                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.item.contingenciajustificativa">
                    <q-item-section avatar>
                      <q-icon name="notes" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ sEmpresa.item.contingenciajustificativa }}</q-item-label>
                      <q-item-label caption>Justificativa de Contingência</q-item-label>
                    </q-item-section>
                  </q-item>

                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.item.criacao">
                    <q-item-section avatar>
                      <q-icon name="event" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ criacaoFormatada }}</q-item-label>
                      <q-item-label caption>Criação</q-item-label>
                    </q-item-section>
                  </q-item>

                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.item.alteracao">
                    <q-item-section avatar>
                      <q-icon name="update" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ alteracaoFormatada }}</q-item-label>
                      <q-item-label caption>Última Alteração</q-item-label>
                    </q-item-section>
                  </q-item>
                </q-list>
              </q-card>
            </div>

            <!-- COLUNA LATERAL -->
            <div class="col-xs-12 col-md-4">
              <!-- CARD FILIAIS -->
              <q-card bordered flat>
                <q-item-label header class="row items-center no-wrap">
                  Filiais
                  <q-space />
                  <q-btn
                    flat
                    round
                    dense
                    icon="add"
                    size="sm"
                    color="primary"
                    :to="'/empresa/' + sEmpresa.item.codempresa + '/filial/nova'"
                  >
                    <q-tooltip>Nova Filial</q-tooltip>
                  </q-btn>
                </q-item-label>

                <q-card-section class="q-pt-none">
                  <MgInput
                    v-model="filtroFilial"
                    outlined
                    dense
                    clearable
                    label="Buscar filial"
                    @keyup.enter="buscarFiliais"
                    @clear="buscarFiliais"
                  >
                    <template v-slot:prepend>
                      <q-icon name="search" />
                    </template>
                  </MgInput>
                </q-card-section>

                <q-inner-loading :showing="sEmpresa.loadingFiliais">
                  <q-spinner-gears size="30px" color="primary" />
                </q-inner-loading>

                <div
                  v-if="!sEmpresa.loadingFiliais && sEmpresa.filiais.length === 0"
                  class="text-grey text-center q-pa-md"
                >
                  Nenhuma filial cadastrada
                </div>

                <q-list separator v-if="!sEmpresa.loadingFiliais">
                  <q-item
                    v-for="filial in sEmpresa.filiais"
                    :key="filial.codfilial"
                    clickable
                    :to="'/filial/' + filial.codfilial"
                  >
                    <q-item-section avatar>
                      <q-icon name="store" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ filial.filial }}</q-item-label>
                      <q-item-label caption>
                        {{ formataCodigo(filial.codfilial) }}
                      </q-item-label>
                      <q-item-label caption class="ellipsis">
                        {{ filial.Pessoa?.fantasia || '-' }}
                      </q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <q-icon name="chevron_right" color="grey" />
                    </q-item-section>
                  </q-item>
                </q-list>
              </q-card>
            </div>
          </div>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
