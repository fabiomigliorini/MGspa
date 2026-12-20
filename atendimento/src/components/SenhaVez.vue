<script setup>
import { watch } from 'vue'
import { formataData, formataHora } from '@components/formatters'

// A senha e a vez dela (TASK-323), na página do atendimento (TASK-343). Quando a senha é chamada,
// o celular vibra para o cliente olhar a tela. O papel é a senha impressa, quando ela mudou depois
// (a normal que passou para a fila rápida): o cliente fica sabendo que a do papel não vale mais.
const props = defineProps({
  senha: { type: Object, required: true },
  papel: { type: String, default: null },
})

const CORES = {
  preferencial: 'deep-purple',
  rapido: 'teal',
  normal: 'primary',
  retirada: 'orange-8',
}

watch(
  () => props.senha.situacao,
  (nova, antiga) => {
    if (nova === 'chamada' && antiga === 'aguardando') navigator.vibrate?.([300, 150, 300])
  },
)
</script>

<template>
  <q-card flat bordered class="q-pa-lg text-center q-mb-md">
    <div class="text-subtitle1 text-grey-7">Sua senha</div>
    <div class="text-weight-bold text-grey-10" style="font-size: 72px; line-height: 1.1">
      {{ senha.senha }}
    </div>
    <div class="text-h6" :class="`text-${CORES[senha.fila]}`">{{ senha.descricao }}</div>
    <div class="text-caption text-grey-7 q-mt-sm">
      Emitida em {{ formataData(senha.emissao) }} às {{ formataHora(senha.emissao) }}
    </div>
    <div v-if="papel" class="text-body2 text-orange-9 q-mt-md">
      <q-icon name="info" size="20px" />
      Sua senha mudou: era {{ papel }} no papel, agora é {{ senha.senha }}, na fila rápida.
    </div>
  </q-card>

  <!-- esperando -->
  <q-card v-if="senha.situacao === 'aguardando'" flat bordered class="q-pa-lg text-center q-mb-md">
    <template v-if="senha.frente === 0">
      <q-icon name="directions_walk" color="primary" size="48px" />
      <div class="text-h5 text-primary q-mt-sm">Você é o próximo!</div>
      <div class="text-body2 text-grey-7 q-mt-sm">Fique perto do balcão de cópias.</div>
    </template>
    <template v-else>
      <div class="text-subtitle1 text-grey-7">Na sua frente agora</div>
      <div class="text-h3 text-weight-bold text-grey-9">{{ senha.frente }}</div>
      <div class="text-body2 text-grey-7">
        {{ senha.frente === 1 ? 'pessoa' : 'pessoas' }}
      </div>
    </template>
    <div class="text-caption text-grey-6 q-mt-md">
      A ordem segue o tempo de espera de cada fila e pode mudar. Esta página se atualiza sozinha.
    </div>
  </q-card>

  <!-- chamada -->
  <q-card
    v-else-if="senha.situacao === 'chamada'"
    flat
    class="q-pa-lg text-center q-mb-md bg-green-6 text-white"
  >
    <q-icon name="campaign" size="64px" />
    <div class="text-h4 text-weight-bold q-mt-sm">Sua vez!</div>
    <div class="text-body1 q-mt-sm">
      Vá até o balcão de cópias. Chamada às {{ formataHora(senha.chamada) }}.
    </div>
  </q-card>

  <!-- pronta: o serviço espera o cliente buscar -->
  <q-card v-else-if="senha.situacao === 'pronta'" flat bordered class="q-pa-lg text-center q-mb-md">
    <q-icon name="inventory_2" color="teal" size="64px" />
    <div class="text-h6 text-teal q-mt-sm">Seu serviço está pronto!</div>
    <div class="text-body2 text-grey-7 q-mt-sm">
      Venha buscar no balcão de cópias. No totem, toque em "Vim buscar" e digite os 4 últimos
      números do seu celular.
    </div>
  </q-card>

  <!-- entregue -->
  <q-card
    v-else-if="senha.situacao === 'atendida'"
    flat
    bordered
    class="q-pa-lg text-center q-mb-md"
  >
    <q-icon name="check_circle" color="green-6" size="64px" />
    <div class="text-h6 q-mt-sm">Serviço entregue</div>
    <div class="text-body2 text-grey-7 q-mt-sm">Obrigado pela preferência!</div>
  </q-card>

  <!-- cancelada (pelo atendente, ou o pedido do celular) -->
  <q-card
    v-else-if="senha.situacao === 'cancelada'"
    flat
    bordered
    class="q-pa-lg text-center q-mb-md"
  >
    <q-icon name="block" color="grey-5" size="64px" />
    <div class="text-h6 q-mt-sm">Senha cancelada</div>
    <div class="text-body2 text-grey-7 q-mt-sm">Esta senha saiu da fila.</div>
  </q-card>
</template>
