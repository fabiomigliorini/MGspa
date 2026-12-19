<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute } from 'vue-router'
import { pessoaStore } from 'stores/pessoa'
import { useAuthStore } from 'src/stores'
import { formataTimestamp } from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'

const $q = useQuasar()
const sPessoa = pessoaStore()
const route = useRoute()
const user = useAuthStore()

// Espelha PessoaCartao::TIPO_DESCRICAO no backend.
const tiposCartao = [
  { value: 'B', label: 'Benefício' },
  { value: 'C', label: 'Corporativo' },
]

const filtroCartao = ref('ativos')
const cartoesFiltrados = computed(() => {
  const lista = sPessoa.item?.PessoaCartaoS || []
  if (filtroCartao.value === 'ativos') return lista.filter((x) => !x.inativo)
  return lista
})

// O titular é a própria pessoa do perfil — colaborador ou filial. Quem diz se
// ela pode ter cartão é o backend (permiteCartao); a filial DO CARTÃO é outra
// coisa, escolhida no select do dialog.
const permiteCartao = computed(() => !!sPessoa.item?.permiteCartao)

// E-mail pessoal do perfil (PessoaEmailS), pulando o genérico nfe@ — pré-preenche
// o cadastro do cartão (editável). Usado p/ ativação do cartão Bee.
const emailPerfil = computed(() => {
  const emails = (sPessoa.item?.PessoaEmailS || []).filter((e) => !e.inativo)
  const pessoal = emails.find((e) => e.email && e.email !== 'nfe@mgpapelaria.com.br')
  return pessoal?.email || emails[0]?.email || sPessoa.item?.email || ''
})

const dialogCartao = ref(false)
const isNovo = ref(true)
const salvando = ref(false)
const codpessoacartao = ref(null)
const modelCartao = ref({})

const abrirNovo = () => {
  isNovo.value = true
  codpessoacartao.value = null
  modelCartao.value = {
    tipo: 'B',
    codfilial: null,
    numero: '',
    validade: '',
    email: emailPerfil.value,
    observacao: '',
  }
  dialogCartao.value = true
}

// O número do cartão NÃO entra no model da edição: é imutável (o back rejeita
// a chave). Número errado se resolve inativando o cartão e cadastrando outro.
const abrirEditar = (cartao) => {
  isNovo.value = false
  codpessoacartao.value = cartao.codpessoacartao
  modelCartao.value = {
    tipo: cartao.tipo,
    codfilial: cartao.codfilial,
    validade:
      String(cartao.validademes).padStart(2, '0') + String(cartao.validadeano).padStart(2, '0'),
    email: cartao.email || emailPerfil.value,
    observacao: cartao.observacao || '',
  }
  dialogCartao.value = true
}

const submit = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    const validade = modelCartao.value.validade || ''
    const payload = {
      tipo: modelCartao.value.tipo,
      codfilial: modelCartao.value.codfilial,
      validademes: Number(validade.slice(0, 2)),
      validadeano: Number(validade.slice(2, 4)),
      email: modelCartao.value.email || null,
      observacao: modelCartao.value.observacao || null,
    }
    // número só existe no cadastro — o PUT nunca leva `numero`.
    if (isNovo.value && modelCartao.value.numero) payload.numero = modelCartao.value.numero

    if (isNovo.value) {
      await sPessoa.cartaoNovo(route.params.id, payload)
    } else {
      await sPessoa.cartaoSalvar(route.params.id, codpessoacartao.value, payload)
    }
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: isNovo.value ? 'Cartão cadastrado!' : 'Cartão alterado!',
    })
    dialogCartao.value = false
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || 'Erro ao salvar cartão',
    })
  } finally {
    salvando.value = false
  }
}

const inativar = async (cod) => {
  try {
    await sPessoa.cartaoInativar(cod, route.params.id)
    $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Inativado!' })
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || 'Erro ao inativar',
    })
  }
}

const ativar = async (cod) => {
  try {
    await sPessoa.cartaoAtivar(cod, route.params.id)
    $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Ativado!' })
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || 'Erro ao ativar',
    })
  }
}
</script>

