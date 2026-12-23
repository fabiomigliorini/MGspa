<script setup>
import { watch, onUnmounted } from 'vue'
import { valeModeloStore } from 'stores/valeModelo'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelectPessoa from '@components/MgSelectPessoa.vue'
import MgInput from '@components/MgInput.vue'

const sVale = valeModeloStore()

// Uma espera só para o filtro inteiro: o MgInputValor emite a cada tecla
// digitada, e sem isso seria uma requisição por dígito.
let timer = null
watch(
  () => sVale.filtros,
  () => {
    clearTimeout(timer)
    timer = setTimeout(() => sVale.carregar(1), 500)
  },
  { deep: true },
)
onUnmounted(() => clearTimeout(timer))

// O watch acima recarrega; chamar aqui tambem faria duas requisicoes.
const limpar = () => sVale.limparFiltros()

const situacaoOptions = [
  { label: 'Ativos', value: 1 },
  { label: 'Inativos', value: 2 },
  { label: 'Todos', value: 9 },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="sVale.filtrosAtivos" @clear="limpar">
    <MgFilterGroup title="Favorecido">
      <MgSelectPessoa
        v-model="sVale.filtros.codpessoafavorecido"
        label="Escola"
        clearable
        :bottom-slots="false"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Descrição">
      <MgInput
        v-model="sVale.filtros.modelo"
        outlined
        clearable
        :bottom-slots="false"
        label="Descrição"
      >
        <template #prepend><q-icon name="search" /></template>
      </MgInput>
    </MgFilterGroup>

    <MgFilterGroup title="Valor">
      <div class="row q-col-gutter-sm">
        <div class="col-6">
          <MgInputValor
            v-model="sVale.filtros.valorde"
            clearable
            :bottom-slots="false"
            label="De R$"
          />
        </div>
        <div class="col-6">
          <MgInputValor
            v-model="sVale.filtros.valorate"
            clearable
            :bottom-slots="false"
            label="Até R$"
          />
        </div>
      </div>
    </MgFilterGroup>

    <MgFilterGroup title="Situação">
      <q-btn-toggle
        v-model="sVale.filtros.inativo"
        spread
        no-caps
        flat
        toggle-color="primary"
        :options="situacaoOptions"
      />
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
