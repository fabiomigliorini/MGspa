<script setup>
// Banner de nova versão fica aqui (e não num layout) pra cobrir toda rota do
// app, inclusive telas sem menu de usuário. Ver components/pwaAtualizacao.js.
import MgBannerNovaVersao from '@components/MgBannerNovaVersao.vue'
// A janela de login também, pelo mesmo motivo: abre por cima de qualquer tela (TASK-383)
import MgLoginDialog from '@components/auth/MgLoginDialog.vue'
</script>

<template>
  <MgBannerNovaVersao />
  <router-view />
  <MgLoginDialog />
</template>
