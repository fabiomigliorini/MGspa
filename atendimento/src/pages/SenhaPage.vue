<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute } from 'vue-router'
import SenhaVez from 'components/SenhaVez.vue'
import LinhaDoTempo from 'components/LinhaDoTempo.vue'
import { atendimentoStore } from 'stores/atendimento'

// A vez da senha (TASK-323): o QR do papel e da tela do totem abre esta página. Ela se
// atualiza sozinha enquanto a senha espera e avisa (vibrando) quando ela é chamada. Quem está
// na frente é a posição na ordem de chamada de agora: muda quando chega alguém da fila
// preferencial ou quando o tempo passa. A senha do totem sem pedido manda os arquivos daqui
// ("Mandar os arquivos"): o pedido fica nesta senha, no mesmo lugar da fila (TASK-324).
// Embaixo, a linha do tempo do atendimento, a mesma do PDV, só para ler (TASK-331).

const route = useRoute()
const sAtendimento = atendimentoStore()

const INTERVALO = 10000

const senha = computed(() => sAtendimento.senha)
const naoEncontrada = ref(false)
const erro = ref(false)

const carregar = async () => {
  try {
    await sAtendimento.carregarSenha(route.params.token)
    naoEncontrada.value = false
    erro.value = false
  } catch (e) {
    if (e.response?.status === 404) {
      naoEncontrada.value = true
    } else {
      erro.value = true
    }
  }
}

// a página que saiu no meio de uma consulta não agenda a próxima
let timer = null
let desmontado = false
const atualizar = async () => {
  const situacao = senha.value?.situacao
  // entregue, cancelada ou que não existe não muda mais
  if (naoEncontrada.value || ['atendida', 'cancelada'].includes(situacao)) return
  if (document.visibilityState === 'visible') await carregar()
  if (!desmontado) timer = setTimeout(atualizar, INTERVALO)
}

const aoVoltarATela = () => {
  if (document.visibilityState === 'visible') carregar()
}

onMounted(async () => {
  await carregar()
  if (desmontado) return
  document.addEventListener('visibilitychange', aoVoltarATela)
  timer = setTimeout(atualizar, INTERVALO)
})

onUnmounted(() => {
  desmontado = true
  clearTimeout(timer)
  document.removeEventListener('visibilitychange', aoVoltarATela)
})
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 600px; margin: auto">
      <!-- não existe -->
      <q-card v-if="naoEncontrada" flat bordered class="q-pa-lg text-center">
        <q-icon name="search_off" color="grey-5" size="72px" />
        <div class="text-h6 q-mt-md">Senha não encontrada</div>
        <div class="text-body2 text-grey-7 q-mt-sm">
          Confira se o QR foi lido inteiro, ou pegue uma senha nova no totem.
        </div>
      </q-card>

      <template v-else-if="senha">
        <div class="text-center text-subtitle1 text-grey-8 q-mb-md">
          {{ senha.setor }}<template v-if="senha.unidade"> · {{ senha.unidade }}</template>
        </div>

        <SenhaVez :senha="senha" />

        <!-- o papel do totem sem pedido: os arquivos vão por aqui e ficam nesta senha -->
        <q-card v-if="senha.mandararquivos" flat bordered class="q-pa-lg text-center q-mb-md">
          <q-icon name="upload_file" color="teal" size="48px" />
          <div class="text-h6 text-teal q-mt-sm">Adiante o seu atendimento</div>
          <div class="text-body2 text-grey-7 q-mt-sm">
            Mande os arquivos e escolha papel, cor e acabamento enquanto espera. A sua vez continua
            a mesma.
          </div>
          <q-btn
            unelevated
            color="teal"
            size="lg"
            icon="upload_file"
            label="Mandar os arquivos"
            class="q-mt-lg full-width"
            :to="{ path: `/setor/${senha.codsetor}`, query: { senha: route.params.token } }"
          />
        </q-card>

        <LinhaDoTempo v-if="senha.linha" :pontos="senha.linha" />

        <div v-if="senha.pedido" class="text-center q-mb-md">
          <q-btn
            flat
            color="primary"
            icon="description"
            label="Ver o meu pedido"
            :to="`/pedido/${senha.pedido}`"
          />
        </div>

        <!-- daqui para um pedido novo na mesma loja (sem pedido, o caminho é o "Mandar os
        arquivos", que fica nesta senha), ou para o início com os pedidos -->
        <div class="row justify-center q-gutter-sm q-mb-md">
          <q-btn
            v-if="senha.pedido"
            flat
            color="primary"
            icon="add"
            label="Fazer outro pedido"
            :to="`/setor/${senha.codsetor}`"
          />
          <q-btn flat color="primary" icon="list" label="Meus pedidos" to="/" />
        </div>

        <div v-if="erro" class="text-center text-caption text-red-6">
          Sem conexão agora. Tentando de novo…
        </div>
      </template>

      <div v-else-if="erro" class="text-center q-pa-xl">
        <q-icon name="wifi_off" color="grey-5" size="48px" />
        <div class="text-body1 text-grey-7 q-mt-sm">Sem conexão. Tentando de novo…</div>
      </div>

      <div v-else class="row justify-center q-pa-xl">
        <q-spinner color="primary" size="40px" />
      </div>
    </div>
  </q-page>
</template>
