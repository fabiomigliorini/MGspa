<script setup>
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'
import { formataDataAbreviada, formataMesAno, formataDataIso } from '@components/formatters'
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { colaboradorStore } from 'stores/colaborador'
import { hoje, lerDataBr, somaAnos, somaDias } from '@components/utils/datas'
import MgInputData from '@components/MgInputData.vue'

const props = defineProps(['colaborador'])

const $q = useQuasar()
const sColaborador = colaboradorStore()
const model = ref({})
const dialogEditar = ref(false)
const editarFerias = ref(false)

const feriasOrdenadas = computed(() =>
  [...(props.colaborador.Ferias || [])].sort(
    (a, b) => new Date(b.gozoinicio) - new Date(a.gozoinicio),
  ),
)

const brasil = {
  days: 'Domingo_Segunda_Terça_Quarta_Quinta_Sexta_Sábado'.split('_'),
  daysShort: 'Dom_Seg_Ter_Qua_Qui_Sex_Sáb'.split('_'),
  months:
    'Janeiro_Fevereiro_Março_Abril_Maio_Junho_Julho_Agosto_Setembro_Outubro_Novembro_Dezembro'.split(
      '_',
    ),
  monthsShort: 'Jan_Fev_Mar_Abr_Mai_Jun_Jul_Ago_Set_Out_Nov_Dez'.split('_'),
  firstDayOfWeek: 0,
  format24h: true,
  pluralDay: 'dias',
}

function calculaPeriodoAquisitivo(colaborador) {
  var inicio = formataDataIso(colaborador.contratacao)
  var dias = 0
  colaborador.Ferias.forEach((ferias) => {
    var ultima = formataDataIso(ferias.aquisitivoinicio)
    if (inicio === ultima) {
      dias += ferias.dias
    } else if (inicio < ultima) {
      inicio = ultima
      dias = ferias.dias
    }
  })
  if (dias >= 30) {
    inicio = somaAnos(inicio, 1)
    dias = 30
  } else {
    dias = 30 - dias
  }
  return {
    inicio: inicio,
    fim: somaDias(somaAnos(inicio, 1), -1),
    dias: dias,
  }
}

function sugereAquisitivoFim() {
  if (!model.value.aquisitivoinicio) return
  const fim = somaDias(somaAnos(model.value.aquisitivoinicio, 1), -1)
  if (!fim) return
  model.value.aquisitivofim = fim
  sugereGozo()
}

function sugereGozo() {
  if (!model.value.aquisitivofim) return
  const from = somaDias(model.value.aquisitivofim, 1)
  if (!from) return
  const dias = model.value.diasgozo || model.value.dias || 30
  model.value.gozo = {
    from,
    to: somaDias(from, dias - 1),
  }
}

function nova(colaborador) {
  editarFerias.value = false
  dialogEditar.value = true
  const aquisitivo = calculaPeriodoAquisitivo(colaborador)
  const aquisitivoinicio = aquisitivo.inicio
  const aquisitivofim = aquisitivo.fim
  const dias = aquisitivo.dias
  const gozoinicio = somaDias(aquisitivofim, 1)
  const gozofim = somaDias(gozoinicio, dias)
  model.value = {
    codcolaborador: colaborador.codcolaborador,
    aquisitivoinicio,
    aquisitivofim,
    gozo: {
      from: gozoinicio,
      to: gozofim,
    },
    dias: dias,
    diasabono: 0,
    diasdescontados: 0,
    diasgozo: dias,
    observacoes: null,
    prevista: true,
  }
}

function preparaModel() {
  const m = { ...model.value }

  if (m.gozo == null) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: 'Selecione o período de Gozo das Férias!',
    })
    return null
  }

  m.gozoinicio = m.gozo.from
  m.gozofim = m.gozo.to
  delete m.gozo
  return m
}

async function novaFerias() {
  const m = preparaModel()
  if (!m) return
  try {
    const ret = await sColaborador.postFerias(m)
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Férias Criada!',
      })
      dialogEditar.value = false
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response.data.message,
    })
  }
}

async function salvarFerias() {
  const m = preparaModel()
  if (!m) return
  try {
    const ret = await sColaborador.putFerias(m)
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Férias Alterada!',
      })
      dialogEditar.value = false
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response.data.message,
    })
  }
}

const submit = () => {
  editarFerias.value ? salvarFerias() : novaFerias()
}

