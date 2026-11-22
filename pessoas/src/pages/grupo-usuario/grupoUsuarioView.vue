<script setup>
import { onMounted, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute, useRouter } from 'vue-router'
import { grupoUsuarioStore } from 'src/stores/grupo-usuario'
import { useAuthStore } from 'src/stores'
import MGLayout from 'layouts/MGLayout.vue'
import NaoAutorizado from 'components/NaoAutorizado.vue'
import DialogGrupoUsuario from 'components/usuario/DialogGrupoUsuario.vue'

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sGrupoUsuario = grupoUsuarioStore()
const user = useAuthStore()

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
      color: 'negative',
      textColor: 'white',
      icon: 'error',
      message: error.message || 'Erro ao inativar',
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
      color: 'negative',
      textColor: 'white',
      icon: 'error',
      message: error.message || 'Erro ao ativar',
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
        <div
          v-if="sGrupoUsuario.detalheGrupoUsuarios"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- Cabeçalho: inicial, grupo e situação -->
          <div class="row items-center no-wrap q-mb-md">
            <q-avatar color="grey-8" text-color="grey-4">
              {{ sGrupoUsuario.detalheGrupoUsuarios.grupousuario?.slice(0, 1)?.toUpperCase() }}
            </q-avatar>
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">
                {{ sGrupoUsuario.detalheGrupoUsuarios.grupousuario }}
              </div>
              <div
                v-if="sGrupoUsuario.detalheGrupoUsuarios.inativo"
                class="text-caption text-grey-7 ellipsis"
              >
                <q-badge color="orange-7" label="Inativo" />
              </div>
            </div>
          </div>

          <div class="row q-col-gutter-md">
            <!-- CARD DETALHES -->
            <div class="col-12">
              <q-card bordered flat>
                <q-item-label header class="row items-center no-wrap">
                  Detalhes do Grupo
                  <q-space />
                  <q-btn
                    flat
                    round
                    dense
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    @click="sGrupoUsuario.editarGrupo()"
                  >
                    <q-tooltip>Editar</q-tooltip>
                  </q-btn>

                  <q-btn
                    flat
                    round
                    dense
                    size="sm"
                    color="grey-7"
                    icon="delete"
                    @click="excluir(sGrupoUsuario.detalheGrupoUsuarios.codgrupousuario)"
                  >
                    <q-tooltip>Excluir</q-tooltip>
                  </q-btn>

                  <q-btn
                    v-if="!sGrupoUsuario.detalheGrupoUsuarios.inativo"
                    flat
                    round
                    dense
                    size="sm"
                    color="grey-7"
                    icon="pause"
                    @click="inativar(sGrupoUsuario.detalheGrupoUsuarios.codgrupousuario)"
                  >
                    <q-tooltip>Inativar</q-tooltip>
                  </q-btn>

                  <q-btn
                    v-if="sGrupoUsuario.detalheGrupoUsuarios.inativo"
                    flat
                    round
                    dense
                    size="sm"
                    color="grey-7"
                    icon="play_arrow"
                    @click="ativar(sGrupoUsuario.detalheGrupoUsuarios.codgrupousuario)"
                  >
                    <q-tooltip>Ativar</q-tooltip>
                  </q-btn>
                </q-item-label>

                <q-list>
                  <q-item v-if="sGrupoUsuario.detalheGrupoUsuarios.observacoes">
                    <q-item-section avatar>
                      <q-icon name="notes" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label style="white-space: pre-line">{{
                        sGrupoUsuario.detalheGrupoUsuarios.observacoes
                      }}</q-item-label>
                      <q-item-label caption>Observações</q-item-label>
                    </q-item-section>
                  </q-item>
                </q-list>
              </q-card>
            </div>

            <!-- USUÁRIOS DO GRUPO -->
            <div class="col-12">
              <q-card bordered flat>
                <q-item-label header>Usuários do Grupo</q-item-label>

                <q-list separator v-if="sGrupoUsuario.detalheGrupoUsuarios.Usuarios?.length">
                  <q-item
                    v-for="usuariosDoGrupo in sGrupoUsuario.detalheGrupoUsuarios.Usuarios"
                    :key="usuariosDoGrupo.codusuario"
                    :to="'/usuarios/' + usuariosDoGrupo.codusuario"
                  >
                    <q-item-section avatar>
                      <q-icon name="person" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label class="ellipsis">{{ usuariosDoGrupo.usuario }}</q-item-label>
                      <q-item-label caption v-if="usuariosDoGrupo.filiais?.length">
                        <template
                          v-for="(filial, i) in usuariosDoGrupo.filiais"
                          :key="filial.codfilial"
                        >
                          <span v-if="i !== 0"> | </span>
                          {{ filial.filial }}
                        </template>
                      </q-item-label>
                    </q-item-section>
                  </q-item>
                </q-list>

                <div v-else class="q-pa-md text-center text-grey">Nenhum usuário neste grupo</div>
              </q-card>
            </div>
          </div>
        </div>
      </q-page>

      <dialog-grupo-usuario />
    </template>

    <template #content v-else>
      <nao-autorizado />
    </template>
  </MGLayout>
</template>
