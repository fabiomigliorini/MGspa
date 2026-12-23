<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { onMounted, watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useMaquinetaStore } from 'src/stores/maquinetaStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import { MAQUINETA_INTEGRACAO_OPTIONS } from 'src/constants/maquinetaIntegracao'

const store = useMaquinetaStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

const clear = () => {
  store.clearFilters()
  store.fetchItems()
}

const statusOptions = [
  { label: 'Ativas', value: false },
  { label: 'Inativas', value: true },
  { label: 'Todas', value: null },
]

onMounted(() => store.carregarAdquirentes())
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Identificação">
      <MgInput
        v-model="store.filters.texto"
        clearable
        :bottom-slots="false"
        label="Apelido ou serial"
      >
        <template #prepend><q-icon name="point_of_sale" /></template>
      </MgInput>
    </MgFilterGroup>

    <MgFilterGroup title="Filial e Operadora">
      <MgSelectFilial
        v-model="store.filters.codfilial"
        outlined
        clearable
        :bottom-slots="false"
        label="Filial"
        class="q-mb-sm"
      />
      <MgSelect
        v-model="store.filters.codpessoa"
        :options="store.adquirentes"
        emit-value
        map-options
        outlined
        clearable
        :bottom-slots="false"
        label="Adquirente"
        class="q-mb-sm"
      />
      <MgSelect
        v-model="store.filters.integracao"
        :options="MAQUINETA_INTEGRACAO_OPTIONS"
        emit-value
        map-options
        outlined
        clearable
        :bottom-slots="false"
        label="Integração"
      />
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
