<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute } from 'vue-router'
import { api } from 'src/services/api'
import { pessoaStore } from 'stores/pessoa'
import { useAuthStore } from 'src/stores'
import { linkMaps, formataCep, removerAcentos, formataTimestamp } from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import SelectCidade from '@components/MgSelectCidade.vue'
import MgInputFormatado from '@components/MgInputFormatado.vue'

const $q = useQuasar()
const route = useRoute()
const sPessoa = pessoaStore()
const user = useAuthStore()

const filtroEndereco = ref('ativos')
const enderecosFiltrados = computed(() => {
  const lista = sPessoa.item?.PessoaEnderecoS || []
  if (filtroEndereco.value === 'ativos') return lista.filter((x) => !x.inativo)
  return lista
})

const dialogEndereco = ref(false)
const enderecoNovo = ref(false)
const buscandoCep = ref(false)
const numeroRef = ref(null)
const enderecoRef = ref(null)
const modelEndereco = ref({
  endereco: '',
  numero: '',
  cep: '',
  complemento: '',
  bairro: '',
  codcidade: '',
  entrega: true,
  cobranca: true,
})

const modalNovoEndereco = async () => {
  dialogEndereco.value = true
  const cobranca = sPessoa.item.PessoaEnderecoS.filter((end) => end.cobranca == true).length == 0
  const entrega = sPessoa.item.PessoaEnderecoS.filter((end) => end.entrega == true).length == 0
  const nfe = sPessoa.item.PessoaEnderecoS.filter((end) => end.nfe == true).length == 0
  modelEndereco.value = {
    cobranca: cobranca,
    entrega: entrega,
    nfe: nfe,
  }
  enderecoNovo.value = true
}

const novoEndereco = async () => {
  if (modelEndereco.value.endereco !== '') {
    modelEndereco.value.codpessoa = route.params.id
    try {
      const { data } = await sPessoa.enderecoNovo(route.params.id, modelEndereco.value)
      if (data) {
        dialogEndereco.value = false
        enderecoNovo.value = false
        $q.notify({
          color: 'green-5',
          textColor: 'white',
          icon: 'done',
          message: 'Endereço criado.',
        })
      }
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response.data.message,
      })
    }
  } else {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: 'Campo endereço é obrigatório',
    })
  }
}

const excluirEndereco = async (codpessoaendereco) => {
  $q.dialog({
    title: 'Excluir Endereço',
    message: 'Tem certeza que deseja excluir esse endereço?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sPessoa.enderecoExcluir(route.params.id, codpessoaendereco)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Endereço excluido',
      })
      sPessoa.get(route.params.id)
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

const editarEndereco = (
  codpessoaendereco,
  endereco,
  numero,
  cep,
  complemento,
  bairro,
  codcidade,
  cobranca,
  nfe,
  entrega,
  apelido,
) => {
  dialogEndereco.value = true
  enderecoNovo.value = false
  modelEndereco.value = {
    codpessoaendereco: codpessoaendereco,
    endereco: endereco,
    numero: numero,
    cep: cep,
    complemento: complemento,
    bairro: bairro,
    codcidade: codcidade,
    cobranca: cobranca,
    nfe: nfe,
    entrega: entrega,
    apelido: apelido,
  }
}

const submit = () => {
  enderecoNovo.value ? novoEndereco() : salvarEndereco()
}

const salvarEndereco = async () => {
  try {
    const data = await sPessoa.enderecoSalvar(
      route.params.id,
      modelEndereco.value.codpessoaendereco,
      modelEndereco.value,
    )
    if (data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Endereco alterado',
      })
      dialogEndereco.value = false
      sPessoa.get(route.params.id)
    } else {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: 'Erro ao alterar endereco',
      })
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

const normaliza = (s) => removerAcentos((s || '').toLowerCase())

// O param TEM que se chamar `busca`: com qualquer outro nome o backend ignora em silencio e
// devolve as 20 primeiras cidades em ordem alfabetica -- era assim que todo CEP gravava
// "Abadia de Goias / GO". Por isso casamos o label ("cidade / sigla") em vez de pegar [0],
// e sem match exato devolvemos null: campo vazio e melhor que cidade errada no banco.
const resolveCodcidade = async (localidade, uf) => {
  if (!localidade || !uf) return null
  const { data } = await api.get('v1/select/cidade', {
    params: { busca: `${localidade} ${uf}`, page: 1 },
  })
  const alvo = normaliza(`${localidade} / ${uf}`)
  return (Array.isArray(data) ? data : []).find((c) => normaliza(c.label) === alvo)?.value ?? null
}

const buscaCep = async () => {
  buscandoCep.value = true
  if (modelEndereco.value.cep.length == 8) {
    const { data } = await api.get('https://viacep.com.br/ws/' + modelEndereco.value.cep + '/json/')
    if (data.logradouro) {
      modelEndereco.value.endereco = data.logradouro
      modelEndereco.value.bairro = data.bairro
      modelEndereco.value.codcidade = await resolveCodcidade(data.localidade, data.uf)
    }
    buscandoCep.value = false
    setTimeout(() => {
      if (data.logradouro) {
        numeroRef.value?.focus()
      } else {
        enderecoRef.value?.$el?.querySelector('input')?.focus()
      }
    }, 500)
  }
}

