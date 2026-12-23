<script setup>
import MgInput from '@components/MgInput.vue'
import { watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { useTituloStore } from 'src/stores/tituloStore'
import MgFilterDrawerShell from '@components/MgFilterDrawerShell.vue'
import MgFilterGroup from '@components/MgFilterGroup.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import MgSelectTipoTitulo from '@components/MgSelectTipoTitulo.vue'
import MgSelectContaContabil from '@components/MgSelectContaContabil.vue'
import SelectPessoa from '@components/MgSelectPessoa.vue'
import MgSelectGrupoEconomico from '@components/MgSelectGrupoEconomico.vue'
import MgSelectGrupoCliente from '@components/MgSelectGrupoCliente.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'

const store = useTituloStore()

const debouncedFetch = useDebounceFn(() => store.fetchItems(true), 800)
watch(() => store.filters, debouncedFetch, { deep: true })

const clear = () => {
  store.clearFilters()
  store.fetchItems(true)
}

const statusOptions = [
  { label: 'Abertos', value: 'A' },
  { label: 'Liquidados', value: 'L' },
  { label: 'Abertos e Liquidados', value: 'AL' },
  { label: 'Estornados', value: 'E' },
  { label: 'Liquidados e Estornados', value: 'LE' },
  { label: 'Todos', value: 'T' },
]

const ordemOptions = [
  { label: 'Alfabética / Vencimento', value: 'AV' },
  { label: 'Alfabética / Emissão', value: 'AE' },
  { label: '# Pessoa / Vencimento', value: 'CV' },
  { label: '# Pessoa / Emissão', value: 'CE' },
  { label: 'Vencimento / Saldo', value: 'VS' },
]

const operacaoOptions = [
  { label: 'Todos', value: null },
  { label: 'Crédito', value: 'P' },
  { label: 'Débito', value: 'R' },
]

const gerencialOptions = [
  { label: 'Todos', value: null },
  { label: 'Gerencial', value: 1 },
  { label: 'Fiscal', value: 2 },
]

const boletoOptions = [
  { label: 'Todos', value: null },
  { label: 'Com Boleto Emitido', value: 'B' },
  { label: 'Aberto no Banco', value: 'BA' },
  { label: 'Liquidado no Banco', value: 'BL' },
  { label: 'Sem Boleto', value: 'SB' },
]

const pagarReceberOptions = [
  { label: 'Todos', value: null },
  { label: 'Contas a Receber', value: 'R' },
  { label: 'Contas a Pagar', value: 'P' },
]
</script>

<template>
  <MgFilterDrawerShell :active-count="store.activeFiltersCount" @clear="clear">
    <MgFilterGroup title="Identificação">
      <q-select
        v-model="store.filters.status"
        :options="statusOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Situação"
        class="q-mb-md"
      />
      <MgInputValor
        v-model="store.filters.codtitulo"
        :decimals="0"
        :grouping="false"
        :bottom-slots="false"
        label="Código"
        class="q-mb-md"
      >
        <template #prepend><q-icon name="numbers" /></template>
      </MgInputValor>

      <MgInput
        v-model="store.filters.numero"
        outlined
        :bottom-slots="false"
        label="Número"
        class="q-mb-md"
      />

      <MgInput
        v-model="store.filters.nossonumero"
        outlined
        :bottom-slots="false"
        label="Nosso Número"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Pessoa">
      <SelectPessoa
        v-model="store.filters.codpessoa"
        outlined
        clearable
        :bottom-slots="false"
        label="Pessoa"
        class="q-mb-md"
      />

      <MgSelectGrupoEconomico
        v-model="store.filters.codgrupoeconomico"
        outlined
        clearable
        :bottom-slots="false"
        label="Grupo Econômico"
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

    <MgFilterGroup title="Filial / Tipo / Conta">
      <MgSelectFilial
        v-model="store.filters.codfilial"
        outlined
        clearable
        :bottom-slots="false"
        label="Filial"
        class="q-mb-md"
      />

      <MgSelectTipoTitulo
        v-model="store.filters.codtipotitulo"
        outlined
        clearable
        :bottom-slots="false"
        label="Tipo de Título"
        class="q-mb-md"
      />

      <MgSelectContaContabil
        v-model="store.filters.codcontacontabil"
        outlined
        clearable
        :bottom-slots="false"
        label="Conta Contábil"
        class="q-mb-md"
      />

      <MgSelectPortador
        v-model="store.filters.codportador"
        outlined
        clearable
        :bottom-slots="false"
        label="Portador"
      />
    </MgFilterGroup>

    <MgFilterGroup title="Datas">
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
      <div class="row q-col-gutter-md q-mb-md">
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
      <div class="row q-col-gutter-md">
        <div class="col-6">
          <MgInputData
            v-model="store.filters.liquidacao_de"
            :bottom-slots="false"
            type="date"
            label="Liquidação"
            stack-label
          />
        </div>
        <div class="col-6">
          <MgInputData
            v-model="store.filters.liquidacao_ate"
            :bottom-slots="false"
            type="date"
            label="Até"
            stack-label
          />
        </div>
      </div>
    </MgFilterGroup>

    <MgFilterGroup title="Valores">
      <div class="row q-col-gutter-md q-mb-md">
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
      <div class="row q-col-gutter-md">
        <div class="col-6">
          <MgInputValor
            v-model="store.filters.saldo_de"
            :bottom-slots="false"
            label="Saldo"
            stack-label
          />
        </div>
        <div class="col-6">
          <MgInputValor
            v-model="store.filters.saldo_ate"
            :bottom-slots="false"
            label="Até"
            stack-label
          />
        </div>
      </div>
    </MgFilterGroup>

    <MgFilterGroup title="Operação e Ordem">
      <q-select
        v-model="store.filters.pagarreceber"
        :options="pagarReceberOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Pagar / Receber"
        class="q-mb-md"
      />

      <q-select
        v-model="store.filters.natureza"
        :options="operacaoOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Operação"
        class="q-mb-md"
      />

      <q-select
        v-model="store.filters.gerencial"
        :options="gerencialOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Gerencial / Fiscal"
        class="q-mb-md"
      />

      <q-select
        v-model="store.filters.boleto"
        :options="boletoOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Boleto"
        class="q-mb-md"
      />

      <q-select
        v-model="store.filters.ordem"
        :options="ordemOptions"
        emit-value
        map-options
        outlined
        :bottom-slots="false"
        label="Ordem"
      />
    </MgFilterGroup>
  </MgFilterDrawerShell>
</template>
