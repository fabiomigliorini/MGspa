<script setup>
// Filtros da listagem de pagamentos do PDV (a mesma do contas, travada neste PDV)
import { configurarPagamentoLista } from 'src/utils/pagamentoLista'
import MgPagamentoFiltros from '@components/MgPagamentoFiltros.vue'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'

const store = configurarPagamentoLista()
</script>

<template>
  <MgFilterDrawerShell :active-count="store.filtrosAtivos" @clear="store.limpar()">
    <MgPagamentoFiltros />
  </MgFilterDrawerShell>
</template>
