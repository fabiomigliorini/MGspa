<script setup>
import { computed } from 'vue'
import { useBoletoStore } from 'src/stores/boletoStore'
import { TIPO_BAIXA } from 'src/constants/tituloBoleto'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import MgSelect from '@components/MgSelect.vue'

const store = useBoletoStore()

const tiposBaixa = Object.entries(TIPO_BAIXA).map(([value, label]) => ({
  value: Number(value),
  label,
}))

const activeCount = computed(() => {
  const f = store.baixadosFiltros
  let count = 0
  if (f.codportador) count++
  if (f.tipobaixa) count++
  return count
})

function limpar() {
  store.baixadosFiltros.codportador = null
  store.baixadosFiltros.tipobaixa = null
}
</script>

<template>
  <MgFilterDrawerShell title="Filtros" :active-count="activeCount" @clear="limpar">
    <MgFilterGroup title="Portador">
      <MgSelectPortador
        v-model="store.baixadosFiltros.codportador"
        label="Portador"
        outlined
        clearable
        :bottom-slots="false"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Tipo de Baixa">
      <MgSelect
        v-model="store.baixadosFiltros.tipobaixa"
        :options="tiposBaixa"
        label="Tipo de Baixa"
        outlined
        clearable
        emit-value
        map-options
        :bottom-slots="false"
      />
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
