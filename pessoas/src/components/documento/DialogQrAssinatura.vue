<script setup>
import { ref, watch } from 'vue'
import { documentoStore } from 'src/stores/documento'

// O QR code de quem falta assinar o documento, para ler na loja com o próprio celular. Recebe o
// coddocumento no v-model e busca o documento sozinho: o card do colaborador e a lista do
// acordo 5x2 não carregam o QR de cada linha.

const coddocumento = defineModel({ type: Number, default: null })

const sDocumento = documentoStore()

const documento = ref(null)
const assinatura = ref(null)

watch(coddocumento, async (cod) => {
  documento.value = null
  assinatura.value = null
  if (!cod) return
  documento.value = await sDocumento.buscarDocumento(cod)
  assinatura.value = (documento.value?.assinaturas || []).find((a) => a.codpessoa && a.link) || null
})
</script>

<template>
  <q-dialog :model-value="!!coddocumento" @hide="coddocumento = null">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">QR code para assinar</q-item-label>
      <q-separator inset />
      <q-card-section class="col scroll">
        <div v-if="!documento" class="flex flex-center q-py-xl">
          <q-spinner size="40px" color="grey-5" />
        </div>
        <div v-else-if="!assinatura" class="text-grey-7">
          Ninguém falta assinar pelo celular neste documento.
        </div>
        <template v-else>
          <div class="text-caption text-grey-7">
            {{ assinatura.nome }} lê com o próprio celular. É o mesmo link da mensagem.
          </div>
          <div class="flex flex-center q-py-md">
            <q-img :src="assinatura.qrcode" width="260px" height="260px" fit="contain" no-spinner />
          </div>
          <div class="text-center text-caption text-grey-7">{{ documento.titulo }}</div>
        </template>
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
