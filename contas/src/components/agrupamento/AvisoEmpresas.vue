<script setup>
import { formataNumero } from '@components/formatters'

// Títulos de mais de uma empresa no agrupamento (TASK-384): o título, o boleto e a nota saem numa
// empresa só. O aviso conduz para um agrupamento por empresa; quem quiser juntar ignora e finaliza
defineProps({
  // [{ codempresa, empresa, titulos, total }]
  empresas: { type: Array, required: true },
})

const emit = defineEmits(['so-empresa'])
</script>

<template>
  <q-banner v-if="empresas.length > 1" rounded class="bg-orange-1 text-grey-9">
    <template #avatar>
      <q-icon name="warning" color="orange-8" />
    </template>
    Títulos de {{ empresas.length }} empresas. O título, o boleto e a nota vão sair numa empresa só:
    o certo é fazer um agrupamento para cada empresa.
    <q-list class="q-mt-sm">
      <q-item v-for="e in empresas" :key="e.codempresa ?? 'sem'" class="q-px-none">
        <q-item-section>
          <q-item-label>{{ e.empresa || 'Sem empresa' }}</q-item-label>
          <q-item-label caption>
            {{ e.titulos }} {{ e.titulos === 1 ? 'título' : 'títulos' }}
          </q-item-label>
        </q-item-section>
        <q-item-section side>
          <!-- saldo da empresa: DB a receber, CR a favor do cliente (como o total da tela) -->
          <q-item-label
            class="text-weight-bold"
            :class="e.total < 0 ? 'text-orange' : 'text-green'"
          >
            R$ {{ formataNumero(Math.abs(e.total)) }} {{ e.total < 0 ? 'CR' : 'DB' }}
          </q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-btn flat color="primary" label="Só esta" @click="emit('so-empresa', e.codempresa)" />
        </q-item-section>
      </q-item>
    </q-list>
  </q-banner>
</template>
