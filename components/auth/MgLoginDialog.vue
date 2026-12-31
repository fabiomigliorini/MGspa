<script setup>
import { Notify } from 'quasar'
import { useAuthStore } from './authStore'
import MgLoginForm from './MgLoginForm.vue'

// A janela de login (TASK-383): abre por cima da tela, que fica onde está, quando a sessão
// expira no meio do uso ou quando a pessoa clica em Entrar. Montada no App.vue de cada app.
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
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">Entrar</q-item-label>
      <MgLoginForm cancelar @entrou="entrou" @cancelar="auth.janelaLogin = false" />
    </q-card>
  </q-dialog>
</template>
