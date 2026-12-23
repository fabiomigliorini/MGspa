<script setup>
import { computed, ref, watch } from 'vue'
import { relogioPontoStore } from 'stores/relogioPonto'

// Quem bate no relógio (TASK-359): todos os colaboradores ativos, um card por unidade do
// setor no período atual, com quem já bate marcado. A caixa da unidade marca ou desmarca
// a unidade inteira; o Salvar grava os marcados e tira os desmarcados do relógio.

const dialog = defineModel({ type: Boolean, default: false })

const props = defineProps({
  relogio: { type: Object, default: null },
})

const sRelogio = relogioPontoStore()

const carregando = ref(false)
const grupos = ref([])

const carregar = async () => {
  carregando.value = true
  grupos.value = []
  const ret = await sRelogio.colaboradores(props.relogio.codrelogioponto)
  carregando.value = false
  grupos.value = ret || []
}

watch(dialog, (aberto) => {
  if (aberto && props.relogio) carregar()
})

const marcadosDoGrupo = (g) => g.colaboradores.filter((c) => c.marcado).length

// a caixa da unidade: todos, nenhum ou parte (o traço)
const estadoGrupo = (g) => {
  const n = marcadosDoGrupo(g)
  if (n === 0) return false
  return n === g.colaboradores.length ? true : null
}

// parte ou nenhum marcado: marca todos; todos marcados: desmarca
const marcarGrupo = (g) => {
  const marcar = estadoGrupo(g) !== true
  g.colaboradores.forEach((c) => (c.marcado = marcar))
}

const marcados = computed(() =>
  grupos.value.flatMap((g) =>
    g.colaboradores.filter((c) => c.marcado).map((c) => c.codcolaborador),
  ),
)

const salvar = async () => {
  if (sRelogio.salvando) return
  const ret = await sRelogio.salvarColaboradores(props.relogio.codrelogioponto, marcados.value)
  if (ret) dialog.value = false
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw; max-height: 90vh">
      <q-item-label header class="text-h6">
        Colaboradores do relógio {{ relogio?.relogioponto }}
      </q-item-label>
      <q-separator inset />

      <div v-if="carregando" class="q-pa-xl flex flex-center">
        <q-spinner color="primary" size="40px" />
      </div>

      <q-card-section v-else class="col scroll">
        <q-card v-for="g in grupos" :key="g.codunidadenegocio || 0" bordered flat class="q-mb-md">
          <q-item-label header class="row items-center no-wrap">
            <q-checkbox
              :model-value="estadoGrupo(g)"
              toggle-indeterminate
              class="q-mr-sm"
              @update:model-value="marcarGrupo(g)"
            />
            <div class="col ellipsis">{{ g.unidade }}</div>
            <div>{{ marcadosDoGrupo(g) }} de {{ g.colaboradores.length }}</div>
          </q-item-label>
          <q-list separator>
            <q-item v-for="c in g.colaboradores" :key="c.codcolaborador" tag="label" clickable>
              <q-item-section side>
                <q-checkbox v-model="c.marcado" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ c.pessoa }}</q-item-label>
                <q-item-label v-if="c.setor" caption>{{ c.setor }}</q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>
      </q-card-section>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <div class="text-caption text-grey-7 q-ml-sm">{{ marcados.length }} marcados</div>
        <q-space />
        <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
        <q-btn
          flat
          label="Salvar"
          :loading="sRelogio.salvando"
          :disable="carregando"
          @click="salvar()"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
