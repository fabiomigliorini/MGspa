<script setup>
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { DIAS_GRUPO, faixaHorario } from 'src/utils/escala'
import EditorHorario from 'components/escala/EditorHorario.vue'

// Janela do horário padrão da loja (doc-10): os seis dias, de segunda a sábado, na régua do
// colaborador, e se a loja abre todo sábado. Quem não abre todo sábado usa o horário de sábado
// quando abrir; o domingo não tem padrão (é o horário da data, na tela do dia).

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codunidadenegocio: { type: Number, required: true },
  descricao: { type: String, default: '' },
  // O horário de agora: { 1: [...], …, 6: [...] }
  dias: { type: Object, default: null },
  abresabado: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'salvou'])

const sEscala = escalaStore()

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const model = ref({})
const abreSabado = ref(false)

const montar = () => {
  const dias = props.dias || {}
  model.value = Object.fromEntries(
    DIAS_GRUPO.map((d) => [d.value, (dias[d.value] || []).map((t) => [...t])]),
  )
  abreSabado.value = props.abresabado
}

// A mesma escala de horas nas réguas dos seis dias
const faixa = computed(() => faixaHorario(DIAS_GRUPO.flatMap((d) => model.value[d.value] || [])))

const copiarAnterior = (dia) => {
  model.value[dia] = model.value[dia - 1].map((t) => [...t])
}

const salvar = async () => {
  const ret = await sEscala.salvarHorarioLoja(
    props.codunidadenegocio,
    model.value,
    abreSabado.value,
  )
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
        <q-item-label header class="text-h6 ellipsis">
          Horário da unidade{{ descricao ? ' · ' + descricao : '' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <EditorHorario
            v-for="(d, i) in DIAS_GRUPO"
            :key="d.value"
            v-model="model[d.value]"
            :label="d.label"
            :faixa="faixa"
            :cabecalho="i === 0"
            :avisar="false"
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
          <q-toggle v-model="abreSabado" label="Abre todo sábado" />
          <div class="text-caption text-grey-7">
            {{
              abreSabado
                ? 'O rascunho da escala põe o pessoal para trabalhar no sábado.'
                : 'Sábado é folga de todos. Para abrir num sábado, use o horário da unidade na tela do dia; vale o horário de sábado acima.'
            }}
          </div>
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
