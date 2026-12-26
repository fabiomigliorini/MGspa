<script setup>
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { formataData, formataDiaSemana } from '@components/formatters'
import { escalaStore } from 'stores/escala'
import { textoHorario } from 'src/utils/escala'
import EditorHorario from 'components/escala/EditorHorario.vue'

// Janela do horário da loja numa data (doc-10), aberta da tela do dia: o horário diferente do
// padrão (volta às aulas, Natal até mais tarde) e, no sábado de quem não abre todo sábado e no
// domingo, a loja aberta naquele dia. Tirar o horário da data volta o padrão.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codunidadenegocio: { type: Number, required: true },
  data: { type: String, required: true },
  descricao: { type: String, default: '' },
  // { horario, especial, padrao, abrepadrao }, da API do dia
  loja: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue', 'alterou'])

const $q = useQuasar()
const sEscala = escalaStore()

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const horario = ref([])

// O horário da data; sem ele, o padrão do dia da semana (o domingo começa vazio)
const montar = () => {
  const l = props.loja || {}
  const base = l.especial && l.horario?.length ? l.horario : l.padrao || []
  horario.value = base.map((t) => [...t])
}

const titulo = computed(() => {
  const dia = formataDiaSemana(props.data, false)
  return `Horário da unidade · ${dia}, ${formataData(props.data, 0)}`
})

const explicacao = computed(() => {
  const l = props.loja || {}
  const padrao = l.padrao?.length ? textoHorario(l.padrao) : null
  if (l.especial) {
    // aberta antes de existir horário da data: abre, mas sem horário informado
    if (!l.horario?.length) return 'A unidade abre neste dia, mas sem horário informado.'
    if (!l.abrepadrao) return 'A unidade abre neste dia com este horário.'
    return padrao
      ? `Horário só deste dia. O padrão é ${padrao}.`
      : 'Horário só deste dia. Este dia da semana não tem horário padrão.'
  }
  if (l.abrepadrao) return 'Neste dia vale o padrão. Salvar troca o horário só neste dia.'
  return 'A unidade não abre neste dia. Salvar o horário abre a unidade.'
})

const salvar = async () => {
  const ret = await sEscala.salvarHorarioLojaData(
    props.codunidadenegocio,
    props.data,
    horario.value,
  )
  if (ret) {
    emit('alterou')
    aberto.value = false
  }
}

const excluir = () => {
  const fecha = !props.loja?.abrepadrao
  $q.dialog({
    title: fecha ? 'Fechar a unidade' : 'Voltar ao padrão',
    message: fecha
      ? 'A unidade não abre neste dia e o horário dele é apagado. Continuar?'
      : 'O horário deste dia é apagado e volta o padrão. Continuar?',
    cancel: true,
  }).onOk(async () => {
    const ret = await sEscala.excluirHorarioLojaData(props.codunidadenegocio, props.data)
    if (ret) {
      emit('alterou')
      aberto.value = false
    }
  })
}

watch(
  () => props.modelValue,
  (v) => v && montar(),
)
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6 ellipsis">{{ titulo }}</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="text-body2 q-mb-sm">
            {{ descricao }}<template v-if="descricao"> · </template>{{ explicacao }}
          </div>
          <EditorHorario :avisar="false" v-model="horario" cabecalho />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn
            v-if="loja?.especial"
            flat
            color="red-6"
            :label="loja.abrepadrao ? 'Voltar ao padrão' : 'Fechar a unidade'"
            :disable="sEscala.salvando"
            @click="excluir()"
          />
          <q-space />
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando || !horario.length"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
