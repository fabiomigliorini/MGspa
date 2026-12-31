<script setup>
import { useRouter } from 'vue-router'
import { cliqueVoltar } from './goBack'

// Seta de voltar (TASK-383): volta pelo histórico de dentro do app; `para` é o destino padrão,
// usado quando não há página anterior do app (link direto, aba nova) e no Ctrl+clique.
const props = defineProps({
  para: { type: [String, Object], default: '/' },
})

const router = useRouter()
</script>

<template>
  <q-btn
    flat
    dense
    round
    icon="arrow_back"
    aria-label="Voltar"
    :to="props.para"
    @click="(e) => cliqueVoltar(e, router, props.para)"
  >
    <q-tooltip>Voltar</q-tooltip>
  </q-btn>
</template>