const inativar = async (codpessoaendereco) => {
  try {
    const ret = await sPessoa.enderecoInativar(route.params.id, codpessoaendereco)
    if (ret.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Inativado!',
      })
    } else {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: 'Erro ao inativar',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.message,
    })
  }
}

const ativar = async (codpessoaendereco) => {
  try {
    const ret = await sPessoa.enderecoAtivar(route.params.id, codpessoaendereco)
    if (ret.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Ativado!',
      })
    } else {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: 'Erro ao ativar',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.message,
    })
  }
}

const cima = async (codpessoa, codpessoaendereco) => {
  try {
    await sPessoa.enderecoParaCima(codpessoa, codpessoaendereco)
    $q.notify({
      color: 'green-4',
      textColor: 'white',
      icon: 'done',
      message: 'Movido para cima',
    })
    sPessoa.get(codpessoa)
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.message,
    })
    sPessoa.get(codpessoa)
  }
}

const baixo = async (codpessoa, codpessoaendereco) => {
  try {
    await sPessoa.enderecoParaBaixo(codpessoa, codpessoaendereco)
    $q.notify({
      color: 'green-4',
      textColor: 'white',
      icon: 'done',
      message: 'Movido para baixo',
    })
    sPessoa.get(codpessoa)
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.message,
    })
    sPessoa.get(codpessoa)
  }
}
</script>

