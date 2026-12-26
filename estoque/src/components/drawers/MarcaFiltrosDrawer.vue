<script setup>
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useMarcaStore } from 'src/stores/marcaStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'

// Filtros da lista de marcas (TASK-348): nome, código, situação, no site e controlada. Os
// filtros pelos números congelados (curva ABC, faltando/sobrando) voltam com o painel da
// TASK-347.
const store = useMarcaStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(true), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

const clear = () => {
  store.clearFilters()
  store.fetchItems(true)
}

const situacaoOptions = [
  { label: 'Ativas', value: 1 },
  { label: 'Inativas', value: 2 },
  { label: 'Todas', value: null },
]

const simNaoOptions = [
  { label: 'Todas', value: null },
  { label: 'Sim', value: true },
  { label: 'Não', value: false },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Identificação">
      <MgInput
        v-model="store.filters.marca"
        clearable
        :bottom-slots="false"
        label="Marca"
        class="q-mb-sm"
      >
        <template #prepend><q-icon name="sell" /></template>
      </MgInput>

      <MgInputValor
        v-model="store.filters.codmarca"
        :decimals="0"
        :grouping="false"
        clearable
        :bottom-slots="false"
        label="Código"
      >
        <template #prepend><q-icon name="numbers" /></template>
      </MgInputValor>
    </MgFilterGroup>

    <MgFilterGroup title="Situação">
      <q-option-group v-model="store.filters.inativo" :options="situacaoOptions" inline />
    </MgFilterGroup>

    <MgFilterGroup title="No site">
      <q-option-group v-model="store.filters.site" :options="simNaoOptions" inline />
    </MgFilterGroup>

    <MgFilterGroup title="Controlada">
      <q-option-group v-model="store.filters.controlada" :options="simNaoOptions" inline />
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
