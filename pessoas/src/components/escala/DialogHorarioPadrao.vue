<script setup>
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { DIAS_GRUPO, faixaHorario, nomeCurto } from 'src/utils/escala'
import EditorHorario from 'components/escala/EditorHorario.vue'

// Janela do horário padrão do colaborador (doc-10): os seis dias, de segunda a sábado, cada um
// na sua régua, com o copiar do dia anterior. Abre do card do cadastro e da tela dos horários.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codcolaborador: { type: Number, required: true },
  // O horário de agora: { 1: [...], …, 6: [...] }
  dias: { type: Object, default: null },
  // Na tela dos horários, o nome vai no título
  nome: { type: String, default: '' },
})
const emit = defineEmits(['update:modelValue', 'salvou'])

const sEscala = escalaStore()

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const model = ref({})

const titulo = computed(() =>
  props.nome ? `Horário padrão de ${nomeCurto(props.nome)}` : 'Horário padrão',
)

// Quem não tem horário nenhum começa com 08:00–12:00 e 13:30–17:54 em todos os dias
const montar = () => {
  const dias = props.dias || {}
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
}

// A mesma escala de horas nas réguas dos seis dias
const faixa = computed(() => faixaHorario(DIAS_GRUPO.flatMap((d) => model.value[d.value] || [])))

const copiarAnterior = (dia) => {
  model.value[dia] = model.value[dia - 1].map((t) => [...t])
}

const salvar = async () => {
  const ret = await sEscala.salvarHorario(props.codcolaborador, model.value)
  if (ret) {
    emit('salvou', ret)
    aberto.value = false
  }
}

watch(
  () => props.modelValue,
  (v) => v && montar(),
)
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat class="column no-wrap" style="width: 800px; max-width: 95vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar()">
        <q-item-label header class="text-h6 ellipsis">{{ titulo }}</q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <EditorHorario
            v-for="(d, i) in DIAS_GRUPO"
            :key="d.value"
            v-model="model[d.value]"
            :label="d.label"
            :faixa="faixa"
            :cabecalho="i === 0"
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
                <q-tooltip v-if="i">
                  Copiar de {{ DIAS_GRUPO[i - 1].label.toLowerCase() }}
                </q-tooltip>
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
