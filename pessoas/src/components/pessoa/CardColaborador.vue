<script setup>
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelect from '@components/MgSelect.vue'
import { formataDataAbreviada, formataNumero } from '@components/formatters'
import { ref, computed, onMounted, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute } from 'vue-router'
import { colaboradorStore } from 'stores/colaborador'
import { diasEntre, duracao, hoje, lerDataBr, somaDias } from '@components/utils/datas'

const DIAS_EXPERIENCIA = 30

import CardColaboradorCargo from 'components/pessoa/CardColaboradorCargo.vue'
import CardFerias from 'components/pessoa/CardFerias.vue'
import CardFolhaPagamento from 'components/pessoa/CardFolhaPagamento.vue'
import SelectFilial from '@components/MgSelectFilial.vue'
import MgInputData from '@components/MgInputData.vue'
import CardHorarioPadrao from 'components/escala/CardHorarioPadrao.vue'
import CardAfastamentos from 'components/escala/CardAfastamentos.vue'
import CardAtestados from 'components/ponto/CardAtestados.vue'
import CardGestacoes from 'components/ponto/CardGestacoes.vue'
import CardBancoHoras from 'components/ponto/CardBancoHoras.vue'
import ItemAcordoColaborador from 'components/pessoa/ItemAcordoColaborador.vue'
import MgSelectRelogioPonto from '@components/MgSelectRelogioPonto.vue'

const $q = useQuasar()
const sColaborador = colaboradorStore()
const route = useRoute()

const modelColaborador = ref({})
const editColaborador = ref(false)
const salvando = ref(false)
const dialogNovoColaborador = ref(false)
const refCardFerias = ref(null)
const refCardColaboradorCargo = ref(null)
const dialogPdfFicha = ref(false)
const pdfUrl = ref(null)
const colaboradorAtual = ref(null)
const uploadingFicha = ref(false)

const visualizarFicha = async (colaborador) => {
  try {
    colaboradorAtual.value = colaborador
    const response = await sColaborador.getFichaColaborador(colaborador.codcolaborador)
    const blob = new Blob([response.data], { type: 'application/pdf' })
    const blobUrl = URL.createObjectURL(blob)
    if ($q.platform.is.android) {
      window.open(blobUrl, '_blank')
    } else {
      pdfUrl.value = blobUrl
      dialogPdfFicha.value = true
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || 'Erro ao carregar a ficha do colaborador',
    })
  }
}

const uploadFichaParaDrive = async () => {
  if (!colaboradorAtual.value) return

  uploadingFicha.value = true
  try {
    const response = await sColaborador.uploadFichaColaborador(
      colaboradorAtual.value.codcolaborador,
    )

    if (response.data.folder_url) {
      window.open(response.data.folder_url, '_blank')
    }

    if (response.data.file_url) {
      window.open(response.data.file_url, '_blank')
    }

    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: 'Ficha enviada para o Google Drive!',
    })
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || 'Erro ao enviar a ficha para o Google Drive',
    })
  } finally {
    uploadingFicha.value = false
  }
}

const fecharPdfFicha = () => {
  if (pdfUrl.value) {
    URL.revokeObjectURL(pdfUrl.value)
    pdfUrl.value = null
  }
  colaboradorAtual.value = null
  dialogPdfFicha.value = false
}

const novaFerias = (iColaborador, colaborador) => {
  refCardFerias.value[iColaborador].nova(colaborador)
}

const novoColaboradorCargo = (iColaborador, colaborador) => {
  refCardColaboradorCargo.value[iColaborador].novoColaboradorCargo(colaborador)
}

const preencheExperiencia = () => {
  const diasExp = modelColaborador.value.diasExperiencia || DIAS_EXPERIENCIA
  modelColaborador.value.diasExperiencia = diasExp
  modelColaborador.value.experiencia = somaDias(modelColaborador.value.contratacao, diasExp - 1)
  const diasRen = modelColaborador.value.diasRenovacao || DIAS_EXPERIENCIA
  modelColaborador.value.diasRenovacao = diasRen
  modelColaborador.value.renovacaoexperiencia = somaDias(
    modelColaborador.value.experiencia,
    diasRen,
  )
}

