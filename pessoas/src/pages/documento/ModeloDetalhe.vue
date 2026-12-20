<script setup>
import { computed, watch, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import { documentoStore } from 'src/stores/documento'

// O modelo de documento (TASK-337): o nome, como a pessoa assina e o texto. Mudar o texto não
// mexe nos documentos já emitidos: cada um guarda o texto como foi assinado.

const $q = useQuasar()
const route = useRoute()
const sDocumento = documentoStore()
const { modelo } = storeToRefs(sDocumento)

const coddocumentomodelo = computed(() => Number(route.params.coddocumentomodelo))

const inativar = () => {
  $q.dialog({
    title: 'Inativar o modelo',
    message: 'O modelo sai da lista do Emitir. Os documentos já emitidos continuam valendo.',
    cancel: true,
  }).onOk(() => sDocumento.inativarModelo(coddocumentomodelo.value))
}

const carregar = () => sDocumento.carregarModelo(coddocumentomodelo.value)

watch(coddocumentomodelo, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Modelos de documento</span>
    </template>

    <template #botaoVoltar>
      <q-btn
        flat
        dense
        round
        :to="{ name: 'documentoModeloLista' }"
        icon="arrow_back"
        aria-label="Voltar"
      />
    </template>

    <template #content>
      <q-page>
        <div
          v-if="modelo && modelo.coddocumentomodelo === coddocumentomodelo"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- CABEÇALHO -->
          <div class="row items-center q-mb-md">
            <div class="col-12 col-sm row items-center no-wrap">
              <q-avatar
                icon="article"
                :color="modelo.inativo ? 'grey' : 'primary'"
                text-color="white"
              />
              <div class="col q-ml-md overflow-hidden">
                <div class="text-h5 ellipsis">{{ modelo.documentomodelo }}</div>
                <div class="text-caption text-grey-7 ellipsis">
                  Modelo de documento
                  <template v-if="modelo.inativo"> · inativo</template>
                </div>
              </div>
            </div>
            <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
              <MgInfoCriacao :registro="modelo" />
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="edit"
                :to="{
                  name: 'documentoModeloEditar',
                  params: { coddocumentomodelo: modelo.coddocumentomodelo },
                }"
              >
                <q-tooltip>Editar o modelo</q-tooltip>
              </q-btn>
              <q-btn
                v-if="modelo.inativo"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="play_arrow"
                @click="sDocumento.ativarModelo(modelo.coddocumentomodelo)"
              >
                <q-tooltip>Ativar</q-tooltip>
              </q-btn>
              <q-btn
                v-else
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="pause"
                @click="inativar()"
              >
                <q-tooltip>Inativar</q-tooltip>
              </q-btn>
            </div>
          </div>

          <!-- RESUMO -->
          <div class="row q-col-gutter-md q-mb-md">
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Emitidos</div>
                <div class="text-h6">{{ modelo.emitidos }}</div>
                <div class="text-caption text-grey-7">com este modelo</div>
              </q-card>
            </div>
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Pendentes</div>
                <div class="text-h6" :class="modelo.pendentes ? 'text-orange-9' : ''">
                  {{ modelo.pendentes }}
                </div>
                <div class="text-caption text-grey-7">falta alguém assinar</div>
              </q-card>
            </div>
          </div>

          <!-- COMO ASSINA -->
          <q-card flat bordered class="q-mb-md">
            <q-item-label header>Assinatura</q-item-label>
            <q-item>
              <q-item-section avatar>
                <q-icon :name="modelo.papel ? 'draw' : 'smartphone'" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>
                  {{ modelo.papel ? 'À mão, no papel' : 'No celular, com desenho e selfie' }}
                </q-item-label>
                <q-item-label caption>Como a pessoa assina</q-item-label>
              </q-item-section>
            </q-item>
          </q-card>

          <!-- TEXTO -->
          <q-card flat bordered class="q-mb-md">
            <q-item-label header>Texto</q-item-label>
            <q-card-section v-if="modelo.texto" class="q-pt-none text-body2">
              <div v-html="modelo.texto" />
              <div class="text-caption text-grey-7 q-mt-md">
                Em azul, os campos que a emissão preenche com o cadastro.
              </div>
            </q-card-section>
            <q-card-section v-else class="q-pt-none text-grey-7">
              O modelo ainda não tem texto.
            </q-card-section>
          </q-card>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
