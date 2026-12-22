<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute, useRouter } from 'vue-router'
import { formataData, tempoRelativo } from '@components/formatters'
import { motivoDesligamento } from 'src/utils/desligamento'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgAvatarPessoa from '@components/midia/MgAvatarPessoa.vue'
import { grupoUsuarioStore } from 'src/stores/grupo-usuario'
import { useAuthStore } from 'src/stores'
import MGLayout from 'layouts/MGLayout.vue'
import NaoAutorizado from 'components/NaoAutorizado.vue'
import DialogGrupoUsuario from 'components/usuario/DialogGrupoUsuario.vue'
import DialogGrupoUsuarioUsuario from 'components/usuario/DialogGrupoUsuarioUsuario.vue'

// O detalhe do grupo de usuários (TASK-360): o cabeçalho, os cards de resumo e um card por filial
// com os usuários ativos do grupo, espelho do card por grupo com as filiais no detalhe do usuário.

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sGrupoUsuario = grupoUsuarioStore()
const user = useAuthStore()

// o + de Usuários por filial põe o usuário no grupo; o lápis da linha altera as filiais dele
const dialogUsuario = ref(false)
const codusuarioDialog = ref(null)
const abrirUsuario = (codusuario) => {
  codusuarioDialog.value = codusuario
  dialogUsuario.value = true
}

const grupo = computed(() => sGrupoUsuario.detalheGrupoUsuarios)

// a filial com mais usuários no grupo (no empate, a primeira)
const maiorFilial = computed(() =>
  (grupo.value?.Filiais || []).reduce(
    (maior, f) => (!maior || f.usuarios.length > maior.usuarios.length ? f : maior),
    null,
  ),
)

// Functions
const excluir = (codgrupousuario) => {
  $q.dialog({
    title: 'Excluir Grupo',
    message: 'Tem certeza que deseja excluir esse grupo de usuário?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sGrupoUsuario.excluir(codgrupousuario)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Grupo excluído',
      })
      router.push('/grupo-usuarios')
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response?.data?.message || 'Erro ao excluir',
      })
    }
  })
}

const inativar = async (codgrupousuario) => {
  try {
    const ret = await sGrupoUsuario.inativar(codgrupousuario)
    if (ret.data) {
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
      message: error.response?.data?.message || 'Erro ao inativar',
    })
  }
}

const ativar = async (codgrupousuario) => {
  try {
    const ret = await sGrupoUsuario.ativar(codgrupousuario)
    if (ret.data) {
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
      message: error.response?.data?.message || 'Erro ao ativar',
    })
  }
}

// Lifecycle
onMounted(async () => {
  await sGrupoUsuario.getGrupoUsuarioDetalhes(route.params.codgrupousuario)
})

watch(
  () => route.params.codgrupousuario,
  async (novoId) => {
    if (novoId) {
      await sGrupoUsuario.getGrupoUsuarioDetalhes(novoId)
    }
  },
)
</script>

