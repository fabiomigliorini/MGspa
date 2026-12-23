<script setup>
import MgInput from '@components/MgInput.vue'
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useMoedaStore } from 'src/stores/moedaStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'

const store = useMoedaStore()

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
      <MgInput
        v-model="store.filters.moeda"
        outlined
        clearable
        :bottom-slots="false"
        label="Nome"
        class="q-mb-sm"
      >
        <template #prepend><q-icon name="tag" /></template>
      </MgInput>

      <MgInput v-model="store.filters.iso" outlined clearable :bottom-slots="false" label="ISO">
        <template #prepend><q-icon name="vpn_key" /></template>
      </MgInput>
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
