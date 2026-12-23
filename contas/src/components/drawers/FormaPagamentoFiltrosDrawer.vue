<script setup>
import MgInputValor from '@components/MgInputValor.vue'
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useFormaPagamentoStore } from 'src/stores/formaPagamentoStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgInput from '@components/MgInput.vue'

const store = useFormaPagamentoStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(true), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

const clear = () => {
  store.clearFilters()
  store.fetchItems(true)
}

const boolOptions = [
  { label: 'Sim', value: true },
  { label: 'Não', value: false },
  { label: 'Todos', value: null },
]

const statusOptions = [
  { label: 'Ativos', value: false },
  { label: 'Inativos', value: true },
  { label: 'Todos', value: null },
]

const flags = [
  { key: 'avista', label: 'À Vista' },
  { key: 'boleto', label: 'Boleto' },
  { key: 'fechamento', label: 'Fechamento' },
  { key: 'notafiscal', label: 'Nota Fiscal' },
  { key: 'entrega', label: 'Entrega' },
  { key: 'pix', label: 'Pix' },
  { key: 'lio', label: 'Lio' },
  { key: 'pagarme', label: 'PagarMe' },
  { key: 'safrapay', label: 'SafraPay' },
  { key: 'integracao', label: 'Integração' },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Identificação">
      <MgInputValor
        v-model="store.filters.codformapagamento"
        :decimals="0"
        :grouping="false"
        clearable
        :bottom-slots="false"
        label="Código"
        class="q-mb-sm"
      >
        <template #prepend><q-icon name="numbers" /></template>
      </MgInputValor>

      <MgInput
        v-model="store.filters.formapagamento"
        clearable
        :bottom-slots="false"
        label="Descrição"
      >
        <template #prepend><q-icon name="description" /></template>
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

    <MgFilterGroup title="Flags">
      <q-select
        v-for="flag in flags"
        :key="flag.key"
        v-model="store.filters[flag.key]"
        :options="boolOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        :label="flag.label"
        class="q-mb-sm"
      />
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
