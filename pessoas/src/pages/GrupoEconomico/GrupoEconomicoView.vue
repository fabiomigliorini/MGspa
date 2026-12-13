<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, computed, onMounted, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute, useRouter } from 'vue-router'
import { GrupoEconomicoStore } from 'src/stores/GrupoEconomico'
import { useAuthStore } from 'src/stores'
import { formataTimestamp } from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgAvatarGrupoEconomico from '@components/midia/MgAvatarGrupoEconomico.vue'
import MgUpload from '@components/midia/MgUpload.vue'
import { useAvatarGrupoEconomicoStore } from '@components/stores/avatarGrupoEconomicoStore'
import MGLayout from 'layouts/MGLayout.vue'
import CardPessoas from 'components/pessoa/CardPessoas.vue'
import GraficoNegocios from 'components/grupoEconomico/GraficoNegocios.vue'
import GraficoTop10Produtos from 'components/grupoEconomico/GraficoTop10Produtos.vue'
import TabelaTotaisNegocios from 'components/grupoEconomico/TabelaTotaisNegocios.vue'
import TabelaTitulosAbertos from 'components/grupoEconomico/TabelaTitulosAbertos.vue'
import TabelaNfeTerceiro from 'components/grupoEconomico/TabelaNfeTerceiro.vue'

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sGrupoEconomico = GrupoEconomicoStore()
const user = useAuthStore()

const grupoEconomico = ref({})
const pessoasGrupo = ref([])
const pessoasOrdenadas = computed(() =>
  [...pessoasGrupo.value].sort((a, b) => (a.fantasia || '').localeCompare(b.fantasia || '')),
)

const dialog = ref(false)
const model = ref({})

const editar = () => {
  dialog.value = true
  model.value = {
    grupoeconomico: grupoEconomico.value.grupoeconomico,
    observacoes: grupoEconomico.value.observacoes,
  }
}

const salvar = async () => {
  try {
    const ret = await sGrupoEconomico.salvarGrupoEconomico(route.params.id, model.value)
    if (ret.data.data) {
      grupoEconomico.value = ret.data.data
      dialog.value = false
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Alterado!',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || error.message,
    })
  }
}

const excluir = () => {
  $q.dialog({
    title: 'Excluir Grupo',
    message: 'Tem certeza que deseja excluir esse grupo econômico?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      const ret = await sGrupoEconomico.excluirGrupoEconomico(route.params.id)
      if (ret) {
        $q.notify({
          color: 'green-5',
          textColor: 'white',
          icon: 'done',
          message: 'Grupo removido!',
        })
        router.push('/grupoeconomico')
      }
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response?.data?.message || error.message,
      })
    }
  })
}

const inativar = async () => {
  try {
    const ret = await sGrupoEconomico.inativarGrupo(route.params.id)
    if (ret.data) {
      grupoEconomico.value = ret.data.data
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Inativado!',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || error.message,
    })
  }
}

const ativar = async () => {
  try {
    const ret = await sGrupoEconomico.ativarGrupo(route.params.id)
    if (ret.data) {
      grupoEconomico.value = ret.data.data
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Ativado!',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || error.message,
    })
  }
}

// ===== Avatar do grupo (TASK-317) =====
// Uma imagem só, escolhida no aparelho e cortada no editor; trocar ou tirar manda a anterior para
// a lixeira. A resposta já é o avatar novo, e todo avatar do grupo se atualiza pela store.
const avatarStore = useAvatarGrupoEconomicoStore()
const temAvatar = computed(
  () => !!avatarStore.grupos[grupoEconomico.value.codgrupoeconomico]?.dados?.url,
)
const inputAvatar = ref(null)
const editorAvatar = ref(false)
const arquivoAvatar = ref(null)
const salvandoAvatar = ref(false)

const escolherAvatar = () => inputAvatar.value?.click()

const avatarEscolhido = (evt) => {
  const arquivo = evt.target.files?.[0]
  // limpa para poder escolher o mesmo arquivo de novo
  evt.target.value = ''
  if (!arquivo) return
  arquivoAvatar.value = arquivo
  editorAvatar.value = true
}

const salvarAvatar = async (blob) => {
  if (salvandoAvatar.value) return
  salvandoAvatar.value = true
  try {
    const cod = grupoEconomico.value.codgrupoeconomico
    const ret = await sGrupoEconomico.incluirAvatar(cod, blob)
    avatarStore.aplicar(cod, ret.data)
    editorAvatar.value = false
    $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Avatar salvo!' })
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || error.message,
    })
  } finally {
    salvandoAvatar.value = false
  }
}

const tirarAvatar = () => {
  $q.dialog({
    title: 'Tirar Avatar',
    message: 'Tirar o avatar do grupo? A imagem vai para a lixeira.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Tirar', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      const cod = grupoEconomico.value.codgrupoeconomico
      const ret = await sGrupoEconomico.tirarAvatar(cod)
      avatarStore.aplicar(cod, ret.data)
      $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Avatar retirado!' })
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response?.data?.message || error.message,
      })
    }
  })
}

const carregarGrupo = async (id) => {
  try {
    const ret = await sGrupoEconomico.getGrupoEconomico(id)
    grupoEconomico.value = ret.data.data
    pessoasGrupo.value = ret.data.data.PessoasdoGrupo
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || error.message,
    })
  }
}

onMounted(() => {
  carregarGrupo(route.params.id)
})

