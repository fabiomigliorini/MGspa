<script setup>
import MgPagamentoFiltros from '@components/MgPagamentoFiltros.vue'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import { configurarPagamentoLista } from 'src/utils/pagamentoLista'

const store = configurarPagamentoLista()
</script>

<template>
  <MgFilterDrawerShell :active-count="store.filtrosAtivos" @clear="store.limpar()">
    <MgPagamentoFiltros />
  </MgFilterDrawerShell>
</template>
