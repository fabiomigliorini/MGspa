<script setup>
import { onMounted, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import { formataData } from '@components/formatters'
import { lerDataBr } from '@components/utils/datas'
import { pontoStore } from 'stores/ponto'

// Gestações da colaboradora (TASK-312). Até 5 meses depois do parto (convenção) a
// hora no banco vira aviso no ponto; quem decide é o RH (TASK-336). Na perda até a 23ª semana conta como aborto
// (2 semanas); dali em diante, como parto. Pode ter várias.

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const $q = useQuasar()
const sPonto = pontoStore()

const gestacoes = ref([])
const dialog = ref(false)
const model = ref({})

const carregar = async () => {
  gestacoes.value = (await sPonto.gestacoes(props.codcolaborador)) || []
}

const novo = () => {
  model.value = {
    codgestacao: null,
    inicio: null,
    previsaoparto: null,
    parto: null,
    perda: null,
    semanasperda: null,
    observacoes: null,
  }
  dialog.value = true
}

const editar = (g) => {
  model.value = {
    codgestacao: g.codgestacao,
    inicio: g.inicio?.substring(0, 10),
    previsaoparto: g.previsaoparto?.substring(0, 10) || null,
    parto: g.parto?.substring(0, 10) || null,
    perda: g.perda?.substring(0, 10) || null,
    semanasperda: g.semanasperda,
    observacoes: g.observacoes,
  }
  dialog.value = true
}

const salvar = async () => {
  const m = model.value
  const ret = await sPonto.salvarGestacao(m.codgestacao, {
    codcolaborador: props.codcolaborador,
    inicio: m.inicio,
    previsaoparto: m.previsaoparto,
    parto: m.parto,
    perda: m.perda,
    semanasperda: m.perda ? m.semanasperda : null,
    observacoes: m.observacoes,
  })
  if (ret) {
    dialog.value = false
    carregar()
  }
}

const excluir = (g) => {
  $q.dialog({
    title: 'Excluir gestação',
    message: `Excluir a gestação de ${formataData(g.inicio)}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sPonto.excluirGestacao(g.codgestacao)) carregar()
  })
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const depoisDoInicio = (v) => {
  const d = lerDataBr(v)
  if (!d || !model.value.inicio) return true
  return d >= model.value.inicio || 'Vem antes do início da gestação'
}
const partoOuPerda = () => !(model.value.parto && model.value.perda) || 'Ou parto, ou perda'
const semanasObrigatorias = (v) => !model.value.perda || !!v || 'Com quantas semanas?'

// O que aconteceu e até quando o ponto avisa se for hora ao banco (o RH decide)
const textoSituacao = (g) => {
  if (g.parto) return `Parto em ${formataData(g.parto)}`
  if (g.perda) return `Perda em ${formataData(g.perda)}, com ${g.semanasperda} semanas`
  if (g.previsaoparto) return `Gestante · parto previsto para ${formataData(g.previsaoparto)}`
  return 'Gestante'
}

const textoBanco = (g) =>
  g.sembancoate
    ? `Aviso no banco de horas até ${formataData(g.sembancoate)}`
    : 'Aviso no banco de horas'

onMounted(carregar)
watch(() => props.codcolaborador, carregar)
</script>

<template>
  <q-item-label header class="row items-center no-wrap">
    Gestações
    <q-space />
    <q-btn flat dense round size="sm" color="primary" icon="add" @click="novo()">
      <q-tooltip>Nova gestação</q-tooltip>
    </q-btn>
  </q-item-label>

  <q-list v-if="gestacoes.length">
    <q-item v-for="g in gestacoes" :key="g.codgestacao">
      <q-item-section avatar>
        <q-icon name="pregnant_woman" color="grey-6" />
      </q-item-section>
      <q-item-section>
        <q-item-label>Desde {{ formataData(g.inicio) }}</q-item-label>
        <q-item-label caption>{{ textoSituacao(g) }}</q-item-label>
        <q-item-label caption>{{ textoBanco(g) }}</q-item-label>
        <q-item-label v-if="g.observacoes" caption>{{ g.observacoes }}</q-item-label>
      </q-item-section>
      <q-item-section side>
        <div class="row no-wrap">
          <q-btn flat dense round size="sm" color="grey-7" icon="edit" @click="editar(g)">
            <q-tooltip>Alterar</q-tooltip>
          </q-btn>
          <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluir(g)">
            <q-tooltip>Excluir</q-tooltip>
          </q-btn>
        </div>
      </q-item-section>
    </q-item>
  </q-list>
  <div v-else class="q-px-md q-pb-sm text-caption text-grey-6">Nenhuma gestação</div>

  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ model.codgestacao ? 'Alterar gestação' : 'Nova gestação' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-6">
              <MgInputData
                v-model="model.inicio"
                type="date"
                label="Início"
                hint="A data da confirmação"
                autofocus
                :rules="[obrigatorio]"
              />
            </div>
            <div class="col-6">
              <MgInputData
                v-model="model.previsaoparto"
                type="date"
                label="Previsão do parto"
                :rules="[depoisDoInicio]"
              />
            </div>
            <div class="col-12">
              <MgInputData
                v-model="model.parto"
                type="date"
                label="Parto"
                :rules="[depoisDoInicio, partoOuPerda]"
              />
            </div>
            <div class="col-6">
              <MgInputData
                v-model="model.perda"
                type="date"
                label="Perda"
                :rules="[depoisDoInicio, partoOuPerda]"
              />
            </div>
            <div class="col-6">
              <MgInputValor
                v-model="model.semanasperda"
                label="Semanas na perda"
                :decimals="0"
                :min="1"
                :max="45"
                :readonly="!model.perda"
                :rules="[semanasObrigatorias]"
              />
            </div>
            <div class="col-12">
              <MgInput v-model="model.observacoes" label="Observações" type="textarea" autogrow />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
