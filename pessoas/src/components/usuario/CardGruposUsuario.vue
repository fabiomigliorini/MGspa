<script setup>
import { ref } from 'vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { usuarioStore } from 'src/stores/usuario'
import { useAuthStore } from 'src/stores'
import DialogUsuarioGrupo from 'components/usuario/DialogUsuarioGrupo.vue'
import DialogCopiarPermissoes from 'components/usuario/DialogCopiarPermissoes.vue'

// Os grupos do usuário e as filiais de cada um (TASK-99): o lápis abre a janela do grupo e o +
// acrescenta. O grupo Administrador só um Administrador dá ou tira.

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
  <q-card bordered flat v-if="sUsuario.detalheUsuarios?.permissoes">
    <q-item-label header class="row items-center no-wrap">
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
    </q-item-label>

    <q-list v-if="sUsuario.detalheUsuarios.permissoes.length">
      <q-item
        v-for="grupo in sUsuario.detalheUsuarios.permissoes"
        :key="grupo.codgrupousuario"
        :to="
          user.temPermissao('Administrador')
            ? '/grupo-usuarios/' + grupo.codgrupousuario
            : undefined
        "
      >
        <q-item-section avatar>
          <q-icon name="security" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="ellipsis">{{ grupo.grupousuario }}</q-item-label>
          <q-item-label caption>
            {{ grupo.filiais.map((f) => f.filial).join(' · ') }}
          </q-item-label>
        </q-item-section>
        <q-item-section side v-if="podeAlterar(grupo) && user.temPermissao('Recursos Humanos')">
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="edit"
            @click.stop.prevent="abrir(grupo.codgrupousuario)"
          >
            <q-tooltip>Alterar</q-tooltip>
          </q-btn>
        </q-item-section>
      </q-item>
    </q-list>

    <MgEmptyState v-else plain icon="security">Nenhum grupo.</MgEmptyState>
  </q-card>

  <DialogUsuarioGrupo v-model="dialog" :codgrupousuario="codgrupousuario" />
  <DialogCopiarPermissoes v-model="dialogCopiar" />
</template>
