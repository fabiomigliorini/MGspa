<script setup>
import { atendimentoStore, FILAS, SITUACOES } from 'stores/atendimento'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectSetor from '@components/MgSelectSetor.vue'
import MgSelectUsuario from '@components/MgSelectUsuario.vue'

// Os filtros da listagem de atendimentos (TASK-323). A página observa e recarrega; aqui é só o
// formulário.
const sAtendimento = atendimentoStore()

const opcoesSituacao = SITUACOES.map((s) => ({ value: s.value, label: s.label }))
const opcoesFila = FILAS.map((f) => ({ value: f.value, label: f.label }))
</script>

<template>
  <MgFilterDrawerShell
    :active-count="sAtendimento.filtrosAtivos"
    @clear="sAtendimento.limparFiltros"
  >
    <MgFilterGroup title="Atendimento">
      <div class="row q-col-gutter-md">
        <div class="col-12">
          <MgInput
            v-model="sAtendimento.filtros.cliente"
            label="Cliente (nome ou celular)"
            clearable
            :bottom-slots="false"
          >
            <template #prepend><q-icon name="search" /></template>
          </MgInput>
        </div>
        <div class="col-6">
          <MgInput
            v-model="sAtendimento.filtros.senha"
            label="Senha"
            maxlength="10"
            clearable
            :bottom-slots="false"
          />
        </div>
        <div class="col-6">
          <MgInputValor
            v-model="sAtendimento.filtros.codatendimento"
            :decimals="0"
            :grouping="false"
            align="left"
            label="Nº do atendimento"
            clearable
            :bottom-slots="false"
          />
        </div>
        <div class="col-12">
          <MgSelect
            v-model="sAtendimento.filtros.situacao"
            :options="opcoesSituacao"
            label="Situação"
            map-options
            emit-value
            clearable
          />
        </div>
        <div class="col-12">
          <MgSelect
            v-model="sAtendimento.filtros.fila"
            :options="opcoesFila"
            label="Fila"
            map-options
            emit-value
            clearable
          />
        </div>
      </div>
    </MgFilterGroup>

    <MgFilterGroup title="Período">
      <div class="row q-col-gutter-md">
        <div class="col-6">
          <MgInputData v-model="sAtendimento.filtros.de" label="De" year-digits="2" />
        </div>
        <div class="col-6">
          <MgInputData v-model="sAtendimento.filtros.ate" label="Até" year-digits="2" />
        </div>
      </div>
    </MgFilterGroup>

    <MgFilterGroup title="Quem">
      <div class="row q-col-gutter-md">
        <div class="col-12">
          <MgSelectSetor v-model="sAtendimento.filtros.codsetor" label="Setor" clearable />
        </div>
        <div class="col-12">
          <MgSelectUsuario v-model="sAtendimento.filtros.codusuario" label="Atendente" clearable />
        </div>
      </div>
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
