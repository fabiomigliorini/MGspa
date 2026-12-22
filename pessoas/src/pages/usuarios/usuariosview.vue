<script setup>
import { onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { usuarioStore } from 'src/stores/usuario'
import { useAuthStore } from 'src/stores'
import CardDetalhesUsuario from 'components/usuario/CardDetalhesUsuario.vue'
import CardGruposUsuario from 'components/usuario/CardGruposUsuario.vue'
import CardPortadoresUsuario from 'components/usuario/CardPortadoresUsuario.vue'
import AvisoDesligamento from 'components/usuario/AvisoDesligamento.vue'
import MGLayout from 'layouts/MGLayout.vue'
import NaoAutorizado from 'components/NaoAutorizado.vue'

const route = useRoute()
const sUsuario = usuarioStore()
const user = useAuthStore()

function carregarUsuario(id) {
  sUsuario.detalheUsuarios = []
  sUsuario.getUsuario(id)
}

onMounted(() => {
  carregarUsuario(route.params.codusuario)
})

watch(
  () => route.params.codusuario,
  (novoId) => {
    if (novoId) {
      carregarUsuario(novoId)
    }
  },
)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Usuário - Detalhes</span>
    </template>

    <template #botaoVoltar>
      <q-btn flat dense round :to="{ name: 'usuarios' }" icon="arrow_back" aria-label="Voltar" />
    </template>

    <template #content v-if="user.temPermissao('Recursos Humanos')">
      <q-page>
        <div
          v-if="sUsuario.detalheUsuarios"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- Cabeçalho: inicial, usuário e situação -->
          <div class="row items-center no-wrap q-mb-md">
            <q-avatar color="grey-8" text-color="grey-4">
              {{ sUsuario.detalheUsuarios.usuario?.slice(0, 1)?.toUpperCase() }}
            </q-avatar>
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">{{ sUsuario.detalheUsuarios.usuario }}</div>
              <div
                v-if="sUsuario.detalheUsuarios.inativo"
                class="text-caption text-grey-7 ellipsis"
              >
                <q-badge color="orange-7" label="Inativo" />
              </div>
            </div>
          </div>

          <!-- Desligado ou inativo com usuário ativo: só avisa (TASK-99) -->
          <AvisoDesligamento
            v-if="sUsuario.detalheUsuarios.desligamento && !sUsuario.detalheUsuarios.inativo"
            :desligamento="sUsuario.detalheUsuarios.desligamento"
            class="q-mb-md"
          />

          <div class="row q-col-gutter-md">
            <div class="col-xs-12 col-md-8">
              <card-detalhes-usuario />
            </div>

            <div class="col-xs-12 col-md-4">
              <!-- os cards têm a janela junto (duas raízes): a margem vai na div -->
              <div class="q-mb-md">
                <card-grupos-usuario />
              </div>
              <div>
                <card-portadores-usuario
                  v-if="sUsuario.detalheUsuarios.codusuario"
                  :codusuario="sUsuario.detalheUsuarios.codusuario"
                />
              </div>
            </div>
          </div>
        </div>
      </q-page>
    </template>

    <template #content v-else>
      <nao-autorizado />
    </template>
  </MGLayout>
</template>