watch(
  () => route.params.id,
  (novoId) => {
    if (novoId) carregarGrupo(novoId)
  },
)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Grupo Econômico</span>
    </template>

    <template #botaoVoltar>
      <q-btn
        flat
        dense
        round
        :to="{ name: 'grupoeconomicoindex' }"
        icon="arrow_back"
        aria-label="Voltar"
      />
    </template>

    <template #content>
      <q-page>
        <div
          v-if="grupoEconomico.codgrupoeconomico"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- Cabeçalho: avatar (sem imagem, o ícone), nome e situação; ações à direita -->
          <div class="row items-center q-mb-md">
            <div class="col-12 col-sm row items-center no-wrap">
              <MgAvatarGrupoEconomico
                :codgrupoeconomico="grupoEconomico.codgrupoeconomico"
                :size="$q.screen.lt.sm ? '72px' : '96px'"
              >
                <q-avatar
                  color="primary"
                  text-color="white"
                  icon="groups"
                  :size="$q.screen.lt.sm ? '72px' : '96px'"
                />
              </MgAvatarGrupoEconomico>
              <div class="col q-ml-md overflow-hidden">
                <div class="text-h5 ellipsis">{{ grupoEconomico.grupoeconomico }}</div>
                <div v-if="grupoEconomico.inativo" class="text-caption text-grey-7 ellipsis">
                  <q-badge color="orange-7" label="Inativo" />
                  · inativo desde {{ formataTimestamp(grupoEconomico.inativo) }}
                </div>
                <div
                  v-if="grupoEconomico.observacoes"
                  class="text-caption text-grey-7"
                  style="white-space: pre-line"
                >
                  {{ grupoEconomico.observacoes }}
                </div>
              </div>
            </div>
            <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
              <MgInfoCriacao :registro="grupoEconomico" />
              <template v-if="user.temPermissao('Financeiro')">
                <q-btn flat dense round size="sm" icon="edit" color="grey-7" @click="editar()">
                  <q-tooltip>Editar</q-tooltip>
                </q-btn>
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  icon="add_photo_alternate"
                  color="grey-7"
                  @click="escolherAvatar()"
                >
                  <q-tooltip>{{ temAvatar ? 'Trocar avatar' : 'Incluir avatar' }}</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="temAvatar"
                  flat
                  dense
                  round
                  size="sm"
                  icon="hide_image"
                  color="grey-7"
                  @click="tirarAvatar()"
                >
                  <q-tooltip>Tirar avatar</q-tooltip>
                </q-btn>
                <q-btn flat dense round size="sm" icon="delete" color="grey-7" @click="excluir()">
                  <q-tooltip>Excluir</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="!grupoEconomico.inativo"
                  flat
                  dense
                  round
                  size="sm"
                  icon="pause"
                  color="grey-7"
                  @click="inativar()"
                >
                  <q-tooltip>Inativar</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="grupoEconomico.inativo"
                  flat
                  dense
                  round
                  size="sm"
                  icon="play_arrow"
                  color="grey-7"
                  @click="ativar()"
                >
                  <q-tooltip>Ativar</q-tooltip>
                </q-btn>
              </template>
            </div>
          </div>

          <!-- GRAFICO NEGOCIOS -->
          <div class="q-mb-md">
            <grafico-negocios />
          </div>

          <div class="row q-col-gutter-md q-mb-md">
            <!-- PESSOAS DO GRUPO -->
            <div
              class="col-md-4 col-sm-6 col-xs-12"
              v-for="pessoa in pessoasOrdenadas"
              :key="pessoa.codpessoa"
            >
              <card-pessoas :listagempessoas="pessoa" />
            </div>
          </div>

          <div class="row q-col-gutter-md">
            <!-- TABELA TOTAIS NEGOCIOS -->
            <div class="col-md-8 col-xs-12">
              <tabela-totais-negocios />
            </div>

            <!-- GRAFICO TOP 10 PRODUTOS -->
            <div class="col-md-4 col-xs-12">
              <grafico-top-10-produtos />
            </div>

            <!-- TITULOS ABERTOS -->
            <div class="col-12">
              <tabela-titulos-abertos :codgrupoeconomico="grupoEconomico.codgrupoeconomico" />
            </div>

            <!-- NFE TERCEIRO -->
            <div class="col-12">
              <tabela-nfe-terceiro />
            </div>
          </div>
        </div>
      </q-page>

      <!-- AVATAR: o arquivo escolhido abre no editor, que devolve a imagem já cortada -->
      <input
        ref="inputAvatar"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        class="hidden"
        @change="avatarEscolhido"
      />
      <MgUpload
        v-model="editorAvatar"
        :arquivo="arquivoAvatar"
        titulo="Avatar do grupo"
        :salvando="salvandoAvatar"
        :max-lado="1024"
        @salvar="salvarAvatar"
      />

      <!-- DIALOG EDITAR GRUPO ECONOMICO -->
      <q-dialog v-model="dialog">
        <q-card bordered flat style="width: 600px; max-width: 90vw">
          <q-form @submit="salvar()">
            <q-item-label header class="text-h6">Editar Grupo Econômico</q-item-label>

            <q-separator inset />

            <q-card-section>
              <MgInput
                outlined
                v-model="model.grupoeconomico"
                label="Grupo Econômico"
                class="q-mb-md"
              />
              <MgInput
                outlined
                v-model="model.observacoes"
                label="Observações"
                type="textarea"
                autogrow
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
    </template>
  </MGLayout>
</template>
