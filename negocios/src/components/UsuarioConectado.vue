<script setup>
import { computed } from 'vue'
import { useAuth } from '@components/auth/useAuth'
import { formataCodigo } from '@components/formatters'
import MgUserMenu from '@components/MgUserMenu.vue'
import MgLoginDialog from '@components/auth/MgLoginDialog.vue'
import { sincronizacaoStore } from 'src/stores/sincronizacao'

// O menu do usuário do PDV e a janela de login, que é a de todos os apps (TASK-383). No negocios
// ela mora aqui, no MainLayout, e não no App.vue: o quiosque, o ponto e o totem não têm login.
// Ao menu se junta o dispositivo, pelo código e apelido (o uuid é a senha dele, TASK-197).
const sSinc = sincronizacaoStore()
const pdv = computed(() =>
  sSinc.pdv?.codpdv
    ? [formataCodigo(sSinc.pdv.codpdv), sSinc.pdv.apelido].filter(Boolean).join(' ')
    : null,
)
const auth = { ...useAuth(), pdv }
</script>

<template>
  <MgLoginDialog />
  <MgUserMenu :auth="auth" />
</template>
