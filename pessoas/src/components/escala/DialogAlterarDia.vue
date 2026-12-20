<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelectUnidadeNegocio from '@components/MgSelectUnidadeNegocio.vue'
import MgSelectSetor from '@components/MgSelectSetor.vue'
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { textoHorario } from 'src/utils/escala'

// Uma alteração da escala do dia, por cima da janela do dia (TASK-336): um trecho
// (entrada e saída, com Excluir), um trecho novo, Trabalha/Folga/Feriado, o horário
// padrão, ou a unidade e o setor do dia. Grava na hora, sem pedir motivo; na semana
// publicada o colaborador dá o ciente (a publicação ainda vai ser revista).
//
// acao: { tipo: 'trecho', indice } (indice null = incluir), { tipo: 'dia', valor: 'T'|'F'|'H' },
// { tipo: 'padrao' } ou { tipo: 'lugar' }
// det: o detalhe da janela do dia (EscalaDiaService::detalhe)

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  det: { type: Object, default: null },
  acao: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue', 'gravou'])

const sEscala = escalaStore()

const form = ref({})

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const publicada = computed(() => props.det?.semana?.status === 'P')
const horarioAtual = computed(() => props.det?.dia?.horario || [])
const tipoAtual = computed(() => props.det?.dia?.tipo || null)
const tipo = computed(() => props.acao?.tipo)
const indice = computed(() => props.acao?.indice ?? null)

watch(
  () => props.modelValue,
  (v) => {
    if (!v || !props.det) return
    const t = indice.value !== null ? horarioAtual.value[indice.value] || [] : []
    form.value = {
      entrada: t[0] || null,
      saida: t[1] || null,
      codunidadenegocio: props.det.dia?.codunidadenegocio || props.det.codunidadenegocio,
      codsetor: props.det.dia?.codsetor || props.det.codsetor,
    }
  },
)

const nomeTipo = { T: 'Trabalha', F: 'Folga', H: 'Feriado' }

const titulo = computed(() => {
  if (tipo.value === 'trecho') {
    return indice.value === null
      ? 'Incluir trecho na escala'
      : `Trecho ${indice.value + 1} da escala`
  }
  if (tipo.value === 'dia') return `${nomeTipo[props.acao.valor]} neste dia`
  if (tipo.value === 'padrao') return 'Usar o horário padrão'
  return 'Unidade e setor do dia'
})

const textoMudanca = computed(() => {
  const padrao = textoHorario(props.det?.padrao || [])
  if (tipo.value === 'padrao') return padrao || 'Sem horário padrão'
  if (tipo.value === 'dia') {
    if (props.acao.valor === 'T') {
      return horarioAtual.value.length
        ? `Com a escala ${textoHorario(horarioAtual.value)}`
        : `Com o horário padrão: ${padrao || 'sem horário padrão'}`
    }
    if (tipoAtual.value === 'T' && horarioAtual.value.length) {
      return `Sai a escala ${textoHorario(horarioAtual.value)}`
    }
  }
  return ''
})

// o que muda e, na semana publicada, o aviso do ciente
const legenda = computed(() =>
  [textoMudanca.value, publicada.value ? 'semana publicada: o colaborador dá o ciente' : '']
    .filter(Boolean)
    .join(' · ')
    .replace(/^s/, 'S'),
)

// o trecho e o lugar têm campos; Trabalha/Folga/Feriado e o padrão só confirmam
const temCampos = computed(() => tipo.value === 'trecho' || tipo.value === 'lugar')

// o dia como vai ficar, para o PUT escala/dia
const montar = (excluir = false) => {
  const d = props.det.dia
  let novoTipo = d?.tipo || 'T'
  let horario = horarioAtual.value.map((t) => [...t])
  let codunidadenegocio = d?.codunidadenegocio || null
  let codsetor = d?.codsetor || null
  if (tipo.value === 'trecho') {
    const trecho = [form.value.entrada, form.value.saida]
    if (novoTipo !== 'T') horario = []
    novoTipo = 'T'
    if (indice.value === null) horario.push(trecho)
    else if (excluir) horario.splice(indice.value, 1)
    else horario[indice.value] = trecho
    horario.sort((a, b) => (a[0] < b[0] ? -1 : 1))
  } else if (tipo.value === 'dia') {
    novoTipo = props.acao.valor
    if (novoTipo === 'T' && !horario.length) horario = (props.det.padrao || []).map((t) => [...t])
  } else if (tipo.value === 'padrao') {
    novoTipo = 'T'
    horario = (props.det.padrao || []).map((t) => [...t])
  } else {
    codunidadenegocio = form.value.codunidadenegocio
    codsetor = form.value.codsetor
  }
  return {
    codcolaborador: props.det.codcolaborador,
    data: props.det.data,
    tipo: novoTipo,
    horario: novoTipo === 'T' ? horario : null,
    codunidadenegocio,
    codsetor,
  }
}

const gravar = async (excluir = false) => {
  const ret = await sEscala.salvarDia(montar(excluir))
  if (!ret) return
  emit('gravou')
  aberto.value = false
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const horaValida = (v) => /^([01]\d|2[0-3]):[0-5]\d$/.test(v || '') || 'Hora inválida'
const depoisDaEntrada = (v) =>
  !form.value.entrada || (v || '') > form.value.entrada || 'Antes da entrada'
// o trecho não encavala em outro do mesmo dia
const semEncavalar = () => {
  const { entrada, saida } = form.value
  if (!entrada || !saida) return true
  const o = horarioAtual.value.find((t, i) => i !== indice.value && entrada < t[1] && t[0] < saida)
  return !o || `Encavala com ${o[0]}–${o[1]}`
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card v-if="det && acao" flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="gravar()">
        <q-item-label header class="text-h6" :class="legenda ? 'q-pb-none' : ''">
          {{ titulo }}
        </q-item-label>
        <div v-if="legenda" class="text-caption text-grey-7 q-px-md q-pb-sm">{{ legenda }}</div>
        <q-separator inset />
        <q-card-section v-if="temCampos" class="col scroll">
          <div class="row q-col-gutter-md">
            <template v-if="tipo === 'trecho'">
              <div class="col-6">
                <MgInput
                  v-model="form.entrada"
                  label="Entrada"
                  mask="##:##"
                  autofocus
                  :rules="[obrigatorio, horaValida]"
                />
              </div>
              <div class="col-6">
                <MgInput
                  v-model="form.saida"
                  label="Saída"
                  mask="##:##"
                  :rules="[obrigatorio, horaValida, depoisDaEntrada, semEncavalar]"
                />
              </div>
            </template>
            <template v-if="tipo === 'lugar'">
              <div class="col-12">
                <MgSelectUnidadeNegocio
                  v-model="form.codunidadenegocio"
                  autofocus
                  :rules="[obrigatorio]"
                />
              </div>
              <div class="col-12">
                <MgSelectSetor v-model="form.codsetor" :rules="[obrigatorio]" />
              </div>
            </template>
          </div>
        </q-card-section>
        <q-separator v-if="temCampos" inset />
        <q-card-actions>
          <q-btn
            v-if="tipo === 'trecho' && indice !== null"
            flat
            label="Excluir"
            color="red-5"
            :disable="sEscala.salvando"
            @click="gravar(true)"
          />
          <q-space />
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" v-close-popup />
          <q-btn
            flat
            type="submit"
            color="primary"
            :label="tipo === 'trecho' && indice === null ? 'Incluir' : 'Salvar'"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
