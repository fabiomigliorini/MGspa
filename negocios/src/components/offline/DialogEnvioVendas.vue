<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue'
import { formataNumero } from '@components/formatters'
import { useAuthStore } from '@components/auth/authStore'
import { envioVendasStore } from 'stores/envioVendas'
import { negocioStore } from 'stores/negocio'

// O andamento do envio das vendas guardadas no aparelho (TASK-383). Mora no MainLayout: envia
// quando alguém entra, ao abrir o app já com login e quando a conexão volta.
const sEnvio = envioVendasStore()
const sAuth = useAuthStore()

watch(
  () => sAuth.logado,
  (agora, antes) => {
    if (agora) sEnvio.enviar({ discreto: antes === undefined })
  },
  { immediate: true },
)

const conexaoVoltou = () => {
  if (sAuth.logado) {
    sEnvio.enviar({ discreto: true, menos: negocioStore().negocio?.uuid })
  }
}
onMounted(() => window.addEventListener('online', conexaoVoltou))
onUnmounted(() => window.removeEventListener('online', conexaoVoltou))

const prontas = computed(
  () => sEnvio.vendas.filter((v) => ['certo', 'erro'].includes(v.estado)).length,
)
const erros = computed(() => sEnvio.vendas.filter((v) => v.estado === 'erro').length)
const resumo = computed(() => {
  const total = sEnvio.vendas.length
  if (sEnvio.rodando) return `${prontas.value} de ${total}`
  return erros.value
    ? `${total - erros.value} de ${total} certas, ${erros.value} com erro`
    : 'Tudo certo'
})
</script>

<template>
  <!-- persistent só enquanto envia: ninguém mexe na venda no meio do envio -->
  <q-dialog v-model="sEnvio.dialog" :persistent="sEnvio.rodando">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-item-label header class="text-h6">Vendas guardadas neste aparelho</q-item-label>
      <q-card-section class="q-pt-none">
        <div class="text-caption text-grey-7">{{ resumo }}</div>
        <q-linear-progress
          :value="sEnvio.vendas.length ? prontas / sEnvio.vendas.length : 0"
          :color="erros ? 'red-5' : 'primary'"
          rounded
          class="q-mt-xs"
        />
      </q-card-section>

      <q-list class="scroll" style="max-height: 50vh">
        <q-item
          v-for="venda in sEnvio.vendas"
          :key="venda.uuid"
          v-close-popup="!sEnvio.rodando"
          :to="sEnvio.rodando ? undefined : `/offline/${venda.uuid}`"
        >
          <q-item-section avatar>
            <q-spinner v-if="venda.estado === 'rodando'" color="primary" size="24px" />
            <q-icon v-else-if="venda.estado === 'erro'" name="error" color="red-5" />
            <q-icon v-else-if="venda.estado === 'certo'" name="check_circle" color="green-5" />
            <q-icon v-else name="radio_button_unchecked" color="grey-5" />
          </q-item-section>
          <q-item-section>
            <q-item-label lines="1">{{ venda.titulo }}</q-item-label>
            <q-item-label caption>{{ venda.texto }}</q-item-label>
          </q-item-section>
          <q-item-section side>
            <q-item-label>{{ formataNumero(venda.valor) }}</q-item-label>
            <q-item-label caption>{{ venda.criacao }}</q-item-label>
          </q-item-section>
        </q-item>
      </q-list>

      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="primary" :disable="sEnvio.rodando" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
