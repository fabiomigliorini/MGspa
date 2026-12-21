<script setup>
import { ref, computed, onMounted } from 'vue'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgSelect from '@components/MgSelect.vue'
import { documentoStore } from 'src/stores/documento'

// Integrações dos documentos (TASK-337, doc-11): o modelo que cada tela do sistema usa para
// emitir o documento dela: o termo de adesão, na tela da pessoa, e o acordo 5x2, no card do
// colaborador e na tela do acordo.

const sDocumento = documentoStore()
const { integracoes, modelos, salvando } = storeToRefs(sDocumento)

// o modelo escolhido em cada integração, até salvar
const form = ref({})

const alteradas = computed(() =>
  integracoes.value.filter((i) => form.value[i.integracao] !== i.coddocumentomodelo),
)

// a integração assinada à mão só aceita modelo à mão: o outro aparece desabilitado
const indisponivel = (i, m) => i.papel && !m.papel

const salvar = async () => {
  for (const i of alteradas.value) {
    if (!(await sDocumento.salvarIntegracao(i.integracao, form.value[i.integracao]))) return
  }
}

const preencher = () => {
  form.value = Object.fromEntries(
    integracoes.value.map((i) => [i.integracao, i.coddocumentomodelo]),
  )
}

onMounted(async () => {
  await Promise.all([sDocumento.carregarIntegracoes(), sDocumento.carregarModelos()])
  preencher()
})
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Integrações dos documentos</span>
    </template>

    <template #content>
      <q-page>
        <q-form class="q-pa-md" style="max-width: 700px; margin: 0 auto" @submit.prevent="salvar()">
          <div class="text-h5 q-mb-md">Integrações dos documentos</div>

          <q-card v-for="i in integracoes" :key="i.integracao" flat bordered class="q-mb-md">
            <q-item-label header>{{ i.nome }}</q-item-label>
            <q-card-section class="q-pt-none text-caption text-grey-7">
              {{ i.descricao }}
            </q-card-section>
            <q-card-section class="q-pt-none">
              <MgSelect
                v-model="form[i.integracao]"
                :options="modelos"
                option-value="coddocumentomodelo"
                option-label="documentomodelo"
                :option-disable="(m) => indisponivel(i, m)"
                label="Modelo"
                emit-value
                map-options
                :rules="[(v) => !!v || 'Escolha o modelo']"
              >
                <template #option="scope">
                  <q-item v-bind="scope.itemProps">
                    <q-item-section>
                      <q-item-label>{{ scope.opt.documentomodelo }}</q-item-label>
                      <q-item-label v-if="indisponivel(i, scope.opt)" caption>
                        Assinado no celular: o {{ i.nome.toLowerCase() }} é assinado à mão
                      </q-item-label>
                    </q-item-section>
                  </q-item>
                </template>
              </MgSelect>
            </q-card-section>
          </q-card>

          <div class="q-py-xl" />

          <q-page-sticky position="bottom-right" :offset="[18, 18]">
            <q-btn
              fab
              icon="save"
              color="primary"
              type="submit"
              :disable="!alteradas.length"
              :loading="salvando"
            >
              <q-tooltip anchor="center left" self="center right">Salvar</q-tooltip>
            </q-btn>
          </q-page-sticky>
        </q-form>
      </q-page>
    </template>
  </MGLayout>
</template>
