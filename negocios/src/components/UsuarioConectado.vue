<script>
// a abertura do app, uma vez: o layout remonta ao voltar do quiosque, do ponto e do totem
let abrindo = true
</script>

<script setup>
import { computed, onMounted } from 'vue'
import { useAuthStore } from '@components/auth/authStore'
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
  sSinc.pdv?.coddispositivoperfil
    ? [formataCodigo(sSinc.pdv.coddispositivoperfil), sSinc.pdv.apelido].filter(Boolean).join(' ')
    : null,
)
const auth = { ...useAuth(), pdv }

// Sem login, a janela abre sozinha na abertura do app; sem internet a pessoa fecha e opera. Depois
// só volta quando algo precisa do servidor
const sAuth = useAuthStore()
onMounted(async () => {
  if (!abrindo) return
  abrindo = false
  await sAuth.validarToken()
  // a janela da sincronização do dia abre junto; espera ela, para o login ficar por cima
  setTimeout(() => {
    if (!sAuth.logado) sAuth.abrirLogin()
  }, 500)
})
</script>

<template>
  <MgLoginDialog />
  <MgUserMenu :auth="auth" />
</template>
