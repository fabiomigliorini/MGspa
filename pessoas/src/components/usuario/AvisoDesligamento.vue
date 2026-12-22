<script setup>
import { computed } from 'vue'
import { motivoDesligamento } from 'src/utils/desligamento'

// Colaborador desligado ou cadastro da pessoa inativo com usuário ainda ativo (TASK-99): só
// avisa, no detalhe do usuário e no da pessoa; quem inativa é o Inativar do usuário. A regra
// é do servidor (UsuarioService::desligamento).

const props = defineProps({
  // { rescisao, pessoainativo } do resource; null quando não é o caso
  desligamento: { type: Object, default: null },
  // na pessoa: os usuários ativos dela, com o link; no usuário, fica de fora
  usuarios: { type: Array, default: null },
})

const motivo = computed(() => motivoDesligamento(props.desligamento))
</script>

<template>
  <q-banner rounded class="bg-orange-1 text-grey-9">
    <template #avatar>
      <q-icon name="warning" color="orange-8" />
    </template>
    {{ motivo }},
    <template v-if="usuarios?.length">
      e {{ usuarios.length > 1 ? 'os usuários' : 'o usuário' }}
      <template v-for="(u, i) in usuarios" :key="u.codusuario">
        <template v-if="i > 0">, </template>
        <router-link :to="'/usuarios/' + u.codusuario">{{ u.usuario }}</router-link>
      </template>
      {{ usuarios.length > 1 ? 'continuam ativos.' : 'continua ativo.' }}
    </template>
    <template v-else>e o usuário continua ativo. Inative o usuário.</template>
  </q-banner>
</template>
