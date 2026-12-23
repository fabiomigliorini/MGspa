<script setup>
import MgInput from '@components/MgInput.vue'
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useUnidadeReferenciaStore } from 'src/stores/unidadeReferenciaStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'

const store = useUnidadeReferenciaStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(true), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

const clear = () => {
  store.clearFilters()
  store.fetchItems(true)
}

const enteOptions = [
  { label: 'Todos', value: null },
  { label: 'Federal', value: 'FEDERAL' },
  { label: 'Estadual', value: 'ESTADUAL' },
  { label: 'Municipal', value: 'MUNICIPAL' },
]

const statusOptions = [
  { label: 'Ativos', value: false },
  { label: 'Inativos', value: true },
  { label: 'Todos', value: null },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Identificação">
      <MgInput
        v-model="store.filters.codigo"
        outlined
        clearable
        :bottom-slots="false"
        label="Código"
        class="q-mb-sm"
      >
        <template #prepend><q-icon name="tag" /></template>
      </MgInput>

      <q-select
        v-model="store.filters.ente"
        :options="enteOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Ente"
      >
        <template #prepend><q-icon name="account_balance" /></template>
      </q-select>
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
