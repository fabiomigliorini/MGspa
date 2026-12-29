<script setup>
// Cadastro do portador (doc-4): o mesmo form para criar (FAB do painel) e editar (cabeçalho do
// portador). Financeiro e Admin.
import { storeToRefs } from 'pinia'
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelectBanco from '@components/MgSelectBanco.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import { usePortadorStore } from 'src/stores/portadorStore'
import { PORTADOR_TIPO_OPTIONS } from 'src/constants/portadorTipo'

const RECEBE_PIX_NOTA_OPTIONS = [
  { label: 'Não recebe', value: false },
  { label: 'Recebe o PIX das notas desta empresa', value: true },
]

const store = usePortadorStore()
const { form, dialog, salvando, isNovo } = storeToRefs(store)
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="store.salvar()">
        <q-item-label header class="text-h6">
          {{ isNovo ? 'Novo portador' : 'Editar portador' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12 col-sm-8">
              <MgInput
                v-model="form.portador"
                label="Portador"
                maxlength="50"
                autofocus
                :rules="[(v) => !!v || 'Obrigatório']"
              />
            </div>
            <div class="col-12 col-sm-4">
              <MgSelect
                v-model="form.tipo"
                :options="PORTADOR_TIPO_OPTIONS"
                emit-value
                map-options
                label="Tipo"
                lazy-rules
                :rules="[(v) => !!v || 'Obrigatório']"
              />
            </div>
            <!-- investimento e cartão de crédito ficam presos à conta corrente (TASK-301); o
                 investimento não repete banco, conta, Pix nem boleto: são os da conta -->
            <div v-if="form.tipo === 'I' || form.tipo === 'C'" class="col-12">
              <MgSelectPortador
                v-model="form.codportadorvinculado"
                :tipos="['B']"
                :excluir="form.codportador ? [form.codportador] : null"
                :clearable="form.tipo === 'C'"
                label="Conta corrente vinculada"
                :rules="form.tipo === 'I' ? [(v) => !!v || 'Obrigatório'] : []"
              />
            </div>
            <!-- espécie não tem banco, conta, Pix nem boleto -->
            <div v-if="form.tipo !== 'E' && form.tipo !== 'I'" class="col-12 col-sm-6">
              <MgSelectBanco v-model="form.codbanco" outlined clearable label="Banco" />
            </div>
            <div class="col-12 col-sm-6">
              <MgSelectFilial v-model="form.codfilial" outlined clearable label="Filial" />
            </div>
            <template v-if="form.tipo !== 'E' && form.tipo !== 'I'">
              <div class="col-4">
                <MgInputValor
                  v-model="form.agencia"
                  :decimals="0"
                  :grouping="false"
                  label="Agência"
                />
              </div>
              <div class="col-2">
                <MgInputValor
                  v-model="form.agenciadigito"
                  :decimals="0"
                  :grouping="false"
                  label="Dígito"
                />
              </div>
              <div class="col-4">
                <MgInputValor v-model="form.conta" :decimals="0" :grouping="false" label="Conta" />
              </div>
              <div class="col-2">
                <MgInputValor
                  v-model="form.contadigito"
                  :decimals="0"
                  :grouping="false"
                  label="Dígito"
                />
              </div>
              <div class="col-12">
                <MgInput v-model="form.pixdict" label="Chave Pix" maxlength="77" />
              </div>
              <!-- a conta da empresa que vai no QR PIX das NF-e e NFS-e a prazo (TASK-389) -->
              <div class="col-12">
                <q-item-label caption>PIX das notas a prazo</q-item-label>
                <q-option-group
                  v-model="form.recebepixnota"
                  type="radio"
                  inline
                  :options="RECEBE_PIX_NOTA_OPTIONS"
                />
              </div>
            </template>
            <div v-if="form.tipo === 'E'" class="col-12 col-sm-6">
              <MgInputValor
                v-model="form.tolerancia"
                label="Tolerância da contagem"
                :min="0"
                hint="Diferença que ainda fecha o período"
              />
            </div>
            <div v-if="form.tipo !== 'E' && form.tipo !== 'I'" class="col-12">
              <q-checkbox v-model="form.emiteboleto" label="Emite Boleto" />
            </div>
            <template v-if="form.tipo !== 'E' && form.tipo !== 'I' && form.emiteboleto">
              <div class="col-6 col-sm-4">
                <MgInputValor
                  v-model="form.convenio"
                  :decimals="0"
                  :grouping="false"
                  label="Convênio"
                />
              </div>
              <div class="col-6 col-sm-4">
                <MgInputValor
                  v-model="form.carteira"
                  :decimals="0"
                  :grouping="false"
                  label="Carteira"
                />
              </div>
              <div class="col-6 col-sm-4">
                <MgInputValor
                  v-model="form.carteiravariacao"
                  :decimals="0"
                  :grouping="false"
                  label="Variação"
                />
              </div>
            </template>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" color="primary" type="submit" :loading="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
