<script setup>
import MgInput from '@components/MgInput.vue'
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { usePixStore } from 'src/stores/pixStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelectPortador from '@components/MgSelectPortador.vue'

const store = usePixStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(true), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

const clear = () => {
  store.clearFilters()
  store.fetchItems(true)
}

const negocioOptions = [
  { label: 'Com', value: 'com' },
  { label: 'Sem', value: 'sem' },
  { label: 'Todos', value: 'todos' },
]

const sortOptions = [
  { label: 'Data', value: 'horario' },
  { label: 'Valor', value: 'valor' },
  { label: 'Nome', value: 'nome' },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Pessoa">
      <MgInput
        v-model="store.filters.nome"
        outlined
        clearable
        :bottom-slots="false"
        label="Nome"
        class="q-mb-sm"
      >
        <template #prepend><q-icon name="search" /></template>
      </MgInput>

      <MgInput
        v-model="store.filters.cpf"
        outlined
        clearable
        :bottom-slots="false"
        label="CPF/CNPJ"
      >
        <template #prepend><q-icon name="badge" /></template>
      </MgInput>
    </MgFilterGroup>

    <MgFilterGroup title="Portador">
      <MgSelectPortador v-model="store.filters.codportador" pix clearable :bottom-slots="false" />
    </MgFilterGroup>

    <MgFilterGroup title="Valor">
      <div class="row q-col-gutter-sm">
        <div class="col-6">
          <MgInputValor
            v-model="store.filters.valorinicial"
            clearable
            :bottom-slots="false"
            label="De R$"
          />
        </div>
        <div class="col-6">
          <MgInputValor
            v-model="store.filters.valorfinal"
            clearable
            :bottom-slots="false"
            label="Até R$"
          />
        </div>
      </div>
    </MgFilterGroup>

    <MgFilterGroup title="Data">
      <MgInputData
        v-model="store.filters.horarioinicial"
        type="timestamp"
        seconds
        clearable
        :bottom-slots="false"
        label="De"
        class="q-mb-sm"
      />

      <MgInputData
        v-model="store.filters.horariofinal"
        type="timestamp"
        seconds
        default-time="end"
        clearable
        :bottom-slots="false"
        label="Até"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Vínculo com Negócio">
      <q-btn-toggle
        v-model="store.filters.negocio"
        spread
        no-caps
        flat
        toggle-color="primary"
        :options="negocioOptions"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Ordenar Por">
      <q-btn-toggle
        v-model="store.filters.sort"
        spread
        no-caps
        flat
        toggle-color="primary"
        :options="sortOptions"
      />
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
