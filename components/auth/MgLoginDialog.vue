<script setup>
import { Notify } from 'quasar'
import { useAuthStore } from './authStore'
import MgLoginForm from './MgLoginForm.vue'

// A janela de login (TASK-383): abre por cima da tela, que fica onde está, quando a sessão
// expira no meio do uso ou quando a pessoa clica em Entrar. Fecha no Esc ou clicando
// fora. Montada no App.vue de cada app.
const auth = useAuthStore()

function entrou() {
  Notify.create({
    color: 'green-5',
    textColor: 'white',
    icon: 'done',
    message: `Olá, ${auth.usuario?.usuario || ''}! Pode continuar de onde parou.`,
  })
}
</script>

<template>
  <q-dialog v-model="auth.janelaLogin">
    <MgLoginForm class="mg-login-fundo mg-login__janela" @entrou="entrou" />
  </q-dialog>
</template>
