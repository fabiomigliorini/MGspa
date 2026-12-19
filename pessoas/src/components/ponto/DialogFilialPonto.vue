<script setup>
import { ref, watch } from 'vue'
import { pontoStore } from 'stores/ponto'

// Escolha da filial (o empregador) para o relatório do contador e para o AEJ do
// período do ponto (TASK-312, TASK-316). Lista as filiais com quem bate ponto; quem chama decide o
// que fazer com a escolhida.

const props = defineProps({
  codperiodo: { type: Number, required: true },
  titulo: { type: String, required: true },
  icone: { type: String, default: 'print' },
})
const dialog = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['filial'])

const sPonto = pontoStore()
const filiais = ref(null)

watch(dialog, async (aberto) => {
  if (!aberto) return
  filiais.value = null
  filiais.value = (await sPonto.filiaisRelatorio(props.codperiodo)) || []
})
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 95vw">
      <q-item-label header class="text-h6">{{ titulo }}</q-item-label>
      <q-separator inset />
      <div v-if="!filiais" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>
      <q-list v-else separator class="col scroll">
        <q-item v-for="f in filiais" :key="f.codfilial" clickable @click="emit('filial', f)">
          <q-item-section avatar>
            <q-icon :name="icone" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ f.filial }}</q-item-label>
            <q-item-label caption>
              {{
                f.colaboradores === 1
                  ? '1 colaborador que bate ponto'
                  : `${f.colaboradores} colaboradores que batem ponto`
              }}
            </q-item-label>
          </q-item-section>
        </q-item>
        <q-item v-if="!filiais.length">
          <q-item-section class="text-grey-7">Ninguém no período.</q-item-section>
        </q-item>
      </q-list>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
