<script setup>
import { storeToRefs } from 'pinia'
import { useRouter } from 'vue-router'
import MgInput from '@components/MgInput.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgSelectImpressora from '@components/MgSelectImpressora.vue'
import { useEstoqueLocalStore } from 'src/stores/estoqueLocalStore'

// Formulário único do local de estoque: o Index abre para criar, o Detalhe para editar.
const router = useRouter()
const sLocal = useEstoqueLocalStore()
const { form, dialog, salvando, isNovo } = storeToRefs(sLocal)

async function salvar() {
  const novo = isNovo.value
  const salvo = await sLocal.salvar()
  if (salvo && novo)
    router.push({ name: 'estoque-local-detalhe', params: { id: salvo.codestoquelocal } })
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          <template v-if="isNovo">Novo local de estoque</template>
          <template v-else>Editar local de estoque</template>
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12 col-sm-8">
              <MgInput
                v-model="form.estoquelocal"
                label="Local"
                maxlength="50"
                autofocus
                :rules="[(v) => !!v || 'Informe o nome do local']"
              />
            </div>
            <div class="col-12 col-sm-4">
              <MgInput
                v-model="form.sigla"
                label="Sigla"
                maxlength="3"
                :rules="[(v) => !!v || 'Informe a sigla']"
              />
            </div>
            <div class="col-12">
              <MgSelectFilial
                v-model="form.codfilial"
                :rules="[(v) => !!v || 'Informe a filial']"
              />
            </div>
            <div class="col-12">
              <MgSelectImpressora
                v-model="form.codimpressora"
                tipo="T,A"
                label="Impressora da via de separação"
                hint="Onde sai sozinha a via de separação das requisições que este local recebe"
                clearable
              />
            </div>
            <div class="col-12 col-sm-6">
              <q-toggle v-model="form.controlaestoque" label="Controla estoque" />
            </div>
            <div class="col-12 col-sm-6">
              <q-toggle v-model="form.deposito" label="Depósito" />
            </div>
            <div class="col-12 col-sm-6">
              <q-toggle v-model="form.defeito" label="Defeito">
                <q-tooltip>
                  Guarda a mercadoria com defeito, à espera de substituição. Fica fora da requisição
                  entre lojas
                </q-tooltip>
              </q-toggle>
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
          <q-btn flat label="Salvar" color="primary" type="submit" :loading="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
