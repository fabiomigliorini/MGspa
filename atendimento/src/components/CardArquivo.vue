<script setup>
import { formataReal } from '@components/formatters'
import PreviaArquivo from 'components/PreviaArquivo.vue'

// O card de um arquivo do pedido (TASK-324), o mesmo no Confira o pedido e na página do pedido: a
// prévia em cima (as páginas lado a lado), embaixo o que é, o que vai ser feito e o preço. Sem o
// nome do arquivo: a prévia mostra o que é. O resumo põe os avisos no slot e os botões no acoes.

defineProps({
  // o arquivo da prévia; null enquanto chega, false sem prévia (apagado ou sem conexão)
  arquivo: { type: [File, Boolean], default: null },
  altura: { type: Number, required: true },
  titulo: { type: String, required: true },
  descricao: { type: String, default: null },
  valor: { type: [Number, String], default: null },
})
</script>

<template>
  <q-card flat bordered class="q-mb-md">
    <q-card-section v-if="arquivo !== false" class="q-pa-sm bg-grey-3">
      <PreviaArquivo v-if="arquivo" :arquivo="arquivo" :altura="altura" />
      <div v-else class="row flex-center" :style="{ height: `${altura}px` }">
        <q-spinner color="primary" size="32px" />
      </div>
    </q-card-section>
    <q-item>
      <q-item-section>
        <q-item-label class="text-weight-medium">{{ titulo }}</q-item-label>
        <q-item-label v-if="descricao" class="text-body2 text-grey-9 q-mt-xs">
          {{ descricao }}
        </q-item-label>
        <slot />
      </q-item-section>
      <q-item-section side top>
        <div class="text-weight-medium text-grey-10">
          <template v-if="valor != null">{{ formataReal(valor) }}</template>
        </div>
        <slot name="acoes" />
      </q-item-section>
    </q-item>
  </q-card>
</template>