<template>
  <MGLayout back-button>
    <template #botaoVoltar>
      <q-btn
        flat
        dense
        round
        :to="{ name: 'grupousuarios' }"
        icon="arrow_back"
        aria-label="Voltar"
      />
    </template>

    <template #tituloPagina>Grupo Usuário</template>

    <template #content v-if="user.temPermissao('Administrador')">
      <q-page>
        <div v-if="grupo?.codgrupousuario" class="q-pa-md" style="max-width: 1086px; margin: auto">
          <!-- Cabeçalho (doc-9): inicial, grupo, situação e observações; as ações à direita -->
          <div class="row items-center q-mb-md">
            <div class="col-12 col-sm row items-center no-wrap">
              <q-avatar color="grey-8" text-color="grey-4">
                {{ grupo.grupousuario?.slice(0, 1)?.toUpperCase() }}
              </q-avatar>
              <div class="col q-ml-md overflow-hidden">
                <div class="text-h5 ellipsis">{{ grupo.grupousuario }}</div>
                <div class="text-caption text-grey-7 ellipsis">
                  <q-badge v-if="grupo.inativo" color="orange-7" label="Inativo" />
                  <q-badge v-else color="positive" label="Ativo" />
                  <template v-if="grupo.observacoes"> · {{ grupo.observacoes }}</template>
                </div>
              </div>
            </div>

            <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
              <!-- os grupos antigos não têm criação nem alteração gravadas: o ⓘ ficaria vazio -->
              <MgInfoCriacao v-if="grupo.criacao || grupo.alteracao" :registro="grupo" />

              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="edit"
                @click="sGrupoUsuario.editarGrupo()"
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>

              <q-btn
                v-if="!grupo.inativo"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="pause"
                @click="inativar(grupo.codgrupousuario)"
              >
                <q-tooltip>Inativar</q-tooltip>
              </q-btn>

              <q-btn
                v-if="grupo.inativo"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="play_arrow"
                @click="ativar(grupo.codgrupousuario)"
              >
                <q-tooltip>Ativar</q-tooltip>
              </q-btn>

              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="delete"
                @click="excluir(grupo.codgrupousuario)"
              >
                <q-tooltip>Excluir</q-tooltip>
              </q-btn>
            </div>
          </div>

          <!-- RESUMO -->
          <div v-if="grupo.resumo" class="row q-col-gutter-md q-mb-md">
            <!-- USUÁRIOS -->
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Usuários</div>
                <div class="text-h6">{{ grupo.Usuarios?.length || 0 }}</div>
                <div class="text-caption text-grey-7">
                  {{ grupo.Usuarios?.length === 1 ? 'ativo' : 'ativos' }}
                </div>
              </q-card>
            </div>

            <!-- FILIAIS -->
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Filiais</div>
                <div class="text-h6">{{ grupo.Filiais?.length || 0 }}</div>
                <div v-if="maiorFilial" class="text-caption text-grey-7">
                  a maior é {{ maiorFilial.filial }}, com {{ maiorFilial.usuarios.length }}
                </div>
              </q-card>
            </div>

            <!-- DESLIGADOS -->
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Desligados</div>
                <div class="text-h6" :class="{ 'text-orange-8': grupo.resumo.desligados }">
                  {{ grupo.resumo.desligados }}
                </div>
                <div class="text-caption text-grey-7">
                  {{ grupo.resumo.desligados ? 'ainda com usuário ativo' : 'nenhum no grupo' }}
                </div>
              </q-card>
            </div>

            <!-- ALTERADO -->
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Alterado</div>
                <div class="text-h6">{{ formataData(grupo.resumo.alterado) || '—' }}</div>
                <div v-if="grupo.resumo.alterado" class="text-caption text-grey-7">
                  {{ tempoRelativo(grupo.resumo.alterado) }}
                </div>
                <div v-else-if="grupo.resumo.ligacoes" class="text-caption text-grey-7">
                  sem data, de antes do registro
                </div>
                <div v-else class="text-caption text-grey-7">nenhum usuário</div>
              </q-card>
            </div>
          </div>

          <!-- USUÁRIOS POR FILIAL -->
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <div class="row items-center no-wrap text-subtitle1 text-grey-8">
                Usuários por filial
                <q-space />
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="primary"
                  icon="add"
                  @click="abrirUsuario(null)"
                >
                  <q-tooltip>Acrescentar usuário</q-tooltip>
                </q-btn>
              </div>
            </div>

            <div
              v-for="filial in grupo.Filiais"
              :key="filial.codfilial"
              class="col-12 col-sm-6 col-md-3"
            >
              <q-card bordered flat class="full-height">
                <q-item-label header class="row items-center no-wrap">
                  <span class="ellipsis">{{ filial.filial }}</span>
                  <q-space />
                  <span class="text-caption text-grey-6">{{ filial.usuarios.length }}</span>
                </q-item-label>

                <q-list separator>
                  <q-item
                    v-for="usuario in filial.usuarios"
                    :key="usuario.codusuario"
                    :to="'/usuarios/' + usuario.codusuario"
                  >
                    <q-item-section avatar>
                      <MgAvatarPessoa v-if="usuario.codpessoa" :codpessoa="usuario.codpessoa" />
                      <q-avatar v-else color="grey-4" text-color="grey-8">
                        {{ usuario.usuario?.slice(0, 1)?.toUpperCase() }}
                      </q-avatar>
                    </q-item-section>
                    <q-item-section>
                      <q-item-label class="ellipsis">
                        {{ usuario.usuario }}
                        <!-- saiu e o usuário continua ativo: o mesmo aviso do detalhe do usuário -->
                        <q-icon
                          v-if="usuario.desligamento"
                          name="warning"
                          color="orange-8"
                          class="q-ml-xs"
                        >
                          <q-tooltip>{{ motivoDesligamento(usuario.desligamento) }}</q-tooltip>
                        </q-icon>
                      </q-item-label>
                      <q-item-label v-if="usuario.pessoa" caption class="ellipsis">
                        {{ usuario.pessoa }}
                      </q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="edit"
                        @click.stop.prevent="abrirUsuario(usuario.codusuario)"
                      >
                        <q-tooltip>Alterar as filiais</q-tooltip>
                      </q-btn>
                    </q-item-section>
                  </q-item>
                </q-list>
              </q-card>
            </div>

            <div v-if="!grupo.Filiais?.length" class="col-12">
              <MgEmptyState icon="group">Nenhum usuário ativo neste grupo.</MgEmptyState>
            </div>
          </div>
        </div>
      </q-page>

      <dialog-grupo-usuario />
      <DialogGrupoUsuarioUsuario v-model="dialogUsuario" :codusuario="codusuarioDialog" />
    </template>

    <template #content v-else>
      <nao-autorizado />
    </template>
  </MGLayout>
</template>
