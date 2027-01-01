<script setup>
import { watch, onUnmounted } from 'vue'
import { dispositivoStore } from 'stores/dispositivo'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgInput from '@components/MgInput.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgSelectSetor from '@components/MgSelectSetor.vue'

const sDispositivo = dispositivoStore()

// uma espera so' para o filtro inteiro: sem isso seria uma requisicao por tecla
let timer = null
watch(
  () => sDispositivo.filtros,
  () => {
    clearTimeout(timer)
    timer = setTimeout(() => sDispositivo.carregar(), 500)
  },
  { deep: true },
)
onUnmounted(() => clearTimeout(timer))

// o watch acima recarrega; chamar aqui tambem faria duas requisicoes
const limpar = () => sDispositivo.limparFiltros()

// ativo = autorizado; o dispositivo novo nasce inativo
const statusOptions = [
  { label: 'Ativos', value: '' },
  { label: 'Inativos', value: 'inativo' },
  { label: 'Todos', value: 'todos' },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="sDispositivo.filtrosAtivos" @clear="limpar">
    <MgFilterGroup title="Situação">
      <q-option-group v-model="sDispositivo.filtros.status" :options="statusOptions" type="radio" />
    </MgFilterGroup>

    <MgFilterGroup title="Apelido">
      <MgInput
        v-model="sDispositivo.filtros.apelido"
        clearable
        :bottom-slots="false"
        label="Apelido"
      >
        <template #prepend><q-icon name="search" /></template>
      </MgInput>
    </MgFilterGroup>

    <MgFilterGroup title="Perfil">
      <MgInput
        v-model="sDispositivo.filtros.coddispositivoperfil"
        clearable
        :bottom-slots="false"
        label="Código do perfil"
        type="number"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Onde">
      <div class="row q-col-gutter-sm">
        <div class="col-12">
          <MgSelectFilial
            v-model="sDispositivo.filtros.codfilial"
            clearable
            :bottom-slots="false"
          />
        </div>
        <div class="col-12">
          <MgSelectSetor v-model="sDispositivo.filtros.codsetor" clearable :bottom-slots="false" />
        </div>
      </div>
    </MgFilterGroup>

    <MgFilterGroup title="Rede">
      <div class="row q-col-gutter-sm">
        <div class="col-12">
          <MgInput v-model="sDispositivo.filtros.ip" clearable :bottom-slots="false" label="IP" />
        </div>
      </div>
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
