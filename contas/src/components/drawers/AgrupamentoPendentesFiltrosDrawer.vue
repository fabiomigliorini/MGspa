<script setup>
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useAgrupamentoPendenteStore } from 'src/stores/agrupamentoPendenteStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import SelectPessoa from '@components/MgSelectPessoa.vue'
import MgSelectGrupoEconomico from '@components/MgSelectGrupoEconomico.vue'
import MgSelectGrupoCliente from '@components/MgSelectGrupoCliente.vue'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import MgSelectTipoTitulo from '@components/MgSelectTipoTitulo.vue'
import MgSelectFormaPagamento from '@components/MgSelectFormaPagamento.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'

const store = useAgrupamentoPendenteStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

function clear() {
  store.clearFilters()
  store.fetchItems()
}
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Cliente / Portador">
      <MgSelectGrupoCliente
        v-model="store.filters.codgrupocliente"
        multiple
        outlined
        :bottom-slots="false"
        label="Grupos de Cliente"
        class="q-mb-md"
      />
      <MgSelectPortador
        v-model="store.filters.codportador"
        multiple
        outlined
        clearable
        :bottom-slots="false"
        label="Portadores"
      />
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
      />
    </MgFilterGroup>

    <MgFilterGroup title="Tipo / Forma">
      <MgSelectTipoTitulo
        v-model="store.filters.codtipotitulo"
        outlined
        clearable
        :bottom-slots="false"
        label="Tipo de Título"
        class="q-mb-md"
      />
      <MgSelectFormaPagamento
        v-model="store.filters.codformapagamento"
        multiple
        outlined
        clearable
        :bottom-slots="false"
        label="Forma de Pagamento"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Vencimento / Valor">
      <div class="row q-col-gutter-md q-mb-md">
        <div class="col-6">
          <MgInputData
            v-model="store.filters.vencimento_de"
            :bottom-slots="false"
            type="date"
            label="Vencimento"
            stack-label
          />
        </div>
        <div class="col-6">
          <MgInputData
            v-model="store.filters.vencimento_ate"
            :bottom-slots="false"
            type="date"
            label="Até"
            stack-label
          />
        </div>
      </div>
      <div class="row q-col-gutter-md">
        <div class="col-6">
          <MgInputValor
            v-model="store.filters.valor_de"
            :bottom-slots="false"
            label="Valor"
            stack-label
          />
        </div>
        <div class="col-6">
          <MgInputValor
            v-model="store.filters.valor_ate"
            :bottom-slots="false"
            label="Até"
            stack-label
          />
        </div>
      </div>
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
