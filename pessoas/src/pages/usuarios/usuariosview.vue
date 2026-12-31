<script setup>
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@components/auth/authStore'
import DetalheUsuario from 'components/usuario/DetalheUsuario.vue'
import MGLayout from 'layouts/MGLayout.vue'
import NaoAutorizado from 'components/NaoAutorizado.vue'

const route = useRoute()
const user = useAuthStore()
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Usuário - Detalhes</span>
    </template>

    <template #botaoVoltar>
      <MgBotaoVoltar :para="{ name: 'usuarios' }" />
    </template>

    <template #content v-if="user.temPermissao('Recursos Humanos')">
      <q-page>
        <DetalheUsuario :codusuario="Number(route.params.codusuario)" />
      </q-page>
    </template>

    <template #content v-else>
      <nao-autorizado />
    </template>
  </MGLayout>
</template>
