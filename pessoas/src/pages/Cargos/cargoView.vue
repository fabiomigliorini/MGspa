<script setup>
import { ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute, useRouter } from 'vue-router'
import { cargoStore } from 'src/stores/cargo'
import { pessoaStore } from 'src/stores/pessoa'
import { formataNumero, formataData } from '@components/formatters'
import MGLayout from 'layouts/MGLayout.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import DialogCargo from 'components/cargo/DialogCargo.vue'

const $q = useQuasar()
const sCargo = cargoStore()
const sPessoa = pessoaStore()
const route = useRoute()
const router = useRouter()

// --- REFS ---

const cargo = ref({})
const pessoasCargo = ref([])

const atuais = computed(() => pessoasCargo.value.filter((p) => !p.fim))

const anteriores = computed(() => pessoasCargo.value.filter((p) => p.fim))

// --- HELPERS ---

const extrairErro = (error, fallback) => {
  const data = error.response?.data
  if (!data) return fallback
  if (data.errors) {
    const primeiro = Object.values(data.errors).flat()[0]
    if (primeiro) return primeiro
  }
  return data.mensagem || data.message || fallback
}

// --- DIALOG ---

const dialogCargoRef = ref(null)

const onSubmit = async (model) => {
  try {
    await sCargo.atualizar(model.codcargo, model)
    cargo.value = { ...cargo.value, ...model }
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: 'Cargo alterado',
    })
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao salvar cargo'),
    })
  }
}

// --- CRUD ---

const excluir = () => {
  $q.dialog({
    title: 'Excluir Cargo',
    message: 'Tem certeza que deseja excluir "' + cargo.value.cargo + '"?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sCargo.excluir(cargo.value.codcargo)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Cargo excluído',
      })
      router.push('/cargo')
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: extrairErro(error, 'Erro ao excluir cargo'),
      })
    }
  })
}

const inativar = async () => {
  try {
    const ret = await sCargo.inativar(cargo.value.codcargo)
    cargo.value = ret.data.data
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: 'Inativado',
    })
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao inativar'),
    })
  }
}

const ativar = async () => {
  try {
    const ret = await sCargo.ativar(cargo.value.codcargo)
    cargo.value = ret.data.data
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: 'Ativado',
    })
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao ativar'),
    })
  }
}

// --- LIFECYCLE ---

onMounted(async () => {
  try {
    const ret = await sPessoa.pessoasColaboradorCargo(route.params.id)
    pessoasCargo.value = ret.data.data.pessoasCargo
    cargo.value = ret.data.data.cargoS
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao carregar cargo'),
    })
  }
})
</script>

