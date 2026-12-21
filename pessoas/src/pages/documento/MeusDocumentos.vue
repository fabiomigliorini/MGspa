<script setup>
import { ref, onMounted } from 'vue'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData } from '@components/formatters'
import { documentoStore } from 'src/stores/documento'

// Meus documentos (TASK-337, fase 3): qualquer usuário vê os documentos que a pessoa dele assina.
// O que falta assinar no celular tem o botão Assinar, que abre o mesmo link da mensagem; o que
// ele já assinou se baixa.

const sDocumento = documentoStore()

const documentos = ref(null)

const legenda = (d) => {
  if (d.concluido) {
    return d.papel
      ? 'Assinou à mão em ' + formataData(d.concluido)
      : 'Assinou em ' + formataData(d.assinado)
  }
  if (d.assinado) return 'Você assinou em ' + formataData(d.assinado) + ' · falta a empresa'
  if (d.papel) return 'Assinar à mão, no papel · emitido em ' + formataData(d.criacao)
  return 'Falta você assinar · emitido em ' + formataData(d.criacao)
}

onMounted(async () => {
  documentos.value = (await sDocumento.meusDocumentos()) || []
})
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Meus documentos</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 700px; margin: 0 auto">
          <div class="text-h5 q-mb-md">Meus documentos</div>

          <q-card v-if="documentos" flat bordered>
            <q-item-label header>Documentos que você assina</q-item-label>
            <q-list v-if="documentos.length" separator>
              <q-item v-for="d in documentos" :key="d.coddocumento">
                <q-item-section avatar>
                  <q-icon
                    :name="d.concluido ? 'task_alt' : 'schedule'"
                    :color="d.concluido ? 'green' : 'orange'"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ d.titulo }}</q-item-label>
                  <q-item-label caption>{{ legenda(d) }} · {{ d.filial }}</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-btn
                    v-if="d.link"
                    unelevated
                    no-caps
                    color="primary"
                    icon="draw"
                    label="Assinar"
                    :href="d.link"
                    target="_blank"
                  />
                  <q-btn
                    v-else-if="d.assinado"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="download"
                    @click="sDocumento.baixarMeuPdf(d)"
                  >
                    <q-tooltip>Baixar</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
            </q-list>
            <MgEmptyState v-else plain icon="draw">
              Nenhum documento para você assinar.
            </MgEmptyState>
          </q-card>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
