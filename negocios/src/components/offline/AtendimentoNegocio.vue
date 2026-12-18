<script setup>
import { formataCodigo } from '@components/formatters'
import { negocioStore } from 'stores/negocio'
import { fila as filaDe } from 'stores/atendimento'

// O atendimento de cópias que gerou o negócio (TASK-324): a senha e, quando veio pelo celular,
// o pedido. Abre o detalhe do atendimento, com os arquivos e o que fazer em cada um.
const sNegocio = negocioStore()
</script>

<template>
  <q-list v-if="sNegocio.negocio?.AtendimentoS?.length">
    <template v-for="a in sNegocio.negocio.AtendimentoS" :key="a.codatendimentosenha">
      <q-separator class="q-mb-sm" />
      <q-item clickable v-ripple :to="`/atendimento/senha/${a.codatendimentosenha}`">
        <q-item-section avatar top>
          <q-avatar
            :color="a.whatsapp ? 'green-7' : filaDe(a.fila).cor"
            text-color="white"
            :icon="a.whatsapp ? 'mdi-whatsapp' : 'confirmation_number'"
          />
        </q-item-section>
        <q-item-section>
          <q-item-label lines="1">Senha {{ a.senha }} · {{ a.descricao }}</q-item-label>
          <q-item-label v-if="a.codatendimentopedido" caption>
            Pedido {{ formataCodigo(a.codatendimentopedido)
            }}<template v-if="a.nome"> · {{ a.nome }}</template>
          </q-item-label>
          <q-item-label v-else caption>Atendimento no balcão</q-item-label>
        </q-item-section>
      </q-item>
    </template>
  </q-list>
</template>
