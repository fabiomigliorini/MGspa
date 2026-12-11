<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { colaboradorStore } from 'stores/colaborador'
import { pessoaStore } from 'stores/pessoa'
import { tempoRelativo, formataDataAbreviada } from '@components/formatters'
import { hoje, lerDataBr } from '@components/utils/datas'
import MgInputValor from '@components/MgInputValor.vue'
import MgInputData from '@components/MgInputData.vue'
import MgSelectCargo from '@components/MgSelectCargo.vue'

const props = defineProps(['colaboradorCargos'])

const $q = useQuasar()
const sColaborador = colaboradorStore()
const sPessoa = pessoaStore()

async function criarCargo(nome, done) {
  $q.dialog({
    title: 'Deseja criar um novo cargo?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Criar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      const ret = await sPessoa.novoCargo({ cargo: nome })
      modelColaboradorCargo.value.codcargo = ret.data.data.codcargo
      done()
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.message,
      })
    }
  })
}

const cargosOrdenados = computed(() =>
  [...(props.colaboradorCargos.ColaboradorCargo || [])].sort(
    (a, b) => new Date(b.inicio) - new Date(a.inicio),
  ),
)

const dialogColaboradorCargo = ref(false)

// 42 → "42 h (8h24 por dia)"
const formataCarga = (carga) => {
  const dia = Math.round((Number(carga) * 60) / 5)
  const min = String(dia % 60).padStart(2, '0')
  return `${Number(carga).toLocaleString('pt-BR')} h (${Math.floor(dia / 60)}h${min} por dia)`
}
const modelColaboradorCargo = ref({})
const editarCargo = ref(false)

function preencheCargo(colaborador) {
  if (colaborador.ColaboradorCargo.length > 0) {
    modelColaboradorCargo.value = {
      inicio: hoje(),
      codcolaborador: colaborador.codcolaborador,
      cargasemanal: 42,
    }
  } else {
    modelColaboradorCargo.value = {
      inicio: colaborador.contratacao?.substring(0, 10) ?? null,
      codcolaborador: colaborador.codcolaborador,
      cargasemanal: 42,
    }
  }
}

function novoColaboradorCargo(colaborador) {
  editarCargo.value = false
  dialogColaboradorCargo.value = true
  preencheCargo(colaborador)
}

function preparaModel() {
  return { ...modelColaboradorCargo.value }
}

async function novoCargo() {
  try {
    const model = preparaModel()
    const ret = await sColaborador.novoColaboradorCargo(model)
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Colaborador Cargo criado!',
      })
      dialogColaboradorCargo.value = false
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

async function salvarCargo() {
  try {
    const model = preparaModel()
    const ret = await sColaborador.salvarColaboradorCargo(model)
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Colaborador Cargo Alterado!',
      })
      dialogColaboradorCargo.value = false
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
  editarCargo.value ? salvarCargo() : novoCargo()
}

