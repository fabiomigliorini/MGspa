<script setup>
import { formataCodigo } from '@components/formatters'
import { negocioStore } from 'stores/negocio'
import { fila as filaDe } from 'stores/atendimento'

// O atendimento de cópias que gerou o negócio (TASK-324): a senha e o número do atendimento
// (TASK-343), com o nome do cliente. Abre o detalhe do atendimento, com os arquivos e o que fazer
// em cada um. O card guardado no IndexedDB antes da TASK-343 tem o código da senha, que é o mesmo
// do atendimento.
const sNegocio = negocioStore()
const codigo = (a) => a.codatendimento ?? a.codatendimentosenha
</script>

<template>
  <q-list v-if="sNegocio.negocio?.AtendimentoS?.length">
    <template v-for="a in sNegocio.negocio.AtendimentoS" :key="codigo(a)">
      <q-separator class="q-mb-sm" />
      <q-item clickable v-ripple :to="`/atendimento/${codigo(a)}`">
        <q-item-section avatar top>
          <q-avatar
            :color="a.whatsapp ? 'green-7' : filaDe(a.fila).cor"
            text-color="white"
            :icon="a.whatsapp ? 'mdi-whatsapp' : 'confirmation_number'"
          />
        </q-item-section>
        <q-item-section>
          <q-item-label lines="1">
            <template v-if="a.senha">Senha {{ a.senha }} · </template>{{ a.descricao }}
          </q-item-label>
          <q-item-label caption>
            Atendimento {{ formataCodigo(codigo(a))
            }}<template v-if="a.nome"> · {{ a.nome }}</template>
          </q-item-label>
        </q-item-section>
      </q-item>
    </template>
  </q-list>
</template>