async function excluir(ferias) {
  $q.dialog({
    title: 'Excluir Férias',
    message: 'Tem certeza que deseja excluir essas Férias?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sColaborador.deleteFerias(ferias)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Férias excluida!',
      })
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response.data.message,
      })
    }
  })
}

function editar(ferias) {
  const m = { ...ferias }
  m.aquisitivoinicio = m.aquisitivoinicio?.substring(0, 10) ?? null
  m.aquisitivofim = m.aquisitivofim?.substring(0, 10) ?? null
  m.gozo = {
    from: m.gozoinicio?.substring(0, 10) ?? null,
    to: m.gozofim?.substring(0, 10) ?? null,
  }
  delete m.gozoinicio
  delete m.gozofim
  model.value = m
  editarFerias.value = true
  dialogEditar.value = true
}

function validaObrigatorio(value) {
  if (!value) {
    return 'Preenchimento Obrigatório!'
  }
  return true
}

function validaData(value) {
  if (!value) {
    return true
  }
  if (!lerDataBr(value)) {
    return 'Data Inválida!'
  }
  return true
}

function validaAqInicio(value) {
  if (!value) {
    return true
  }
  const inicio = lerDataBr(value)
  if (!inicio) {
    return true
  }
  const colaborador = sColaborador.findColaborador(model.value.codcolaborador)
  const contratacao = colaborador?.contratacao?.substring(0, 10)
  if (contratacao && inicio < contratacao) {
    return 'Aquisitivo início não pode ser anterior a contratação!'
  }
  return true
}

function validaAqFim(value) {
  if (!value) {
    return true
  }
  const aqFimISO = lerDataBr(value)
  if (!aqFimISO) {
    return true
  }
  const colaborador = sColaborador.findColaborador(model.value.codcolaborador)
  const rescisao = colaborador?.rescisao?.substring(0, 10)
  if (rescisao && aqFimISO > rescisao) {
    return 'Aquisitivo fim tem que ser anterior a rescisão!'
  }
  const inicio = model.value.aquisitivoinicio
  if (inicio && aqFimISO < inicio) {
    return 'Aquisitivo fim tem que ser depois do inicio!'
  }
  return true
}

function validaDias(value) {
  if (value > 50) {
    return 'Valor muito alto!'
  }
  if (value < 1) {
    return 'Valor muito baixo!'
  }
  return true
}

function calculaDiasGozo() {
  if (!model.value.diasabono || !model.value.diasdescontados) {
    model.value.diasabono = '0'
    model.value.diasdescontados = '0'
  }
  var diasgozo = model.value.dias - model.value.diasabono - model.value.diasdescontados
  model.value.diasgozo = diasgozo
  if (!model.value.gozo?.from) return
  model.value.gozo.to = somaDias(model.value.gozo.from, diasgozo - 1)
}

function calculaFimGozo() {
  if (model.value.gozo == null) {
    return
  }
  var mFrom
  switch (typeof model.value.gozo) {
    case 'string':
      mFrom = model.value.gozo
      break
    case 'object':
      mFrom = model.value.gozo.from
      break
    default:
      mFrom = hoje()
      break
  }
  model.value.gozo = {
    from: mFrom,
    to: somaDias(mFrom, model.value.diasgozo - 1),
  }
}

defineExpose({ nova })
</script>

