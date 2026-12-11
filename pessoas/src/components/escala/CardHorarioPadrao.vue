<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import {
  avisosHorario,
  DIAS_GRUPO,
  formataMinutos,
  minutosHorario,
  textoHorario,
} from 'src/utils/escala'
import EditorHorario from 'components/escala/EditorHorario.vue'

// Horário padrão do colaborador (doc-10): o que o rascunho da escala usa em
// cada dia de trabalho. Cada dia de segunda (1) a sábado (6) tem o seu.

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const sEscala = escalaStore()

const horario = ref(null)
const dialog = ref(false)
const model = ref({})

// Dias seguidos com o mesmo horário numa linha só ("Segunda a sexta", "Sábado"), com os mesmos
// avisos da célula da escala (almoço, mais de 10 h)
const nomeDias = (dias) => {
  if (dias.length === 1) return dias[0]
  const ultimo = dias[dias.length - 1].toLowerCase()
  return dias.length === 2 ? `${dias[0]} e ${ultimo}` : `${dias[0]} a ${ultimo}`
}

const grupos = computed(() => {
  const ret = []
  DIAS_GRUPO.forEach((d) => {
    const trechos = horario.value?.dias?.[d.value] || []
    const anterior = ret[ret.length - 1]
    if (anterior && JSON.stringify(anterior.horario) === JSON.stringify(trechos)) {
      anterior.dias.push(d.label)
    } else {
      ret.push({ dias: [d.label], horario: trechos })
    }
  })
  return ret.map((g) => ({ ...g, nome: nomeDias(g.dias), avisos: avisosHorario(g.horario) }))
})

const carregar = async () => {
  horario.value = await sEscala.horario(props.codcolaborador)
}

const editar = () => {
  const dias = horario.value?.dias || {}
  const vazio = DIAS_GRUPO.every((d) => !dias[d.value]?.length)
  model.value = Object.fromEntries(
    DIAS_GRUPO.map((d) => [
      d.value,
      vazio
        ? [
            ['08:00', '12:00'],
            ['13:30', '17:54'],
          ]
        : (dias[d.value] || []).map((t) => [...t]),
    ]),
  )
  dialog.value = true
}

// Trechos da grade: o dia com mais trechos; a janela alarga junto (208 px por trecho)
const colunas = computed(() =>
  Math.max(1, ...DIAS_GRUPO.map((d) => model.value[d.value]?.length || 0)),
)

const copiarAnterior = (dia) => {
  model.value[dia] = model.value[dia - 1].map((t) => [...t])
}

const salvar = async () => {
  const ret = await sEscala.salvarHorario(props.codcolaborador, model.value)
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

  <q-dialog v-model="dialog">
    <q-card flat :style="`width: ${290 + 208 * colunas}px; max-width: 95vw`">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6">Horário padrão</q-item-label>
        <q-separator inset />
        <q-card-section class="overflow-auto">
          <EditorHorario
            v-for="(d, i) in DIAS_GRUPO"
            :key="d.value"
            v-model="model[d.value]"
            :label="d.label"
            :colunas="colunas"
            :cabecalho="i === 0"
            :autofocus="i === 0"
          >
            <template #acoes>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="content_copy"
                tabindex="-1"
                :disable="!i"
                @click="copiarAnterior(d.value)"
              >
                <q-tooltip v-if="i"
                  >Copiar de {{ DIAS_GRUPO[i - 1].label.toLowerCase() }}</q-tooltip
                >
              </q-btn>
            </template>
          </EditorHorario>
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
