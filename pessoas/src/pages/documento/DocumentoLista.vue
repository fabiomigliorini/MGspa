<script setup>
import { onMounted } from 'vue'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgSelectPessoa from '@components/MgSelectPessoa.vue'
import MgInputData from '@components/MgInputData.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData } from '@components/formatters'
import {
  documentoStore,
  SITUACOES_DOCUMENTO,
  COR_SITUACAO,
  ICONE_SITUACAO,
  ROTULO_SITUACAO,
} from 'src/stores/documento'

// Documentos emitidos (TASK-337): abre nos pendentes, o mais novo primeiro.

const sDocumento = documentoStore()
const { documentos, filtro, modelos } = storeToRefs(sDocumento)

const legenda = (d) => {
  if (d.situacao !== 'pendente') return ROTULO_SITUACAO[d.situacao]
  if (d.faltam.length) return 'Pendente · falta ' + d.faltam.join(', ')
  return 'Pendente · falta a empresa assinar'
}

onMounted(() => {
  sDocumento.carregarDocumentos()
  sDocumento.carregarModelos(true)
})
</script>

<template>
  <MGLayout drawer>
    <template #tituloPagina>
      <span class="q-pl-sm">Documentos</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <q-card flat bordered>
            <q-list v-if="documentos.length" separator>
              <q-item
                v-for="d in documentos"
                :key="d.coddocumento"
                clickable
                :to="{ name: 'documento', params: { coddocumento: d.coddocumento } }"
              >
                <q-item-section avatar>
                  <q-icon :name="ICONE_SITUACAO[d.situacao]" :color="COR_SITUACAO[d.situacao]" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="ellipsis">{{ d.titulo }}</q-item-label>
                  <q-item-label caption class="ellipsis">{{ d.pessoas }}</q-item-label>
                  <q-item-label caption :class="'text-' + COR_SITUACAO[d.situacao] + '-9'">
                    {{ legenda(d) }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side top>
                  <q-item-label caption>{{ formataData(d.criacao) }}</q-item-label>
                  <q-item-label caption>{{ d.filial }}</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey-7" />
                </q-item-section>
              </q-item>
            </q-list>
            <MgEmptyState v-else icon="draw">Nenhum documento encontrado.</MgEmptyState>
          </q-card>
          <div class="q-py-xl" />
        </div>

        <q-page-sticky position="bottom-right" :offset="[18, 18]">
          <q-btn fab icon="add" color="primary" :to="{ name: 'documentoEmitir' }">
            <q-tooltip anchor="center left" self="center right">Emitir documento</q-tooltip>
          </q-btn>
        </q-page-sticky>
      </q-page>
    </template>

    <template #drawer>
      <q-list>
        <q-item-label header>
          Filtros
          <q-btn
            icon="replay"
            flat
            dense
            round
            size="sm"
            color="grey-7"
            @click="sDocumento.carregarDocumentos()"
          >
            <q-tooltip>Atualizar</q-tooltip>
          </q-btn>
        </q-item-label>
      </q-list>
      <div class="q-px-md row q-col-gutter-md">
        <div class="col-12">
          <MgSelect
            v-model="filtro.situacao"
            :options="SITUACOES_DOCUMENTO"
            label="Situação"
            emit-value
            map-options
            clearable
            @update:model-value="sDocumento.carregarDocumentos()"
          />
        </div>
        <div class="col-12">
          <MgSelectFilial
            v-model="filtro.codfilial"
            clearable
            @update:model-value="sDocumento.carregarDocumentos()"
          />
        </div>
        <div class="col-12">
          <MgSelect
            v-model="filtro.coddocumentomodelo"
            :options="modelos"
            option-value="coddocumentomodelo"
            option-label="documentomodelo"
            label="Modelo"
            emit-value
            map-options
            clearable
            @update:model-value="sDocumento.carregarDocumentos()"
          />
        </div>
        <div class="col-12">
          <MgSelectPessoa
            v-model="filtro.codpessoa"
            label="Quem assina"
            :bottom-slots="false"
            clearable
            @update:model-value="sDocumento.carregarDocumentos()"
          />
        </div>
        <div class="col-12">
          <MgInputData
            v-model="filtro.de"
            label="Emitido de"
            @update:model-value="sDocumento.carregarDocumentos()"
          />
        </div>
        <div class="col-12">
          <MgInputData
            v-model="filtro.ate"
            label="até"
            @update:model-value="sDocumento.carregarDocumentos()"
          />
        </div>
      </div>
    </template>
  </MGLayout>
</template>
