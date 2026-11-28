<script setup>
// Uma linha de PIX recebido (colunas Novos e Utilizados da tela de PIX): logo do banco, nome e
// CPF/CNPJ do pagador e quem gerou o QR, quando houver; valor e hora. O resto, e as ações, na
// janela de detalhes (clique na linha).
import LogoPagamento from '@components/cobranca/LogoPagamento.vue'
import { logo } from '@components/cobranca/logos.js'
import {
  formataCpf,
  formataCnpj,
  formataNumero,
  formataTimestamp,
  tempoRelativo,
} from '@components/formatters'

defineProps({
  item: { type: Object, required: true },
})

const emit = defineEmits(['abrir'])

// logo do banco do portador; banco sem logo, o do PIX
const logoBanco = (item) => logo(`/bancos/${item.codbanco}.svg`) ?? logo('/bancos/pix.svg')
const origemQr = (item) => [item.usuariocobranca, item.pdv].filter(Boolean).join(' · ')
</script>

<template>
  <!-- novo (falta dar destino) em azul, utilizado em branco -->
  <q-item clickable :class="item.utilizacao ? '' : 'bg-blue-1'" @click="emit('abrir', item)">
    <q-item-section avatar>
      <LogoPagamento :logo="logoBanco(item)" size="40px" />
    </q-item-section>

    <q-item-section>
      <q-item-label v-if="item.nome" class="ellipsis">{{ item.nome }}</q-item-label>
      <!-- o Sicredi não manda o pagador (LGPD/norma do Banco Central); o BB ainda manda -->
      <q-item-label v-else class="text-grey-6">Cliente não identificado</q-item-label>
      <q-item-label v-if="item.cpf || item.cnpj" caption>
        {{ formataCpf(item.cpf) }}
        {{ formataCnpj(item.cnpj) }}
      </q-item-label>
      <q-item-label v-if="item.codpixcob" caption class="ellipsis">
        <q-icon name="qr_code" />
        {{ origemQr(item) || 'QR Code' }}
      </q-item-label>
    </q-item-section>

    <q-item-section side top>
      <q-item-label class="text-weight-bold">{{ formataNumero(item.valor) }}</q-item-label>
      <q-item-label caption>
        <q-tooltip>{{ formataTimestamp(item.horario) }}</q-tooltip>
        {{ tempoRelativo(item.horario) }}
      </q-item-label>
    </q-item-section>
  </q-item>
</template>