const alterouDiasExperiencia = () => {
  if (!modelColaborador.value.diasExperiencia) {
    modelColaborador.value.experiencia = null
    modelColaborador.value.diasExperiencia = null
    return
  }
  if (modelColaborador.value.contratacao) {
    const experiencia = somaDias(
      modelColaborador.value.contratacao,
      modelColaborador.value.diasExperiencia - 1,
    )
    if (experiencia) {
      modelColaborador.value.experiencia = experiencia
      alterouDiasRenovacao()
    }
  }
}

const alterouDiasRenovacao = () => {
  if (!modelColaborador.value.diasRenovacao) {
    modelColaborador.value.renovacaoexperiencia = null
    modelColaborador.value.diasRenovacao = null
    return
  }
  if (modelColaborador.value.experiencia) {
    const renovacao = somaDias(
      modelColaborador.value.experiencia,
      modelColaborador.value.diasRenovacao,
    )
    if (renovacao) {
      modelColaborador.value.renovacaoexperiencia = renovacao
    }
  }
}

const alterouExperiencia = () => {
  if (modelColaborador.value.contratacao && modelColaborador.value.experiencia) {
    const dias = diasEntre(modelColaborador.value.contratacao, modelColaborador.value.experiencia)
    if (dias !== null) {
      modelColaborador.value.diasExperiencia = dias + 1
    }
  }
  alterouDiasRenovacao()
}

const alterouRenovacao = () => {
  if (modelColaborador.value.experiencia && modelColaborador.value.renovacaoexperiencia) {
    const dias = diasEntre(
      modelColaborador.value.experiencia,
      modelColaborador.value.renovacaoexperiencia,
    )
    if (dias !== null) {
      modelColaborador.value.diasRenovacao = dias
    }
  }
}

const novoColaborador = async () => {
  if (salvando.value) return
  salvando.value = true
  modelColaborador.value.codpessoa = route.params.id

  const colab = { ...modelColaborador.value }
  delete colab.diasExperiencia
  delete colab.diasRenovacao

  try {
    const ret = await sColaborador.novoColaborador(colab)
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Colaborador criado!',
      })
      dialogNovoColaborador.value = false
      sColaborador.colaboradores.push(ret.data.data)
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response.data.message,
    })
  } finally {
    salvando.value = false
  }
}

const salvarColaborador = async () => {
  if (salvando.value) return
  salvando.value = true
  const colab = { ...modelColaborador.value }
  delete colab.diasExperiencia
  delete colab.diasRenovacao

  try {
    const ret = await sColaborador.salvarColaborador(colab)

    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Colaborador Alterado!',
      })
      dialogNovoColaborador.value = false
      const i = sColaborador.colaboradores.findIndex(
        (item) => item.codcolaborador === modelColaborador.value.codcolaborador,
      )
      sColaborador.colaboradores[i] = ret.data.data
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response.data.message,
    })
  } finally {
    salvando.value = false
  }
}

