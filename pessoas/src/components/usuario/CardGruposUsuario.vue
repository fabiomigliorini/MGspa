<script setup>
import { ref } from 'vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { usuarioStore } from 'src/stores/usuario'
import { useAuthStore } from '@components/auth/authStore'
import DialogUsuarioGrupo from 'components/usuario/DialogUsuarioGrupo.vue'
import DialogCopiarPermissoes from 'components/usuario/DialogCopiarPermissoes.vue'

// Os grupos do usuário e as filiais de cada um (TASK-99): um card por grupo, com as filiais em
// etiquetas. O lápis abre a janela do grupo e o + acrescenta. O grupo Administrador só um
// Administrador dá ou tira.

const sUsuario = usuarioStore()
const user = useAuthStore()

const dialog = ref(false)
const dialogCopiar = ref(false)
const codgrupousuario = ref(null)

const podeAlterar = (grupo) =>
  grupo.grupousuario !== 'Administrador' || user.temPermissao('Administrador')

const abrir = (cod) => {
  codgrupousuario.value = cod
  dialog.value = true
}
</script>

<template>
  <div v-if="sUsuario.detalheUsuarios?.permissoes" class="row q-col-gutter-md">
    <div class="col-12">
      <div class="row items-center no-wrap text-subtitle1 text-grey-8">
        Grupos
        <q-space />
        <q-btn
          v-if="user.temPermissao('Recursos Humanos')"
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="content_copy"
          @click="dialogCopiar = true"
        >
          <q-tooltip>Copiar grupos e portadores de outro usuário</q-tooltip>
        </q-btn>
        <q-btn
          v-if="user.temPermissao('Recursos Humanos')"
          flat
          dense
          round
          size="sm"
          color="primary"
          icon="add"
          @click="abrir(null)"
        >
          <q-tooltip>Acrescentar grupo</q-tooltip>
        </q-btn>
      </div>
    </div>

    <div
      v-for="grupo in sUsuario.detalheUsuarios.permissoes"
      :key="grupo.codgrupousuario"
      class="col-12 col-md-6 col-lg-4"
    >
      <q-card bordered flat class="full-height">
        <q-item-label header class="row items-center no-wrap">
          <router-link
            v-if="user.temPermissao('Administrador')"
            :to="'/grupo-usuarios/' + grupo.codgrupousuario"
            class="ellipsis text-primary"
            style="text-decoration: none"
          >
            {{ grupo.grupousuario }}
          </router-link>
          <span v-else class="ellipsis">{{ grupo.grupousuario }}</span>
          <q-space />
          <q-btn
            v-if="podeAlterar(grupo) && user.temPermissao('Recursos Humanos')"
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="edit"
            @click="abrir(grupo.codgrupousuario)"
          >
            <q-tooltip>Alterar</q-tooltip>
          </q-btn>
        </q-item-label>
        <q-card-section class="q-pt-none">
          <q-chip
            v-for="filial in grupo.filiais"
            :key="filial.codfilial"
            outline
            :label="filial.filial"
          />
        </q-card-section>
      </q-card>
    </div>

    <div v-if="!sUsuario.detalheUsuarios.permissoes.length" class="col-12">
      <MgEmptyState icon="security">Nenhum grupo.</MgEmptyState>
    </div>
  </div>

  <DialogUsuarioGrupo v-model="dialog" :codgrupousuario="codgrupousuario" />
  <DialogCopiarPermissoes v-model="dialogCopiar" />
</template>
