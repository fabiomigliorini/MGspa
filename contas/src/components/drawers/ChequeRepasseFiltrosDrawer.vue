<script setup>
import MgInputValor from '@components/MgInputValor.vue'
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useChequeRepasseStore } from 'src/stores/chequeRepasseStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import MgInputData from '@components/MgInputData.vue'

const store = useChequeRepasseStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(true), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

const clear = () => {
  store.clearFilters()
  store.fetchItems(true)
}

const statusOptions = [
  { label: 'Ativos', value: false },
  { label: 'Inativos', value: true },
  { label: 'Todos', value: null },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Identificação">
      <MgInputValor
        v-model="store.filters.codchequerepasse"
        :decimals="0"
        :grouping="false"
        clearable
        :bottom-slots="false"
        label="Código"
        class="q-mb-sm"
      >
        <template #prepend><q-icon name="numbers" /></template>
      </MgInputValor>

      <MgSelectPortador
        v-model="store.filters.codportador"
        outlined
        clearable
        :bottom-slots="false"
        label="Portador"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Data do Repasse">
      <MgInputData v-model="store.filters.data_de" label="Data de" class="q-mb-sm" />
      <MgInputData v-model="store.filters.data_ate" label="Data até" />
    </MgFilterGroup>

    <MgFilterGroup title="Status">
      <q-select
        v-model="store.filters.inativo"
        :options="statusOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Situação"
      >
        <template #prepend><q-icon name="toggle_on" /></template>
      </q-select>
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
