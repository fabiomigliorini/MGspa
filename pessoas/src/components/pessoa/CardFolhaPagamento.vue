<script setup>
import { computed, onMounted } from 'vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataNumero } from '@components/formatters'
import { folhaPagamentoStore } from 'src/stores/folhaPagamento'

// Folhas pagas ao colaborador (lotes ativos da folha de pagamento, TASK-291).
// Só aparece para o RH: fica dentro do CardColaborador.
const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const sFolha = folhaPagamentoStore()

const folhas = computed(() => sFolha.folhasDoColaborador[props.codcolaborador] || [])

onMounted(() => sFolha.carregarDoColaborador(props.codcolaborador))
</script>

<template>
  <q-list v-if="folhas.length">
    <template v-for="f in folhas" :key="f.codfolhapagamento">
      <q-separator inset />
      <q-item
        clickable
        :to="{ name: 'rhFolhaPagamento', params: { codfolhapagamento: f.codfolhapagamento } }"
      >
        <q-item-section avatar>
          <q-icon name="request_quote" color="primary" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="text-weight-bold ellipsis">{{ f.tipo_descricao }}</q-item-label>
          <q-item-label caption class="ellipsis">
            Pagar em {{ formataData(f.pagamento) }}
            <template v-if="f.observacao"> · {{ f.observacao }}</template>
          </q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-item-label class="text-grey-9">R$ {{ formataNumero(f.valor) }}</q-item-label>
        </q-item-section>
      </q-item>
    </template>
  </q-list>
  <MgEmptyState v-else plain icon="request_quote">Nenhuma folha lançada.</MgEmptyState>
</template>