async function excluir(colaboradorCargo) {
  $q.dialog({
    title: 'Excluir Colaborador Cargo',
    message: 'Tem certeza que deseja excluir esse Cargo?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sColaborador.deleteColaboradorCargo(colaboradorCargo)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Colaborador Cargo excluido!',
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

function editarColaboradorCargo(
  codcolaboradorcargo,
  codcolaborador,
  codcargo,
  inicio,
  fim,
  salario,
  observacoes,
  cargasemanal,
) {
  modelColaboradorCargo.value = {
    codcolaboradorcargo: codcolaboradorcargo,
    codcolaborador: codcolaborador,
    codcargo: codcargo,
    inicio: inicio?.substring(0, 10) ?? null,
    fim: fim?.substring(0, 10) ?? null,
    salario: salario,
    observacoes: observacoes,
    cargasemanal: cargasemanal ?? 42,
  }
  editarCargo.value = true
  dialogColaboradorCargo.value = true
}

function validaObrigatorio(value) {
  if (!value) {
    return 'Preenchimento Obrigatório!'
  }
  return true
}

function validaDataValida(value) {
  if (!value) {
    return true
  }
  if (!lerDataBr(value)) {
    return 'Data Inválida!'
  }
  return true
}

function validaInicio(value) {
  if (!value) {
    return true
  }
  const inicio = lerDataBr(value)
  if (!inicio) {
    return true
  }
  const contratacao = props.colaboradorCargos.contratacao?.substring(0, 10)
  if (contratacao && inicio < contratacao) {
    return 'Inicio não pode ser anterior á Contratação!'
  }
  return true
}

function validaFim(value) {
  if (!value) {
    return true
  }
  const fim = lerDataBr(value)
  if (!fim) {
    return true
  }
  const inicio = modelColaboradorCargo.value.inicio
  if (inicio && fim < inicio) {
    return 'Fim não pode ser anterior ao inicio!'
  }
  return true
}

defineExpose({ novoColaboradorCargo })
</script>

<template>
  <q-list separator v-if="colaboradorCargos.ColaboradorCargo?.length > 0">
    <template
      v-for="colaboradorCargo in cargosOrdenados"
      v-bind:key="colaboradorCargo.codcolaboradorcargo"
    >
      <q-item>
        <q-item-section avatar>
          <q-btn dense round flat icon="work" color="primary" />
        </q-item-section>

        <q-item-section>
          <q-item-label class="text-weight-bold">
            {{ colaboradorCargo.Cargo }}
          </q-item-label>

          <q-item-label caption v-if="!colaboradorCargo.fim">
            {{ formataDataAbreviada(colaboradorCargo.inicio, 4) }} a ({{
              tempoRelativo(colaboradorCargo.inicio)
            }})
          </q-item-label>
          <q-item-label caption v-else>
            {{ formataDataAbreviada(colaboradorCargo.inicio, 0) }} a
            {{ formataDataAbreviada(colaboradorCargo.fim, 4) }}
          </q-item-label>

          <q-item-label caption v-if="colaboradorCargo.salario">
            Salário: R$ {{ colaboradorCargo.salario }}
          </q-item-label>

          <q-item-label caption v-if="colaboradorCargo.cargasemanal">
            Carga semanal: {{ formataCarga(colaboradorCargo.cargasemanal) }}
          </q-item-label>

          <q-item-label caption v-if="colaboradorCargo.observacoes">
            {{ colaboradorCargo.observacoes }}
          </q-item-label>
        </q-item-section>

        <q-item-section side>
          <q-item-label caption>
            <q-btn
              flat
              dense
              round
              icon="edit"
              size="sm"
              color="grey-7"
              @click="
                editarColaboradorCargo(
                  colaboradorCargo.codcolaboradorcargo,
                  colaboradorCargo.codcolaborador,
                  colaboradorCargo.codcargo,
                  colaboradorCargo.inicio,
                  colaboradorCargo.fim,
                  colaboradorCargo.salario,
                  colaboradorCargo.observacoes,
                  colaboradorCargo.cargasemanal,
                )
              "
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              icon="delete"
              size="sm"
              color="grey-7"
              @click="excluir(colaboradorCargo)"
            >
              <q-tooltip>Excluir</q-tooltip>
            </q-btn>
          </q-item-label>
        </q-item-section>
      </q-item>
    </template>
  </q-list>
  <div v-else class="q-pa-md text-center text-grey">Nenhum cargo cadastrado</div>

  <!-- Dialog Colaborador Cargo -->
  <q-dialog v-model="dialogColaboradorCargo">
    <q-card bordered flat style="width: 600px; max-width: 90vw">
      <q-form @submit="submit()">
        <q-item-label header class="text-h6">
          <template v-if="editarCargo">Editar Cargo</template>
          <template v-else>Novo Cargo</template>
        </q-item-label>
        <q-separator inset />
        <q-card-section>
          <MgSelectCargo
            v-model="modelColaboradorCargo.codcargo"
            permite-adicionar
            clearable
            reactive-rules
            :rules="[
              (val) => (val !== null && val !== '' && val !== undefined) || 'Cargo Obrigatório',
            ]"
            @adicionar="criarCargo"
          />

          <div class="row q-col-gutter-md">
            <div class="col-6">
              <MgInputData
                type="date"
                v-model="modelColaboradorCargo.inicio"
                label="Início"
                :rules="[validaObrigatorio, validaDataValida, validaInicio]"
              />
            </div>
            <div class="col-6">
              <MgInputData
                type="date"
                v-model="modelColaboradorCargo.fim"
                label="Fim"
                :rules="[validaDataValida, validaFim]"
              />
            </div>
            <div class="col-6">
              <MgInputValor
                prefix="R$"
                :min="0.01"
                v-model="modelColaboradorCargo.salario"
                label="Salário"
              />
            </div>
            <div class="col-6">
              <!-- Escala de folgas (doc-10): 42 h hoje, 40 h depois; a diária é a semanal ÷ 5 -->
              <MgInputValor
                v-model="modelColaboradorCargo.cargasemanal"
                label="Carga semanal"
                suffix="horas"
                :decimals="1"
                :rules="[validaObrigatorio]"
              />
            </div>

            <div class="col-12">
              <MgInput
                outlined
                autogrow
                bordeless
                v-model="modelColaboradorCargo.observacoes"
                label="Observações"
                type="textarea"
              />
            </div>
          </div>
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

<style scoped></style>
