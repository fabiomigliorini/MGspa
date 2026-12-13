<script setup>
import { onMounted, ref } from 'vue'
import { abrirPdf } from '@components/abrirPdf'
import { formataTimestamp } from '@components/formatters'
import { api } from 'src/services/api'
import { pontoAparelhoStore } from 'stores/pontoAparelho'

// Comprovantes do ponto (TASK-313): as batidas do colaborador no aparelho da loja nos
// últimos 40 dias, cada uma com o comprovante assinado (o mesmo que vai por e-mail). Quem
// nunca bateu no aparelho não vê o card.

const sAparelho = pontoAparelhoStore()

const batidas = ref([])

const abrir = (b) =>
  abrirPdf(
    api,
    `v1/ponto/comprovante/${b.codbatida}`,
    {},
    { title: `Comprovante do ponto · ${formataTimestamp(b.batida)}`, size: 'cupom' },
  )

onMounted(async () => {
  batidas.value = await sAparelho.meusComprovantes()
})
</script>

<template>
  <q-card v-if="batidas.length" bordered flat class="q-mb-md">
    <q-item-label header>Comprovantes do ponto</q-item-label>
    <q-list class="scroll" style="max-height: 400px">
      <q-item v-for="b in batidas" :key="b.codbatida" clickable @click="abrir(b)">
        <q-item-section avatar>
          <q-icon :name="b.comsenha ? 'password' : 'face'" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ formataTimestamp(b.batida) }}</q-item-label>
          <q-item-label caption>
            {{ b.aparelho || 'Aparelho da loja' }} · NSR {{ b.nsr }}
          </q-item-label>
        </q-item-section>
      </q-item>
    </q-list>
  </q-card>
</template>
