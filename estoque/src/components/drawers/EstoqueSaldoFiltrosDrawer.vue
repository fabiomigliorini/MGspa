<script setup>
import { useEstoqueSaldoStore } from 'src/stores/estoqueSaldoStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgAutocomplete from 'src/components/MgAutocomplete.vue'
import MgSelectEstoqueLocal from '@components/MgSelectEstoqueLocal.vue'

const store = useEstoqueSaldoStore()
const f = store.filters

const aplicar = () => store.fetchItems()
const clear = () => store.clearFilters()

const saldoOptions = [
  { label: 'Indiferente', value: null },
  { label: 'Negativo', value: -1 },
  { label: 'Positivo', value: 1 },
]
const minimoOptions = [
  { label: 'Indiferente', value: null },
  { label: 'Abaixo do mínimo', value: -1 },
  { label: 'Acima do mínimo', value: 1 },
]
const maximoOptions = [
  { label: 'Indiferente', value: null },
  { label: 'Abaixo do máximo', value: -1 },
  { label: 'Acima do máximo', value: 1 },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Local e Marca">
      <MgSelectEstoqueLocal
        v-model="f.codestoquelocal"
        clearable
        :bottom-slots="false"
        label="Depósito"
        class="q-mb-sm"
        @update:model-value="aplicar"
      >
        <template #prepend><q-icon name="warehouse" /></template>
      </MgSelectEstoqueLocal>
      <MgAutocomplete
        v-model="f.codmarca"
        endpoint="v1/marca/autocompletar"
        search-param="marca"
        label="Marca"
        @update:model-value="aplicar"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Saldo">
      <q-select
        v-model="f.saldo"
        :options="saldoOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Saldo"
        class="q-mb-sm"
        @update:model-value="aplicar"
      />
      <q-select
        v-model="f.minimo"
        :options="minimoOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Estoque mínimo"
        class="q-mb-sm"
        @update:model-value="aplicar"
      />
      <q-select
        v-model="f.maximo"
        :options="maximoOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Estoque máximo"
        @update:model-value="aplicar"
      />
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