const excluirColaborador = async (colaborador) => {
  $q.dialog({
    title: 'Excluir Colaborador',
    message: 'Tem certeza que deseja excluir esse colaborador?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sColaborador.excluirColaborador(colaborador)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Colaborador excluido!',
      })
      await sColaborador.getColaboradores(route.params.id)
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

const editarColaborador = (
  codcolaborador,
  codfilial,
  contratacao,
  vinculo,
  experiencia,
  renovacaoexperiencia,
  rescisao,
  numeroponto,
  numerocontabilidade,
  observacoes,
  valordiaria,
  bateponto,
  bancohoras,
  relogios,
) => {
  dialogNovoColaborador.value = true
  editColaborador.value = true

  modelColaborador.value = {
    codcolaborador,
    codfilial,
    contratacao: contratacao?.substring(0, 10) ?? null,
    vinculo,
    experiencia: experiencia?.substring(0, 10) ?? null,
    renovacaoexperiencia: renovacaoexperiencia?.substring(0, 10) ?? null,
    rescisao: rescisao?.substring(0, 10) ?? null,
    numeroponto,
    numerocontabilidade,
    observacoes,
    valordiaria,
    bateponto,
    bancohoras,
    relogios: (relogios || []).map((r) => r.codrelogioponto),
  }

  if (contratacao && experiencia) {
    const dias = diasEntre(modelColaborador.value.contratacao, modelColaborador.value.experiencia)
    if (dias !== null) {
      modelColaborador.value.diasExperiencia = dias + 1
    }
  }
  if (experiencia && renovacaoexperiencia) {
    const dias = diasEntre(
      modelColaborador.value.experiencia,
      modelColaborador.value.renovacaoexperiencia,
    )
    if (dias !== null) {
      modelColaborador.value.diasRenovacao = dias
    }
  }
}

const validaObrigatorio = (value) => {
  if (!value) {
    return 'Preenchimento Obrigatório!'
  }
  return true
}

const validaData = (value) => {
  if (!value) {
    return true
  }
  if (!lerDataBr(value)) {
    return 'Data Inválida!'
  }
  return true
}

const validaContratacao = (value) => {
  if (!value) return true
  const cont = lerDataBr(value)
  if (!cont) return true
  if (cont > somaDias(hoje(), 7)) {
    return 'Data Muito no Futuro!'
  }
  return true
}

const validaPeriodo = (value, dataBase, msgAnterior) => {
  if (!value || !dataBase) return true
  const dataISO = lerDataBr(value)
  if (!dataISO) return true
  if (dataISO < dataBase) return msgAnterior
  if (dataISO > somaDias(dataBase, 60)) return 'Data Muito no Futuro!'
  return true
}

const validaExperiencia = (value) => {
  return validaPeriodo(
    value,
    modelColaborador.value.contratacao,
    'Experiência não pode ser anterior à Contratação!',
  )
}

const validaRenovacaoExperiencia = (value) => {
  return validaPeriodo(
    value,
    modelColaborador.value.experiencia,
    'Renovação não pode ser anterior à Experiência!',
  )
}

const validaRescisao = (value) => {
  if (!value) {
    return true
  }
  const resISO = lerDataBr(value)
  if (!resISO) return true
  const contratacao = modelColaborador.value.contratacao
  if (contratacao && contratacao > resISO) {
    return 'Rescisão não pode ser anterior à Contratação!'
  }
  if (editColaborador.value == true) {
    const colaborador = sColaborador.colaboradores.find(
      (c) => c.codcolaborador === modelColaborador.value.codcolaborador,
    )
    let minISO = contratacao
    colaborador.ColaboradorCargo.forEach((cc) => {
      const inicioISO = cc.inicio?.substring(0, 10)
      if (inicioISO && (!minISO || inicioISO > minISO)) minISO = inicioISO
      const fimISO = cc.fim?.substring(0, 10)
      if (fimISO && (!minISO || fimISO > minISO)) minISO = fimISO
    })
    if (minISO && minISO > resISO) {
      return 'Existe cargo com data inicial/final posterior à Recisão!'
    }
  }
  return true
}

const alterouVinculo = () => {
  if (!isClt.value) {
    modelColaborador.value.diasExperiencia = null
    modelColaborador.value.experiencia = null
    modelColaborador.value.diasRenovacao = null
    modelColaborador.value.renovacaoexperiencia = null
  } else if (!modelColaborador.value.experiencia && modelColaborador.value.contratacao) {
    modelColaborador.value.diasExperiencia = DIAS_EXPERIENCIA
    modelColaborador.value.diasRenovacao = DIAS_EXPERIENCIA
    preencheExperiencia()
  }
}

const abrirNovoColaborador = () => {
  editColaborador.value = false
  modelColaborador.value = {
    contratacao: hoje(),
    vinculo: 1,
    diasExperiencia: DIAS_EXPERIENCIA,
    diasRenovacao: DIAS_EXPERIENCIA,
    bateponto: true,
    bancohoras: false,
    relogios: [],
  }
  preencheExperiencia()
  dialogNovoColaborador.value = true
}

const submit = () => {
  editColaborador.value ? salvarColaborador() : novoColaborador()
}

const isClt = computed(() => modelColaborador.value.vinculo === 1)

// O Número Ponto padrão é o código do colaborador com 8 dígitos, o mesmo com que o
// colaborador novo nasce (RelogioPontoCadastroService::numeroPadrao, TASK-358).
const numeroPontoPadrao = computed(() =>
  String(modelColaborador.value.codcolaborador ?? '').padStart(8, '0'),
)

const colaboradoresOrdenados = computed(() =>
  [...sColaborador.colaboradores].sort((a, b) => new Date(b.contratacao) - new Date(a.contratacao)),
)

function formataDuracao(inicio, fim) {
  const { anos, meses, dias } = duracao(inicio, fim) ?? {}
  const partes = []
  if (anos > 0) partes.push(`${anos} ${anos === 1 ? 'ano' : 'anos'}`)
  if (meses > 0) partes.push(`${meses} ${meses === 1 ? 'mês' : 'meses'}`)
  if (dias > 0) partes.push(`${dias} ${dias === 1 ? 'dia' : 'dias'}`)
  return partes.join(', ') || '0 dias'
}

onMounted(() => {
  sColaborador.getColaboradores(route.params.id)
})

watch(
  () => route.params.id,
  (novoId) => {
    if (novoId) {
      sColaborador.getColaboradores(novoId)
    }
  },
)
</script>

<template v-if="user.temPermissao('Recursos Humanos')">
  <q-card bordered flat class="q-mb-md" v-if="sColaborador.colaboradores.length === 0">
    <q-item-label header class="row items-center no-wrap">
      Registro de Colaborador
      <q-space />
      <q-btn
        flat
        round
        dense
        icon="add"
        size="sm"
        color="primary"
        @click="abrirNovoColaborador()"
      />
    </q-item-label>
    <div class="q-pa-md text-center text-grey">Nenhum registro de colaborador</div>
  </q-card>

  <div
    v-for="(colaborador, iColaborador) in colaboradoresOrdenados"
    v-bind:key="colaborador.codcolaborador"
  >
    <q-card bordered flat class="q-mb-md q-pb-md">
      <q-item-label header class="row items-center no-wrap">
        <span>
          <span v-if="colaborador.vinculo == 1">CLT</span>
          <span v-if="colaborador.vinculo == 2">Menor Aprendiz</span>
          <span v-if="colaborador.vinculo == 901">Estagiário</span>
          <span v-if="colaborador.vinculo == 90">Terceirizado</span>
          <span v-if="colaborador.vinculo == 91">Diarista</span>
          <span v-if="colaborador.vinculo == 723">Sócio (pró-labore)</span>
          em {{ colaborador.Filial }}
        </span>
        <q-space />
        <q-btn
          flat
          round
          dense
          icon="edit"
          size="sm"
          color="grey-7"
          @click="
            editarColaborador(
              colaborador.codcolaborador,
              colaborador.codfilial,
              colaborador.contratacao,
              colaborador.vinculo,
              colaborador.experiencia,
              colaborador.renovacaoexperiencia,
              colaborador.rescisao,
              colaborador.numeroponto,
              colaborador.numerocontabilidade,
              colaborador.observacoes,
              colaborador.valordiaria,
              colaborador.bateponto,
              colaborador.bancohoras,
              colaborador.relogios,
            )
          "
        />
        <q-btn
          flat
          round
          dense
          icon="delete"
          size="sm"
          color="grey-7"
          @click="excluirColaborador(colaborador)"
        />
        <q-btn
          flat
          round
          dense
          icon="description"
          size="sm"
          color="grey-7"
          @click="visualizarFicha(colaborador)"
        >
          <q-tooltip>Ficha do Colaborador</q-tooltip>
        </q-btn>
        <q-btn
          flat
          round
          dense
          icon="folder"
          size="sm"
          color="grey-7"
          :href="'https://drive.google.com/drive/folders/' + colaborador.googledrivefolderid"
          target="_blank"
        >
          <q-tooltip>Arquivos do Colaborador</q-tooltip>
        </q-btn>
        <q-btn
          flat
          round
          dense
          icon="add"
          size="sm"
          color="primary"
          @click="abrirNovoColaborador()"
        >
          <q-tooltip>Novo Colaborador</q-tooltip>
        </q-btn>
      </q-item-label>

      <q-list class="row">
        <q-item class="col-xs-12 col-sm-6">
          <q-item-section avatar>
            <q-icon name="event" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>
              {{ formataDataAbreviada(colaborador.contratacao, 4) }}
              <template v-if="colaborador.rescisao">
                até
                {{ formataDataAbreviada(colaborador.rescisao, 4) }}
              </template>
            </q-item-label>
            <div class="text-caption text-grey-7">
              <template v-if="!colaborador.rescisao">
                {{ formataDuracao(colaborador.contratacao, hoje()) }}
              </template>
              <template v-else>
                {{ formataDuracao(colaborador.contratacao, colaborador.rescisao) }}
              </template>
            </div>
            <q-item-label caption>Contratação / Rescisão</q-item-label>
          </q-item-section>
        </q-item>
        <item-acordo-colaborador
          :key="
            [
              colaborador.vinculo,
              colaborador.bateponto,
              colaborador.bancohoras,
              colaborador.rescisao,
            ].join()
          "
          :codcolaborador="colaborador.codcolaborador"
        />
        <q-item class="col-xs-12 col-sm-6" v-if="colaborador.experiencia">
          <q-item-section avatar>
            <q-icon name="update" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>
              {{ formataDataAbreviada(colaborador.experiencia, 4) }}
              <template v-if="colaborador.renovacaoexperiencia">
                e
                {{ formataDataAbreviada(colaborador.renovacaoexperiencia, 4) }}
              </template>
            </q-item-label>
            <div class="text-caption text-grey-7">
              {{ diasEntre(colaborador.contratacao, colaborador.experiencia) + 1 }}
              dias
              <template v-if="colaborador.renovacaoexperiencia">
                +
                {{ diasEntre(colaborador.experiencia, colaborador.renovacaoexperiencia) }}
                dias
              </template>
            </div>
            <q-item-label caption>Experiência / Renovação</q-item-label>
          </q-item-section>
        </q-item>
        <q-item
          class="col-xs-12 col-sm-6"
          v-if="colaborador.numeroponto || colaborador.numerocontabilidade"
        >
          <q-item-section avatar>
            <q-icon name="badge" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>
              <span v-if="colaborador.numeroponto">{{ colaborador.numeroponto }}</span>
              <span v-if="colaborador.numerocontabilidade">
                / {{ colaborador.numerocontabilidade }}
              </span>
            </q-item-label>
            <q-item-label caption>Ponto / Contabilidade</q-item-label>
          </q-item-section>
        </q-item>
        <q-item
          class="col-xs-12 col-sm-6"
          v-if="colaborador.relogios?.length || (colaborador.bateponto && !colaborador.rescisao)"
        >
          <q-item-section avatar>
            <q-icon name="fingerprint" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label v-if="colaborador.relogios?.length">
              {{ colaborador.relogios.map((r) => r.relogioponto).join(', ') }}
            </q-item-label>
            <q-item-label v-else class="text-orange-8">Nenhum</q-item-label>
            <q-item-label caption>Relógios de ponto</q-item-label>
          </q-item-section>
        </q-item>
        <q-item class="col-xs-12 col-sm-6" v-if="colaborador.bateponto === false">
          <q-item-section avatar>
            <q-icon name="fingerprint" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>Não bate ponto</q-item-label>
            <q-item-label caption>A folga se confirma à mão na escala</q-item-label>
          </q-item-section>
        </q-item>
        <q-item class="col-xs-12 col-sm-6" v-if="colaborador.bancohoras">
          <q-item-section avatar>
            <q-icon name="savings" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>Tem acordo de banco de horas</q-item-label>
            <q-item-label caption
              >Sem acordo, o saldo do dia vira hora extra ou desconto</q-item-label
            >
          </q-item-section>
        </q-item>
        <q-item class="col-xs-12 col-sm-6" v-if="colaborador.valordiaria">
          <q-item-section avatar>
            <q-icon name="payments" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>R$ {{ formataNumero(colaborador.valordiaria) }}</q-item-label>
            <q-item-label caption>Valor da diária avulsa</q-item-label>
          </q-item-section>
        </q-item>
        <q-item class="col-12" v-if="colaborador.observacoes">
          <q-item-section avatar>
            <q-icon name="notes" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label style="white-space: pre-line">
              {{ colaborador.observacoes }}
            </q-item-label>
            <q-item-label caption>Observações</q-item-label>
          </q-item-section>
        </q-item>
      </q-list>

      <q-item-label header class="row items-center no-wrap">
        Cargos
        <q-space />
        <q-btn
          flat
          round
          dense
          icon="add"
          size="sm"
          color="primary"
          @click="novoColaboradorCargo(iColaborador, colaborador)"
        />
      </q-item-label>

      <card-colaborador-cargo ref="refCardColaboradorCargo" :colaboradorCargos="colaborador" />

      <q-item-label header class="row items-center no-wrap">
        Férias
        <q-space />
        <q-btn
          flat
          round
          dense
          icon="add"
          size="sm"
          color="primary"
          @click="novaFerias(iColaborador, colaborador)"
        />
      </q-item-label>

      <card-ferias ref="refCardFerias" :colaborador="colaborador" />

      <card-horario-padrao :codcolaborador="colaborador.codcolaborador" />

      <card-afastamentos :codcolaborador="colaborador.codcolaborador" />

      <card-atestados :codcolaborador="colaborador.codcolaborador" />

      <card-gestacoes :codcolaborador="colaborador.codcolaborador" />

      <card-banco-horas :codcolaborador="colaborador.codcolaborador" />

      <q-item-label header>Folhas pagas</q-item-label>

      <card-folha-pagamento :codcolaborador="colaborador.codcolaborador" />
    </q-card>
  </div>

  <!-- Dialog novo Colaborador -->
  <q-dialog v-model="dialogNovoColaborador">
    <q-card bordered flat class="column no-wrap" style="min-width: 350px">
      <q-form class="col column no-wrap" @submit="submit()">
        <q-item-label header class="text-h6">
          <template v-if="editColaborador">Editar Colaborador</template>
          <template v-else>Novo Colaborador</template>
        </q-item-label>

        <q-separator inset />

        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <!-- FILIAL -->
            <div class="col-6">
              <select-filial
                v-model="modelColaborador.codfilial"
                :rules="[
                  (val) =>
                    (val !== null && val !== '' && val !== undefined) || 'Filial Obrigatório',
                ]"
                autofocus
                clearable
              />
            </div>

            <!-- VINCULO -->
            <div class="col-6">
              <!-- O sócio é contribuinte individual no eSocial: 723 é o código da
                   categoria dele, como o 901 do Estagiário (TASK-394). -->
              <MgSelect
                v-model="modelColaborador.vinculo"
                label="Vinculo"
                :options="[
                  { label: 'CLT', value: 1 },
                  { label: 'Menor Aprendiz', value: 2 },
                  { label: 'Estagiário', value: 901 },
                  { label: 'Terceirizado', value: 90 },
                  { label: 'Diarista', value: 91 },
                  { label: 'Sócio (pró-labore)', value: 723 },
                ]"
                map-options
                emit-value
                :rules="[
                  (val) =>
                    (val !== null && val !== '' && val !== undefined) || 'Vinculo Obrigatório',
                ]"
                @update:model-value="alterouVinculo()"
              />
            </div>

            <!-- CONTRATACAO -->
            <div class="col-6">
              <MgInputData
                type="date"
                v-model="modelColaborador.contratacao"
                label="Contratação"
                :rules="[validaObrigatorio, validaData, validaContratacao]"
                @update:model-value="preencheExperiencia()"
              />
            </div>

            <!-- RESCISAO -->
            <div class="col-6">
              <MgInputData
                type="date"
                v-model="modelColaborador.rescisao"
                label="Rescisão"
                :rules="[validaData, validaRescisao]"
              />
            </div>

            <!-- DIAS DE EXPERIENCIA -->
            <div class="col-2">
              <MgInputValor
                v-model="modelColaborador.diasExperiencia"
                :decimals="0"
                :grouping="false"
                :min="0"
                label="Dias Exp."
                input-class="text-center"
                :disable="!isClt"
                @change="alterouDiasExperiencia()"
              />
            </div>

            <!-- FIM DA EXPERIENCIA -->
            <div class="col-4">
              <MgInputData
                type="date"
                v-model="modelColaborador.experiencia"
                label="Experiência"
                :rules="[validaData, validaExperiencia]"
                :readonly="!isClt"
                @update:model-value="alterouExperiencia()"
              />
            </div>

            <!-- DIAS DA RENOVACAO -->
            <div class="col-2">
              <MgInputValor
                v-model="modelColaborador.diasRenovacao"
                :decimals="0"
                :grouping="false"
                :min="0"
                label="Dias Ren."
                input-class="text-center"
                :disable="!isClt"
                @change="alterouDiasRenovacao()"
              />
            </div>

            <!-- FINAL DA RENOVACAO DA EXPERIENCIA -->
            <div class="col-4">
              <MgInputData
                type="date"
                v-model="modelColaborador.renovacaoexperiencia"
                label="Renovação Experiência"
                :rules="[validaData, validaRenovacaoExperiencia]"
                :readonly="!isClt"
                @update:model-value="alterouRenovacao()"
              />
            </div>

            <div class="col-6">
              <MgInput outlined v-model="modelColaborador.numeroponto" label="Número Ponto">
                <template #append>
                  <q-btn
                    v-if="modelColaborador.codcolaborador && !modelColaborador.numeroponto?.trim()"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="pin"
                    tabindex="-1"
                    @click="modelColaborador.numeroponto = numeroPontoPadrao"
                  >
                    <q-tooltip>Gerar o número padrão ({{ numeroPontoPadrao }})</q-tooltip>
                  </q-btn>
                </template>
              </MgInput>
            </div>
            <div class="col-6">
              <MgInput
                outlined
                v-model="modelColaborador.numerocontabilidade"
                label="Número Contabilidade"
              />
            </div>

            <div v-if="!modelColaborador.rescisao" class="col-12">
              <MgSelectRelogioPonto
                v-model="modelColaborador.relogios"
                multiple
                label="Relógios em que bate ponto"
                hint="Os da unidade entram sozinhos quando ele entra num setor dela"
              />
            </div>

            <div class="col-6">
              <MgInputValor
                v-model="modelColaborador.valordiaria"
                label="Valor da diária avulsa"
                prefix="R$"
                :decimals="2"
                hint="A diária que ele recebe quando trabalha na folga"
              />
            </div>
            <div class="col-6">
              <q-toggle v-model="modelColaborador.bateponto" label="Bate ponto no relógio" />
              <div class="text-caption text-grey-7">
                Desligado, a folga não se confirma pelas batidas
              </div>
            </div>
            <div class="col-6">
              <q-toggle
                v-model="modelColaborador.bancohoras"
                label="Tem acordo de banco de horas"
              />
              <div class="text-caption text-grey-7">
                O acordo individual assinado, por até 6 meses (convenção)
              </div>
            </div>

            <div class="col-12">
              <MgInput
                outlined
                autogrow
                bordeless
                v-model="modelColaborador.observacoes"
                class="q-pt-md"
                label="Observações"
                type="textarea"
              />
            </div>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" v-close-popup color="grey-8" tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" :loading="salvando" :disable="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <!-- Dialog Visualizar Ficha PDF -->
  <q-dialog v-model="dialogPdfFicha" @hide="fecharPdfFicha">
    <q-card bordered flat style="width: 90vw; height: 90vh; max-width: 90vw">
      <q-item-label header class="text-h6 row items-center no-wrap">
        Ficha do Colaborador
        <q-space />
        <q-btn
          flat
          round
          dense
          icon="upload"
          size="sm"
          color="grey-7"
          @click="uploadFichaParaDrive"
          :loading="uploadingFicha"
        >
          <q-tooltip>Upload para Google Drive</q-tooltip>
        </q-btn>
        <q-btn flat round dense icon="close" size="sm" color="grey-7" v-close-popup />
      </q-item-label>
      <q-card-section class="q-pt-none" style="height: calc(90vh - 70px)">
        <div
          v-if="pdfUrl"
          class="rounded-borders"
          style="width: 100%; height: 100%; overflow: hidden"
        >
          <iframe :src="pdfUrl" style="width: 100%; height: 100%; border: none"></iframe>
        </div>
      </q-card-section>
    </q-card>
  </q-dialog>
</template>

<style scoped></style>