<template>
  <q-list separator v-if="colaborador.Ferias?.length > 0">
    <template v-for="ferias in feriasOrdenadas" v-bind:key="ferias.codferias">
      <q-item>
        <q-item-section avatar>
          <q-btn dense round flat icon="celebration" color="primary" />
        </q-item-section>

        <q-item-section>
          <q-item-label class="text-weight-bold">
            {{ ferias.dias }} dias em
            {{ formataMesAno(ferias.gozoinicio, 2) }}
            <q-badge v-if="ferias.prevista" color="orange" class="q-ml-sm"> Prevista </q-badge>
          </q-item-label>

          <q-item-label caption v-if="ferias.diasgozo">
            Gozo: {{ formataDataAbreviada(ferias.gozoinicio, 0) }} a
            {{ formataDataAbreviada(ferias.gozofim, 4) }}
          </q-item-label>

          <q-item-label caption v-if="ferias.diasgozo">
            {{ ferias.diasgozo }} Dias Gozo
            <span v-if="ferias.diasabono"> / {{ ferias.diasabono }} de Abono </span>
            <span v-if="ferias.diasdescontados"> / {{ ferias.diasdescontados }} Descontados </span>
            <span v-if="ferias.dias != ferias.diasgozo"> = {{ ferias.dias }} Total </span>
          </q-item-label>

          <q-item-label caption>
            Aquisitivo: {{ formataDataAbreviada(ferias.aquisitivoinicio, 0) }} a
            {{ formataDataAbreviada(ferias.aquisitivofim, 4) }}
          </q-item-label>

          <q-item-label caption v-if="ferias.observacoes">
            {{ ferias.observacoes }}
          </q-item-label>
        </q-item-section>

        <q-item-section side>
          <q-item-label caption>
            <q-btn flat dense round icon="edit" size="sm" color="grey-7" @click="editar(ferias)">
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn flat dense round icon="delete" size="sm" color="grey-7" @click="excluir(ferias)">
              <q-tooltip>Excluir</q-tooltip>
            </q-btn>
          </q-item-label>
        </q-item-section>
      </q-item>
    </template>
  </q-list>
  <div v-else class="q-pa-md text-center text-grey">Nenhuma férias cadastrada</div>

  <!-- Dialog novo Colaborador Ferias -->
  <q-dialog v-model="dialogEditar">
    <q-card bordered flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit="submit()">
        <q-item-label header class="text-h6">
          <template v-if="editarFerias">Editar Férias</template>
          <template v-else>Novas Férias</template>
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <!-- DIAS -->
            <div class="col-3">
              <MgInputValor
                v-model="model.dias"
                :decimals="0"
                :grouping="false"
                label="Dias"
                @change="calculaDiasGozo()"
                autofocus
                inputmode="numeric"
                :min="1"
                :max="50"
                :rules="[validaDias]"
              />
            </div>
            <div class="col-3">
              <MgInputValor
                v-model="model.diasabono"
                :decimals="0"
                :grouping="false"
                label="Abono"
                @change="calculaDiasGozo()"
                inputmode="numeric"
                :min="0"
                :max="model.dias - model.diasdescontados"
              />
            </div>
            <div class="col-3">
              <MgInputValor
                v-model="model.diasdescontados"
                :decimals="0"
                :grouping="false"
                label="Desconto"
                @change="calculaDiasGozo()"
                inputmode="numeric"
                :min="0"
                :max="model.dias - model.diasabono"
              />
            </div>

            <div class="col-3">
              <MgInputValor
                v-model="model.diasgozo"
                :decimals="0"
                :grouping="false"
                label="Dias Gozo"
                :rules="[
                  (val) =>
                    (val !== null && val !== '' && val !== undefined) || 'Dias Gozo Obrigatório',
                ]"
                @change="calculaDiasGozo()"
                inputmode="numeric"
                :min="model.dias - model.diasabono - model.diasdescontados"
                :max="model.dias - model.diasabono - model.diasdescontados"
              />
            </div>

            <!-- AQUISITIVO -->
            <div class="col-6">
              <MgInputData
                type="date"
                v-model="model.aquisitivoinicio"
                label="Aquisitivo de"
                :rules="[validaObrigatorio, validaData, validaAqInicio]"
                @update:model-value="sugereAquisitivoFim"
              />
            </div>
            <div class="col-6">
              <MgInputData
                type="date"
                v-model="model.aquisitivofim"
                label="Aquisitivo até"
                :rules="[validaObrigatorio, validaData, validaAqFim]"
                @update:model-value="sugereGozo"
              />
            </div>

            <div class="col-12">
              <q-toggle
                outlined
                v-model="model.prevista"
                :label="
                  model.prevista
                    ? 'Prevista! Colaborador ainda não tirou as férias, somente previsão!'
                    : 'Efetivada! Colaborador já tirou as férias!'
                "
              />
            </div>
            <div class="col-12 flex flex-center">
              <q-date
                v-model="model.gozo"
                label="Periodo Gozo"
                :locale="brasil"
                range
                mask="YYYY-MM-DD"
                landscape
                @update:model-value="calculaFimGozo"
              />
            </div>
          </div>

          <MgInput
            outlined
            autogrow
            bordeless
            v-model="model.observacoes"
            label="Observações"
            type="textarea"
            class="q-pt-md"
          />
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
