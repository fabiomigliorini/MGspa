<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { extrairErro } from '@components/extrairErro'
import { atendimentoStore, fila as filaDe } from 'stores/atendimento'

// O "Zerar contador" (TASK-343): as filas do setor com a última senha de cada uma. O operador zera
// uma fila e a próxima senha dela volta para 001. Só o contador: quem espera continua na fila, e o
// número dele é pulado.
const model = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sAtendimento = atendimentoStore()

const contadores = ref([])
const carregando = ref(false)

const avisarErro = (e, padrao) =>
  $q.notify({ color: 'red-5', message: extrairErro(e, padrao), timeout: 6000 })

watch(model, async (aberto) => {
  if (!aberto) return
  contadores.value = []
  carregando.value = true
  try {
    contadores.value = await sAtendimento.carregarContadores()
  } catch (e) {
    avisarErro(e, 'Não consegui carregar os contadores.')
  } finally {
    carregando.value = false
  }
})

const zerar = (c) => {
  $q.dialog({
    title: 'Zerar contador',
    message: `Zerar o contador da fila ${c.descricao}? A próxima senha dela volta para ${c.primeira}.`,
    cancel: true,
  }).onOk(async () => {
    try {
      contadores.value = await sAtendimento.zerarContador(c.fila)
      $q.notify({
        color: 'green-5',
        message: `A próxima senha da fila ${c.descricao} é a ${c.primeira}.`,
      })
    } catch (e) {
      avisarErro(e, 'Não consegui zerar o contador.')
    }
  })
}
</script>

<template>
  <q-dialog v-model="model">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">Zerar contador</q-item-label>
      <q-separator inset />
      <q-card-section class="text-caption text-grey-7 q-pb-none">
        A próxima senha da fila zerada volta para 001. Quem espera continua na fila.
      </q-card-section>
      <div v-if="carregando" class="row justify-center q-pa-lg">
        <q-spinner color="primary" size="32px" />
      </div>
      <q-list v-else>
        <q-item v-for="c in contadores" :key="c.fila">
          <q-item-section avatar>
            <q-avatar :color="filaDe(c.fila).cor" text-color="white" :icon="filaDe(c.fila).icone" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ c.ultima || 'Zerado' }}</q-item-label>
            <q-item-label caption>Última senha da fila {{ c.descricao }}</q-item-label>
          </q-item-section>
          <q-item-section side>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="restart_alt"
              :disable="!c.ultima || sAtendimento.salvando"
              @click="zerar(c)"
            >
              <q-tooltip>Zerar a fila {{ c.descricao }}</q-tooltip>
            </q-btn>
          </q-item-section>
        </q-item>
      </q-list>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
