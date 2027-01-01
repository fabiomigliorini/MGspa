<script setup>
import { ref, computed, watch } from 'vue'
import { dispositivoStore } from 'stores/dispositivo'
import { FUNCOES, funcoesDispositivo } from 'src/utils/dispositivo'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectSetor from '@components/MgSelectSetor.vue'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import MgSelectEstoqueLocal from '@components/MgSelectEstoqueLocal.vue'
import MgSelectNaturezaOperacao from '@components/MgSelectNaturezaOperacao.vue'
import MgSelectImpressora from '@components/MgSelectImpressora.vue'
import MgSelectMaquineta from '@components/MgSelectMaquineta.vue'

// Editar o dispositivo (TASK-46): um formulário só, numa tela, agrupado por contexto — o
// dispositivo (apelido, observações, funções, setor, impressora), os negócios (local de estoque,
// natureza), o pagamento (gaveta de dinheiro, maquineta e PIX pré-selecionados) e o
// monitoramento. A filial não aparece: é a do local de estoque.
// Cada função mostra só o que usa (TASK-400); o que some continua gravado, e volta se a função
// voltar.
// Administrador ou Gerente da filial alteram tudo, menos as funções, que são só do
// Administrador; no próprio dispositivo o usuário altera só os padrões
// dos negócios (local de estoque da mesma filial, natureza, impressora, maquineta e PIX), o resto
// fica desabilitado. O servidor recusa o que ele não pode.
const props = defineProps({
  modelValue: Boolean,
  pdv: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue'])

const sDispositivo = dispositivoStore()

const model = ref({})
// a filial do local de estoque: filtra a gaveta e as maquinetas
const codfilial = ref(null)
// filial da gaveta escolhida: de outra filial, avisa (TASK-292)
const gavetaFilial = ref(null)

const cadastro = computed(() => !!sDispositivo.pode.cadastro)
// marcar as funções: só o Administrador (TASK-400)
const administrador = computed(() => !!sDispositivo.pode.ativar)

const tem = (funcao) => !!model.value.funcoes?.includes(funcao)
const vende = computed(() => tem('pdv'))
const fazNegocio = computed(() => vende.value || tem('quiosque'))
// o POS imprime a senha nele mesmo
const usaImpressora = computed(() => fazNegocio.value || tem('totem'))
const obrigatorio = (val) => !!val || 'Obrigatório'

watch(
  () => props.modelValue,
  (aberto) => {
    if (!aberto) return
    codfilial.value = props.pdv.codfilial
    gavetaFilial.value = props.pdv.codportador
      ? { codfilial: props.pdv.portadorcodfilial, filial: props.pdv.portadorfilial }
      : null
    model.value = {
      coddispositivo: props.pdv.coddispositivo,
      apelido: props.pdv.apelido,
      codestoquelocal: props.pdv.codestoquelocal,
      codsetor: props.pdv.codsetor,
      codnaturezaoperacao: props.pdv.codnaturezaoperacao,
      codimpressora: props.pdv.codimpressora,
      codportador: props.pdv.codportador,
      codmaquineta: props.pdv.codmaquineta,
      codportadorpix: props.pdv.codportadorpix,
      monitoramento: props.pdv.monitoramento,
      minutosesquecido: props.pdv.minutosesquecido,
      observacoes: props.pdv.observacoes,
      funcoes: funcoesDispositivo(props.pdv).map((f) => f.value),
    }
  },
)

// local de estoque de outra filial muda a filial: a maquineta de antes deixa de valer. A gaveta
// fica: pode ser de outra filial (TASK-292, o xerox na FDF usa a gaveta do caixa da loja)
function trocarEstoque(estoque) {
  if (!estoque || Number(estoque.codfilial) === Number(codfilial.value)) return
  codfilial.value = estoque.codfilial
  model.value.codmaquineta = null
}

// gaveta de outra filial e' permitida, com aviso (TASK-292)
function escolherGaveta(op) {
  gavetaFilial.value = op ? { codfilial: op.codfilial, filial: op.filial } : null
}
const avisoGaveta = computed(() => {
  if (!model.value.codportador || !gavetaFilial.value || !codfilial.value) return null
  if (Number(gavetaFilial.value.codfilial) === Number(codfilial.value)) return null
  return `A gaveta é da filial ${gavetaFilial.value.filial}: o dinheiro deste dispositivo entra no caixa de outra filial.`
})

async function salvar() {
  const { funcoes, ...dados } = model.value
  FUNCOES.forEach((f) => (dados[f.value] = funcoes.includes(f.value)))
  if (await sDispositivo.salvar(dados)) {
    emit('update:modelValue', false)
  }
}
</script>

<template>
  <q-dialog :model-value="modelValue" @update:model-value="emit('update:modelValue', $event)">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar">
        <q-item-label header class="text-h6">Editar dispositivo</q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12 text-subtitle2 text-grey-8">Dispositivo</div>
            <div class="col-12 col-sm-6">
              <MgInput
                v-model="model.apelido"
                label="Apelido"
                maxlength="100"
                :autofocus="cadastro"
                :disable="!cadastro"
              />
            </div>
            <div class="col-12 col-sm-6">
              <MgInput
                v-model="model.observacoes"
                label="Observações"
                type="textarea"
                autogrow
                :disable="!cadastro"
              />
            </div>
            <div v-if="administrador" class="col-12">
              <MgSelect
                v-model="model.funcoes"
                label="Funções"
                :options="FUNCOES"
                multiple
                use-chips
                emit-value
                map-options
              />
            </div>
            <div class="col-12 col-sm-6">
              <MgSelectSetor
                v-model="model.codsetor"
                :rules="cadastro ? [obrigatorio] : []"
                hide-bottom-space
                :disable="!cadastro"
              />
            </div>
            <div v-if="usaImpressora" class="col-12 col-sm-6">
              <MgSelectImpressora v-model="model.codimpressora" clearable />
            </div>

            <div v-if="fazNegocio" class="col-12 text-subtitle2 text-grey-8">Negócios</div>
            <div v-if="fazNegocio" class="col-12 col-sm-6">
              <MgSelectEstoqueLocal
                v-model="model.codestoquelocal"
                :codfilial="cadastro ? null : pdv.codfilial"
                :autofocus="!cadastro"
                :rules="[obrigatorio]"
                hide-bottom-space
                @select="trocarEstoque"
              />
            </div>
            <div v-if="fazNegocio" class="col-12 col-sm-6">
              <MgSelectNaturezaOperacao
                v-model="model.codnaturezaoperacao"
                :rules="[obrigatorio]"
                hide-bottom-space
              />
            </div>

            <div v-if="vende" class="col-12 text-subtitle2 text-grey-8">Pagamento</div>
            <div v-if="vende" class="col-12">
              <MgSelectPortador
                v-model="model.codportador"
                label="Portador da gaveta de dinheiro"
                :tipos="['E']"
                agrupar
                :codfilial="codfilial"
                clearable
                :disable="!cadastro"
                :hint="avisoGaveta"
                @select="escolherGaveta"
              >
                <template #prepend><q-icon name="mdi-cash" color="green-8" /></template>
              </MgSelectPortador>
            </div>
            <div v-if="vende" class="col-12 col-sm-6">
              <MgSelectMaquineta
                v-model="model.codmaquineta"
                label="Maquineta padrão"
                :codfilial="codfilial"
                integradas
                clearable
              />
            </div>
            <div v-if="vende" class="col-12 col-sm-6">
              <MgSelectPortador v-model="model.codportadorpix" label="PIX padrão" pix clearable />
            </div>

            <!-- livro de ocorrências (TASK-205): sem data, o dispositivo não é monitorado -->
            <div v-if="vende" class="col-12 text-subtitle2 text-grey-8">Monitoramento</div>
            <div v-if="vende" class="col-12 col-sm-6">
              <MgInputData
                v-model="model.monitoramento"
                label="Monitorar a partir de"
                hint="Vazio = não monitora"
                :disable="!cadastro"
              />
            </div>
            <div v-if="vende" class="col-12 col-sm-6">
              <MgInputValor
                v-model="model.minutosesquecido"
                label="Minutos até o negócio esquecido"
                :decimals="0"
                :min="10"
                :rules="[(val) => !val || val >= 10 || 'Mínimo de 10 minutos']"
                hide-bottom-space
                :disable="!cadastro"
              />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            color="primary"
            :loading="sDispositivo.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
