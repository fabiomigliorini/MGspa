<script setup>
import { useRoute, useRouter } from 'vue-router'
import MgLoginForm from './MgLoginForm.vue'
import { destinoDaVolta } from './instalarAuth'

// A tela de login do app (TASK-383), para quem abre uma rota que exige login sem estar logado:
// entrou, volta para a rota que ia abrir (?volta=). Quem já está logado (em outro app, no MG LARA
// ou no MG-SIS) nem chega a vê-la: o guard adota o login e segue.
const route = useRoute()
const router = useRouter()

function entrou() {
  router.replace(destinoDaVolta(route.query.volta))
}
</script>

<template>
  <q-layout>
    <q-page-container>
      <q-page class="mg-login-fundo flex flex-center q-pa-md">
        <MgLoginForm @entrou="entrou" />
      </q-page>
    </q-page-container>
  </q-layout>
</template>
