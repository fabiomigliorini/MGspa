<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import {
  avisosHorario,
  formataMinutos,
  gruposHorario,
  minutosHorario,
  textoHorario,
} from 'src/utils/escala'
import DialogHorarioPadrao from 'components/escala/DialogHorarioPadrao.vue'
import DialogCopiarHorario from 'components/escala/DialogCopiarHorario.vue'

// Horário padrão do colaborador (doc-10): o que o rascunho da escala usa em
// cada dia de trabalho. Cada dia de segunda (1) a sábado (6) tem o seu.

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const sEscala = escalaStore()

const horario = ref(null)
const dialog = ref(false)
const dialogCopiar = ref(false)

// Dias seguidos com o mesmo horário numa linha só ("Segunda a sexta", "Sábado"), com os mesmos
// avisos da célula da escala (almoço, mais de 10 h)
const grupos = computed(() =>
  gruposHorario(horario.value?.dias).map((g) => ({ ...g, avisos: avisosHorario(g.horario) })),
)

const carregar = async () => {
  horario.value = await sEscala.horario(props.codcolaborador)
}

onMounted(carregar)
watch(() => props.codcolaborador, carregar)
</script>

<template>
  <q-item-label header class="row items-center no-wrap">
    Horário padrão
    <q-space />
    <q-btn
      v-if="horario?.podeeditar"
      flat
      dense
      round
      size="sm"
      color="grey-7"
      icon="content_copy"
      @click="dialogCopiar = true"
    >
      <q-tooltip>Copiar para outros colaboradores</q-tooltip>
    </q-btn>
    <q-btn
      v-if="horario?.podeeditar"
      flat
      dense
      round
      size="sm"
      color="grey-7"
      icon="edit"
      @click="dialog = true"
    >
      <q-tooltip>Alterar o horário padrão</q-tooltip>
    </q-btn>
  </q-item-label>

  <q-list v-if="horario" class="row">
    <q-item v-for="g in grupos" :key="g.nome" class="col-xs-12 col-sm-6">
      <q-item-section avatar>
        <q-icon
          :name="g.avisos.length ? 'warning' : 'schedule'"
          :color="g.avisos.length ? 'orange-8' : 'grey-6'"
        />
      </q-item-section>
      <q-item-section>
        <q-item-label>
          <template v-if="g.horario.length">{{ textoHorario(g.horario) }}</template>
          <span v-else class="text-grey-6">Sem horário</span>
        </q-item-label>
        <q-item-label caption>
          {{ g.nome }}
          <template v-if="g.horario.length">
            · {{ formataMinutos(minutosHorario(g.horario)) }}
            <template v-if="g.dias.length > 1">por dia</template>
          </template>
        </q-item-label>
        <q-item-label v-for="a in g.avisos" :key="a" caption class="text-orange-8">
          {{ a }}
        </q-item-label>
      </q-item-section>
    </q-item>
  </q-list>

  <DialogCopiarHorario
    v-model="dialogCopiar"
    :codcolaborador="codcolaborador"
    :dias="horario?.dias"
  />

  <DialogHorarioPadrao
    v-model="dialog"
    :codcolaborador="codcolaborador"
    :dias="horario?.dias"
    @salvou="(ret) => (horario = ret)"
  />
</template>
