<script setup>
import MgInputValor from '@components/MgInputValor.vue'
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useTituloAgrupamentoStore } from 'src/stores/tituloAgrupamentoStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import SelectPessoa from '@components/MgSelectPessoa.vue'
import MgSelectGrupoEconomico from '@components/MgSelectGrupoEconomico.vue'
import MgSelectGrupoCliente from '@components/MgSelectGrupoCliente.vue'
import MgInputData from '@components/MgInputData.vue'

const store = useTituloAgrupamentoStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(true), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

function clear() {
  store.clearFilters()
  store.fetchItems(true)
}

const estornadoOptions = [
  { label: 'Não Estornados', value: '0' },
  { label: 'Estornados', value: '1' },
  { label: 'Todos', value: '9' },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Identificação">
      <q-select
        v-model="store.filters.estornado"
        :options="estornadoOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Situação"
        class="q-mb-md"
      />
      <MgInputValor
        v-model="store.filters.codtituloagrupamento"
        :decimals="0"
        :grouping="false"
        :bottom-slots="false"
        label="Código"
      >
        <template #prepend><q-icon name="numbers" /></template>
      </MgInputValor>
    </MgFilterGroup>

    <MgFilterGroup title="Pessoa">
      <MgSelectGrupoEconomico
        v-model="store.filters.codgrupoeconomico"
        outlined
        clearable
        :bottom-slots="false"
        label="Grupo Econômico"
        class="q-mb-md"
      />
      <SelectPessoa
        v-model="store.filters.codpessoa"
        outlined
        clearable
        :bottom-slots="false"
        label="Pessoa"
        class="q-mb-md"
      />
      <MgSelectGrupoCliente
        v-model="store.filters.codgrupocliente"
        multiple
        outlined
        :bottom-slots="false"
        label="Grupo de Cliente"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Datas">
      <div class="row q-col-gutter-md q-mb-md">
        <div class="col-6">
          <MgInputData
            v-model="store.filters.emissao_de"
            :bottom-slots="false"
            type="date"
            label="Emissão"
            stack-label
          />
        </div>
        <div class="col-6">
          <MgInputData
            v-model="store.filters.emissao_ate"
            :bottom-slots="false"
            type="date"
            label="Até"
            stack-label
          />
        </div>
      </div>
      <div class="row q-col-gutter-md">
        <div class="col-6">
          <MgInputData
            v-model="store.filters.criacao_de"
            :bottom-slots="false"
            type="date"
            label="Criação"
            stack-label
          />
        </div>
        <div class="col-6">
          <MgInputData
            v-model="store.filters.criacao_ate"
            :bottom-slots="false"
            type="date"
            label="Até"
            stack-label
          />
        </div>
      </div>
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
