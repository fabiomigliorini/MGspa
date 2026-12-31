<script setup>
import { useRoute, useRouter } from 'vue-router'
import MgLoginForm from './MgLoginForm.vue'
import { destinoDaVolta } from './instalarAuth'

// A tela de login do app (TASK-383), para quem abre uma rota que exige login sem estar logado:
// entrou, volta para a rota que ia abrir (?volta=). Quem já está logado (em outro app, no MG LARA
// ou no MG-SIS) nem chega a vê-la: o guard adota o login e segue.
defineProps({
  app: { type: String, default: '' },
})

const route = useRoute()
const router = useRouter()

function entrou() {
  router.replace(destinoDaVolta(route.query.volta))
}
</script>

<template>
  <q-layout>
    <q-page-container>
      <q-page class="bg-primary flex flex-center q-pa-md">
        <q-card flat style="width: 400px; max-width: 90vw">
          <q-item>
            <q-item-section avatar>
              <img src="/MGPapelariaQuadrado.svg" alt="MG Papelaria" style="height: 48px" />
            </q-item-section>
            <q-item-section>
              <q-item-label class="text-h6">{{ app }}</q-item-label>
              <q-item-label caption>Entre com o seu usuário</q-item-label>
            </q-item-section>
          </q-item>
          <MgLoginForm @entrou="entrou" />
        </q-card>
      </q-page>
    </q-page-container>
  </q-layout>
</template>
