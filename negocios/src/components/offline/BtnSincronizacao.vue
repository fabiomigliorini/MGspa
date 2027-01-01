<script setup>
import { computed } from 'vue'
import { Notify } from 'quasar'
import { tempoRelativo } from '@components/formatters'
import { paraDate } from '@components/utils/datas'
import {
  sincronizacaoStore,
  DISPOSITIVO_NAO_CADASTRADO,
  DISPOSITIVO_INATIVO,
  PERFIL_AGUARDANDO,
} from 'stores/sincronizacao'
import DialogSincronizacao from './DialogSincronizacao.vue'

const sSinc = sincronizacaoStore()

const erro = (message) =>
  Notify.create({
    type: 'negative',
    message,
    timeout: 0,
    actions: [{ icon: 'close', color: 'white' }],
  })

// Sincronizar só sincroniza (TASK-46) e não pede usuário logado (TASK-197): o backend autoriza
// pelo perfil. Com ele sem cadastro, sem dispositivo ou inativo, só avisa e não
// abre janela nenhuma; com outra janela sincronizando, o abrirJanela recusa. O cadastro e a
// ativação ficam no Meu Dispositivo.
const abrirSincronizacao = () => {
  if (!sSinc.pdv.coddispositivoperfil) {
    erro(DISPOSITIVO_NAO_CADASTRADO)
    return
  }
  if (sSinc.pdv.inativo) {
    erro(sSinc.pdv.coddispositivo ? DISPOSITIVO_INATIVO : PERFIL_AGUARDANDO)
    return
  }
  sSinc.abrirJanela()
}

const btnSincronizarColor = computed({
  get() {
    if (!sSinc.ultimaSincronizacao.completa) {
      return 'red-4'
    }
    // até 4 horas depois da última completa o botão fica na cor normal
    if (Date.now() - paraDate(sSinc.ultimaSincronizacao.completa) < 4 * 60 * 60 * 1000) {
      return null
    }
    return 'red-4'
  },
})
</script>
<template>
  <dialog-sincronizacao />
  <q-btn
    round
    dense
    flat
    icon="refresh"
    :loading="sSinc.importacao.rodando"
    :percentage="sSinc.importacao.progresso"
    @click="abrirSincronizacao"
    class="q-mr-sm"
    :color="btnSincronizarColor"
  >
    <template v-slot:loading>
      <q-spinner-dots />
    </template>
    <q-tooltip class="bg-accent">
      <template v-if="!sSinc.ultimaSincronizacao.completa">
        Sem Registro de Sincronização
      </template>
      <template v-else>
        Ultima Sincronização
        {{ tempoRelativo(sSinc.ultimaSincronizacao.completa) }}
      </template>
    </q-tooltip>
  </q-btn>
</template>