<template>
  <!-- Dialog novo/editar cartão -->
  <q-dialog v-model="dialogCartao">
    <q-card flat class="column no-wrap" style="width: 460px; max-width: 90vw">
      <q-item-label header class="text-h6">
        <template v-if="isNovo">Novo Cartão</template>
        <template v-else>Editar Cartão</template>
      </q-item-label>

      <q-form class="col column no-wrap" @submit.prevent="submit">
        <q-separator inset />

        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <q-select
                outlined
                :autofocus="!isNovo"
                v-model="modelCartao.tipo"
                :options="tiposCartao"
                map-options
                emit-value
                label="Tipo"
                :rules="[(v) => !!v || 'Selecione o tipo']"
              />
            </div>

            <!-- De qual filial/empresa é o cartão. Não precisa ser a do vínculo
                 da pessoa: é escolha livre do RH, obrigatória nos dois tipos. -->
            <div class="col-12">
              <!-- Na edição carrega também as inativas: se a filial do cartão
                   tiver sido inativada depois, sem isso o select não acharia a
                   opção e mostraria o código cru no lugar do nome. -->
              <MgSelectFilial
                outlined
                v-model="modelCartao.codfilial"
                :inativos="!isNovo"
                :rules="[(v) => !!v || 'Selecione a filial']"
              />
            </div>

            <!-- Número só no cadastro: é imutável, não se edita nunca. -->
            <div class="col-12" v-if="isNovo">
              <MgInput
                outlined
                autofocus
                v-model="modelCartao.numero"
                label="Número do cartão"
                mask="#### #### #### ####"
                unmasked-value
                :rules="[(v) => !!v && v.length >= 13]"
              />
            </div>

            <div class="col-4">
              <MgInput
                outlined
                v-model="modelCartao.validade"
                label="Validade"
                mask="##/##"
                unmasked-value
                hint="MM/AA"
                :rules="[
                  (v) =>
                    (!!v &&
                      v.length === 4 &&
                      Number(v.slice(0, 2)) >= 1 &&
                      Number(v.slice(0, 2)) <= 12) ||
                    'Validade inválida',
                ]"
              />
            </div>

            <div class="col-8">
              <MgInput
                outlined
                v-model="modelCartao.email"
                label="E-mail"
                type="email"
                :rules="[(v) => !v || /.+@.+\..+/.test(v) || 'E-mail inválido']"
              />
            </div>

            <div class="col-12">
              <MgInput
                outlined
                v-model="modelCartao.observacao"
                label="Observação"
                type="textarea"
                autogrow
              />
            </div>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" :loading="salvando" :disable="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <q-card bordered flat>
    <q-item-label header class="row items-center no-wrap">
      Cartões
      <q-space />
      <q-btn
        flat
        dense
        round
        size="sm"
        :color="filtroCartao === 'todos' ? 'primary' : 'grey-7'"
        :icon="filtroCartao === 'todos' ? 'visibility' : 'visibility_off'"
        @click="filtroCartao = filtroCartao === 'todos' ? 'ativos' : 'todos'"
      >
        <q-tooltip>{{
          filtroCartao === 'todos' ? 'Mostrar só os ativos' : 'Mostrar inativos'
        }}</q-tooltip>
      </q-btn>
      <q-btn
        dense
        flat
        round
        icon="add"
        size="sm"
        color="primary"
        v-if="user.temPermissao('Recursos Humanos')"
        :disable="!permiteCartao"
        @click="abrirNovo"
      >
        <q-tooltip v-if="!permiteCartao">
          Cartão só para colaborador ou filial — cadastre o vínculo primeiro
        </q-tooltip>
      </q-btn>
    </q-item-label>

    <q-list separator v-if="cartoesFiltrados.length > 0">
      <template v-for="element in cartoesFiltrados" v-bind:key="element.codpessoacartao">
        <q-item>
          <q-item-section avatar>
            <q-btn dense round flat icon="credit_card" color="primary" />
          </q-item-section>

          <q-item-section>
            <q-item-label :class="element.inativo ? 'text-strike' : null">
              {{ element.numero }}
              <q-badge
                outline
                :color="element.tipo === 'C' ? 'deep-purple-6' : 'teal-7'"
                :label="element.tipo_descricao"
                class="q-ml-sm"
              />
              <MgInfoCriacao :registro="element" />
            </q-item-label>
            <q-item-label caption> Validade {{ element.validade }} </q-item-label>
            <!-- No corporativo importa saber de qual loja é o cartão. No
                 benefício a filial é só registro (o cartão é da pessoa), e a
                 linha não aparece. -->
            <q-item-label caption v-if="element.tipo === 'C' && element.filial">
              {{ element.filial }}
            </q-item-label>
            <q-item-label caption v-if="element.email">
              {{ element.email }}
            </q-item-label>
            <q-item-label caption v-if="element.observacao">
              {{ element.observacao }}
            </q-item-label>
            <q-item-label caption class="text-red-14" v-if="element.inativo">
              Inativo desde: {{ formataTimestamp(element.inativo) }}
            </q-item-label>
          </q-item-section>

          <q-item-section side v-if="user.temPermissao('Recursos Humanos')">
            <q-item-label caption>
              <!-- EDITAR -->
              <q-btn
                dense
                flat
                round
                size="sm"
                color="grey-7"
                icon="edit"
                @click="abrirEditar(element)"
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>

              <!-- INATIVAR -->
              <q-btn
                dense
                v-if="!element.inativo"
                flat
                round
                size="sm"
                color="grey-7"
                icon="pause"
                @click="inativar(element.codpessoacartao)"
              >
                <q-tooltip>Inativar</q-tooltip>
              </q-btn>

              <!-- ATIVAR -->
              <q-btn
                dense
                v-if="element.inativo"
                flat
                round
                size="sm"
                color="grey-7"
                icon="play_arrow"
                @click="ativar(element.codpessoacartao)"
              >
                <q-tooltip>Ativar</q-tooltip>
              </q-btn>
            </q-item-label>
          </q-item-section>
        </q-item>
      </template>
    </q-list>
    <div v-else class="q-pa-md text-center text-grey">Nenhum cartão cadastrado</div>
  </q-card>
</template>