<template>
  <DialogCargo ref="dialogCargoRef" @submit="onSubmit" />

  <MGLayout back-button>
    <template #botaoVoltar>
      <q-btn flat dense round :to="{ name: 'cargosindex' }" icon="arrow_back" aria-label="Voltar" />
    </template>

    <template #tituloPagina>
      <span class="q-pl-sm">{{ cargo.cargo }}</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <!-- Cabeçalho: inicial, cargo, situação e salário; ações do cargo à direita -->
          <div class="row items-center q-mb-md">
            <div class="col-12 col-sm row items-center no-wrap">
              <q-avatar v-if="cargo.cargo" color="grey-8" text-color="grey-4">
                {{ cargo.cargo.slice(0, 1) }}
              </q-avatar>
              <div class="col q-ml-md overflow-hidden">
                <div class="text-h5 ellipsis">{{ cargo.cargo }}</div>
              </div>
            </div>
            <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
              <MgInfoCriacao :registro="cargo" />
              <q-btn
                flat
                dense
                round
                icon="edit"
                size="sm"
                color="grey-7"
                @click="dialogCargoRef.editar(cargo)"
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>
              <q-btn
                v-if="!cargo.inativo"
                flat
                dense
                round
                icon="pause"
                size="sm"
                color="grey-7"
                @click="inativar()"
              >
                <q-tooltip>Inativar</q-tooltip>
              </q-btn>
              <q-btn
                v-if="cargo.inativo"
                flat
                dense
                round
                icon="play_arrow"
                size="sm"
                color="grey-7"
                @click="ativar()"
              >
                <q-tooltip>Ativar</q-tooltip>
              </q-btn>
              <q-btn flat dense round icon="delete" size="sm" color="grey-7" @click="excluir()">
                <q-tooltip>Excluir</q-tooltip>
              </q-btn>
            </div>
          </div>

          <!-- Resumo -->
          <div class="row q-col-gutter-md q-mb-md">
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Situação</div>
                <div class="q-my-xs">
                  <q-badge
                    :color="cargo.inativo ? 'orange-7' : 'green-6'"
                    :label="cargo.inativo ? 'Inativo' : 'Ativo'"
                    class="text-subtitle2"
                  />
                </div>
                <div v-if="cargo.inativo" class="text-caption text-grey-7">
                  desde {{ formataData(cargo.inativo) }}
                </div>
              </q-card>
            </div>
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Salário</div>
                <div class="text-h6 text-primary text-weight-bold">
                  R$ {{ formataNumero(cargo.salario || 0) }}
                </div>
                <div class="text-caption text-grey-7">{{ cargo.adicional || 0 }}% de adicional</div>
              </q-card>
            </div>
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Colaboradores Atuais</div>
                <div class="text-h6 text-grey-8">{{ atuais.length }}</div>
              </q-card>
            </div>
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Anteriores</div>
                <div class="text-h6 text-grey-8">{{ anteriores.length }}</div>
              </q-card>
            </div>
          </div>

          <!-- CARD COLABORADORES ATUAIS -->
          <q-card bordered flat class="q-mb-md">
            <q-item-label header class="row items-center no-wrap">
              Colaboradores Atuais
              <q-badge rounded color="grey-6" :label="atuais.length" class="q-ml-xs" />
            </q-item-label>

            <q-list separator v-if="atuais.length > 0">
              <q-item
                v-for="pessoa in atuais"
                :key="pessoa.codcolaboradorcargo"
                clickable
                :to="'/pessoa/' + pessoa.codpessoa"
              >
                <q-item-section avatar>
                  <q-avatar color="primary" text-color="white" size="35px">
                    {{ pessoa.fantasia?.charAt(0) }}
                  </q-avatar>
                </q-item-section>

                <q-item-section>
                  <q-item-label>
                    {{ pessoa.fantasia }}
                  </q-item-label>
                  <q-item-label caption>
                    {{ pessoa.filial }}
                  </q-item-label>
                </q-item-section>

                <q-item-section side>
                  <q-item-label caption v-if="pessoa.salario">
                    {{ formataNumero(pessoa.salario) }}
                  </q-item-label>
                  <q-item-label caption>
                    {{ formataData(pessoa.inicio) }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
            <div v-else class="q-pa-md text-center text-grey">Nenhum colaborador neste cargo</div>
          </q-card>

          <!-- CARD COLABORADORES ANTERIORES -->
          <q-card v-if="anteriores.length > 0" bordered flat class="q-mb-md">
            <q-item-label header class="row items-center no-wrap">
              Anteriores
              <q-badge rounded color="grey-6" :label="anteriores.length" class="q-ml-xs" />
            </q-item-label>

            <q-list separator>
              <q-item
                v-for="pessoa in anteriores"
                :key="pessoa.codcolaboradorcargo"
                clickable
                :to="'/pessoa/' + pessoa.codpessoa"
              >
                <q-item-section avatar>
                  <q-avatar color="grey-4" text-color="white" size="35px">
                    {{ pessoa.fantasia?.charAt(0) }}
                  </q-avatar>
                </q-item-section>

                <q-item-section>
                  <q-item-label class="text-grey">
                    {{ pessoa.fantasia }}
                  </q-item-label>
                  <q-item-label caption>
                    {{ pessoa.filial }}
                  </q-item-label>
                </q-item-section>

                <q-item-section side>
                  <q-item-label caption v-if="pessoa.salario">
                    {{ formataNumero(pessoa.salario) }}
                  </q-item-label>
                  <q-item-label caption>
                    {{ formataData(pessoa.inicio) }}
                    a {{ formataData(pessoa.fim) }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
