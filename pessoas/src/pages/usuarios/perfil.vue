<script setup>
import { useAuthStore } from '@components/auth/authStore'
import DetalheUsuario from 'components/usuario/DetalheUsuario.vue'
import MGLayout from 'layouts/MGLayout.vue'

// Meu perfil: o mesmo detalhe do usuário, do próprio usuário logado (TASK-99). Sendo ele mesmo,
// a chave do cabeçalho troca a senha com a senha antiga.

const user = useAuthStore()
</script>

<template>
  <MGLayout>
    <template #tituloPagina>Perfil - Usuário</template>

    <template #content>
      <q-page>
        <DetalheUsuario v-if="user.usuario?.codusuario" :codusuario="user.usuario.codusuario" />
      </q-page>
    </template>
  </MGLayout>
</template>