<template>
  <!-- DIALOG NOVO/EDITAR ENDEREÇO -->
  <q-dialog v-model="dialogEndereco">
    <q-card bordered flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-item-label header class="text-h6">
        <template v-if="enderecoNovo"> Novo Endereço </template>
        <template v-else> Editar Endereço </template>
      </q-item-label>

      <q-form class="col column no-wrap" @submit="submit()">
        <q-separator inset />

        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-xs-12 col-sm-3">
              <MgInput
                outlined
                autofocus
                v-model="modelEndereco.cep"
                label="CEP"
                mask="#####-###"
                @change="buscaCep()"
                unmasked-value
                reactive-rules
                :rules="[(val) => (val && val.length > 7) || 'CEP inválido']"
                required
              />
            </div>

            <div class="col-xs-9 col-sm-7">
              <MgInputFormatado
                ref="enderecoRef"
                outlined
                v-model="modelEndereco.endereco"
                label="Endereço"
                :rules="[
                  (val) => (val && val.length >= 5) || 'Endereço deve ter no mínimo 5 caracteres',
                  (val) =>
                    (val && val.length <= 60) || 'Endereço não pode ter mais que 60 caracteres',
                ]"
                required
                :disable="buscandoCep"
                maxlength="60"
              />
            </div>
            <div class="col-xs-3 col-sm-2">
              <MgInput
                ref="numeroRef"
                outlined
                v-model="modelEndereco.numero"
                label="Numero"
                :rules="[
                  (val) => (val && val.length >= 0) || 'Número deve ser preenchido',
                  (val) =>
                    (val && val.length <= 10) || 'Número não pode ter mais que 10 caracteres',
                ]"
                required
                :disable="buscandoCep"
                maxlength="10"
              />
            </div>
            <div class="col-xs-12 col-sm-6">
              <MgInputFormatado
                outlined
                v-model="modelEndereco.bairro"
                label="Bairro"
                :rules="[
                  (val) => (val && val.length >= 2) || 'Bairro deve ter no mínimo 2 caracteres',
                  (val) =>
                    (val && val.length <= 60) || 'Bairro não pode ter mais que 50 caracteres',
                ]"
                required
                :disable="buscandoCep"
                maxlength="50"
              />
            </div>
            <div class="col-xs-12 col-sm-6">
              <MgInputFormatado
                outlined
                v-model="modelEndereco.complemento"
                label="Complemento"
                :disable="buscandoCep"
                :rules="[
                  (val) =>
                    !val || val.length <= 50 || 'Complemento não pode ter mais que 60 caracteres',
                ]"
                maxlength="50"
              />
            </div>
            <div class="col-xs-12 col-sm-6">
              <select-cidade v-model="modelEndereco.codcidade" :disable="buscandoCep" clearable />
            </div>
            <div class="col-xs-12 col-sm-6">
              <MgInputFormatado outlined v-model="modelEndereco.apelido" label="Apelido" />
            </div>
            <div class="col-12">
              <q-toggle v-model="modelEndereco.cobranca" label="Cobrança" />
              <q-toggle v-model="modelEndereco.entrega" label="Entrega" />
              <q-toggle v-model="modelEndereco.nfe" label="Endereço Fiscal" />
            </div>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" v-close-popup color="grey-8" tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <q-card bordered flat>
    <q-item-label header class="row items-center no-wrap">
      Endereços
      <q-space />
      <q-btn
        flat
        dense
        round
        size="sm"
        :color="filtroEndereco === 'todos' ? 'primary' : 'grey-7'"
        :icon="filtroEndereco === 'todos' ? 'visibility' : 'visibility_off'"
        @click="filtroEndereco = filtroEndereco === 'todos' ? 'ativos' : 'todos'"
      >
        <q-tooltip>{{
          filtroEndereco === 'todos' ? 'Mostrar só os ativos' : 'Mostrar inativos'
        }}</q-tooltip>
      </q-btn>
      <q-btn
        flat
        round
        dense
        icon="add"
        size="sm"
        color="primary"
        v-if="user.temPermissao('Publico')"
        @click="modalNovoEndereco()"
      />
    </q-item-label>

    <q-list separator v-if="enderecosFiltrados.length > 0">
      <template v-for="(element, i) in enderecosFiltrados" v-bind:key="element.codpessoaendereco">
        <q-item class="q-my-sm">
          <!-- BOTAO MAPA -->
          <q-item-section avatar>
            <q-btn
              dense
              round
              icon="place"
              color="red"
              flat
              :href="linkMaps(element.cidade, element.endereco, element.numero, element.cep)"
              target="_blank"
            />
          </q-item-section>

          <q-item-section>
            <!-- ENDERECO -->
            <q-item-label :class="element.inativo ? 'text-strike' : null">
              {{ element.endereco }}, {{ element.numero }}, {{ element.bairro }},
              <template v-if="element.complemento"> {{ element.complemento }}, </template>
              {{ element.cidade }}/{{ element.uf }},
              {{ formataCep(element.cep) }}
              <q-icon v-if="element.cobranca" color="green" name="paid" class="q-ml-xs">
                <q-tooltip>Cobrança</q-tooltip>
              </q-icon>
              <q-icon v-if="element.nfe" color="green" name="description" class="q-ml-xs">
                <q-tooltip>Endereço Fiscal</q-tooltip>
              </q-icon>
              <q-icon v-if="element.entrega" color="green" name="local_shipping" class="q-ml-xs">
                <q-tooltip>Entrega</q-tooltip>
              </q-icon>

              <!-- INFO -->
              <MgInfoCriacao :registro="element" />
            </q-item-label>

            <!-- INATIVO -->
            <q-item-label caption class="text-red-14" v-if="element.inativo">
              Inativo desde: {{ formataTimestamp(element.inativo) }}
            </q-item-label>

            <!-- APELIDO -->
            <q-item-label caption v-if="element.apelido">
              {{ element.apelido }}
            </q-item-label>
          </q-item-section>

          <q-item-section side>
            <!-- BOTOES -->
            <q-item-label caption v-if="user.temPermissao('Publico')">
              <template v-if="sPessoa.item?.PessoaEnderecoS.length > 1">
                <!-- CIMA -->
                <q-btn
                  flat
                  dense
                  round
                  icon="north"
                  size="sm"
                  color="grey-7"
                  @click="cima(element.codpessoa, element.codpessoaendereco)"
                  v-if="i != 0"
                >
                  <q-tooltip>Mover para cima</q-tooltip>
                </q-btn>

                <!-- BAIXO -->
                <q-btn
                  flat
                  dense
                  round
                  icon="south"
                  size="sm"
                  color="grey-7"
                  @click="baixo(element.codpessoa, element.codpessoaendereco)"
                  v-else
                >
                  <q-tooltip>Mover para baixo</q-tooltip>
                </q-btn>
              </template>

              <!-- EDITAR -->
              <q-btn
                flat
                dense
                round
                icon="edit"
                size="sm"
                color="grey-7"
                @click="
                  (editarEndereco(
                    element.codpessoaendereco,
                    element.endereco,
                    element.numero,
                    element.cep,
                    element.complemento,
                    element.bairro,
                    element.codcidade,
                    element.cobranca,
                    element.nfe,
                    element.entrega,
                    element.apelido,
                    element.cidade,
                  ),
                  (enderecoNovo = false))
                "
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>

              <!-- INATIVAR -->
              <q-btn
                v-if="!element.inativo"
                flat
                dense
                round
                icon="pause"
                size="sm"
                color="grey-7"
                @click="inativar(element.codpessoaendereco)"
              >
                <q-tooltip>Inativar</q-tooltip>
              </q-btn>

              <!-- ATIVAR -->
              <q-btn
                v-if="element.inativo"
                flat
                dense
                round
                icon="play_arrow"
                size="sm"
                color="grey-7"
                @click="ativar(element.codpessoaendereco)"
              >
                <q-tooltip>Ativar</q-tooltip>
              </q-btn>

              <!-- EXCLUIR -->
              <q-btn
                flat
                dense
                round
                icon="delete"
                size="sm"
                color="grey-7"
                @click="excluirEndereco(element.codpessoaendereco)"
              >
                <q-tooltip>Excluir</q-tooltip>
              </q-btn>
            </q-item-label>
          </q-item-section>
        </q-item>
      </template>
    </q-list>

    <div v-else class="q-pa-md text-center text-grey">
      Nenhum Endereço cadastrado
      <q-banner rounded inline-actions class="text-white bg-red q-ma-sm">
        Sem informar ao menos um endereço, não será possivel emitir Nota Fiscal.
      </q-banner>
    </div>
  </q-card>
</template>

<style scoped></style>
