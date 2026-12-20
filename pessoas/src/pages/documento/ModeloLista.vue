<script setup>
import { ref, onMounted } from 'vue'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { documentoStore } from 'src/stores/documento'

// Modelos de documento (TASK-337): o nome e o texto com os campos do cadastro.

const sDocumento = documentoStore()
const { modelos } = storeToRefs(sDocumento)

const inativos = ref(false)

const alternarInativos = () => {
  inativos.value = !inativos.value
  sDocumento.carregarModelos(inativos.value)
}

onMounted(() => sDocumento.carregarModelos(inativos.value))
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Modelos de documento</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <q-card flat bordered>
            <q-item-label header class="row items-center no-wrap">
              Modelos
              <q-space />
              <q-btn
                flat
                dense
                round
                size="sm"
                :color="inativos ? 'primary' : 'grey-7'"
                :icon="inativos ? 'visibility' : 'visibility_off'"
                @click="alternarInativos()"
              >
                <q-tooltip>{{ inativos ? 'Mostrar só os ativos' : 'Mostrar inativos' }}</q-tooltip>
              </q-btn>
            </q-item-label>
            <q-list v-if="modelos.length" separator>
              <q-item
                v-for="m in modelos"
                :key="m.coddocumentomodelo"
                clickable
                :to="{
                  name: 'documentoModelo',
                  params: { coddocumentomodelo: m.coddocumentomodelo },
                }"
                :class="m.inativo ? 'text-grey-6' : ''"
              >
                <q-item-section avatar>
                  <q-icon name="article" :color="m.inativo ? 'grey-5' : 'grey-6'" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="ellipsis">{{ m.documentomodelo }}</q-item-label>
                  <q-item-label v-if="m.inativo" caption>Inativo</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey-7" />
                </q-item-section>
              </q-item>
            </q-list>
            <MgEmptyState v-else icon="article">Nenhum modelo cadastrado.</MgEmptyState>
          </q-card>
          <div class="q-py-xl" />
        </div>

        <q-page-sticky position="bottom-right" :offset="[18, 18]">
          <q-btn fab icon="add" color="primary" :to="{ name: 'documentoModeloNovo' }">
            <q-tooltip anchor="center left" self="center right">Novo modelo</q-tooltip>
          </q-btn>
        </q-page-sticky>
      </q-page>
    </template>
  </MGLayout>
</template>
