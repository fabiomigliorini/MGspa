<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { avisosHorario, formataMinutos, textoHorario } from 'src/utils/escala'
import EditorHorario from 'components/escala/EditorHorario.vue'

// Horário padrão do colaborador (doc-10): o que o rascunho da escala usa em
// cada dia de trabalho. Sábado sem trechos usa o mesmo de segunda a sexta.

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const sEscala = escalaStore()

const horario = ref(null)
const dialog = ref(false)
const model = ref({ semana: [], sabado: [] })

// Os mesmos avisos da célula da escala (almoço, mais de 10 h)
const avisosSemana = computed(() => avisosHorario(horario.value?.semana))
const avisosSabado = computed(() => avisosHorario(horario.value?.sabado))

const carregar = async () => {
  horario.value = await sEscala.horario(props.codcolaborador)
}

const editar = () => {
  model.value = {
    semana: (horario.value?.semana || []).map((t) => [...t]),
    sabado: (horario.value?.sabado || []).map((t) => [...t]),
  }
  if (!model.value.semana.length) {
    model.value.semana = [
      ['08:00', '12:00'],
      ['13:30', '17:54'],
    ]
  }
  dialog.value = true
}

const salvar = async () => {
  const ret = await sEscala.salvarHorario(
    props.codcolaborador,
    model.value.semana,
    model.value.sabado,
  )
  if (ret) {
    horario.value = ret
    dialog.value = false
  }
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
      icon="edit"
      @click="editar()"
    >
      <q-tooltip>Alterar o horário padrão</q-tooltip>
    </q-btn>
  </q-item-label>

  <q-list v-if="horario" class="row">
    <q-item class="col-xs-12 col-sm-6">
      <q-item-section avatar>
        <q-icon
          :name="avisosSemana.length ? 'warning' : 'schedule'"
          :color="avisosSemana.length ? 'orange-8' : 'grey-6'"
        />
      </q-item-section>
      <q-item-section>
        <q-item-label>
          <template v-if="horario.semana.length">
            {{ textoHorario(horario.semana) }}
          </template>
          <span v-else class="text-grey-6">Sem horário</span>
        </q-item-label>
        <q-item-label caption>
          Segunda a sexta
          <template v-if="horario.minutossemana">
            · {{ formataMinutos(horario.minutossemana) }} por dia
          </template>
        </q-item-label>
        <q-item-label v-for="a in avisosSemana" :key="a" caption class="text-orange-8">
          {{ a }}
        </q-item-label>
      </q-item-section>
    </q-item>
    <q-item class="col-xs-12 col-sm-6">
      <q-item-section avatar>
        <q-icon
          :name="avisosSabado.length ? 'warning' : 'weekend'"
          :color="avisosSabado.length ? 'orange-8' : 'grey-6'"
        />
      </q-item-section>
      <q-item-section>
        <q-item-label>
          <template v-if="horario.sabado.length">{{ textoHorario(horario.sabado) }}</template>
          <span v-else class="text-grey-6">O mesmo da semana</span>
        </q-item-label>
        <q-item-label caption>
          Sábado
          <template v-if="horario.minutossabado">
            · {{ formataMinutos(horario.minutossabado) }}
          </template>
        </q-item-label>
        <q-item-label v-for="a in avisosSabado" :key="a" caption class="text-orange-8">
          {{ a }}
        </q-item-label>
      </q-item-section>
    </q-item>
  </q-list>

  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6">Horário padrão</q-item-label>
        <q-separator inset />
        <q-card-section>
          <EditorHorario v-model="model.semana" label="Segunda a sexta" autofocus />
          <q-separator class="q-my-md" />
          <EditorHorario v-model="model.sabado" label="Sábado (vazio = o mesmo da semana)" />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
