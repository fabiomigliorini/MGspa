<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { formataCodigo, formataReal, formataTimestamp } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import SenhaVez from 'components/SenhaVez.vue'
import { atendimentoStore } from 'stores/atendimento'

// A página do pedido pelo celular (TASK-324): o resumo, o "Já estou na loja" e, depois dele, a
// senha e a vez, que se atualizam sozinhas. O cliente cancela daqui enquanto não foi atendido.
// O atendente pode adiantar o pedido de quem ainda não chegou e deixar pronto: o "Já estou na
// loja" do pronto dá a senha de retirada, que qualquer atendente chama. O pedido pelo WhatsApp
// não tem arquivos aqui: eles foram pelo WhatsApp.

const $q = useQuasar()
const route = useRoute()
const sAtendimento = atendimentoStore()

const INTERVALO = 10000

const token = computed(() => route.params.token)
const pedido = computed(() => sAtendimento.pedido)
const naoEncontrado = ref(false)
const erro = ref(false)

const carregar = async () => {
  try {
    await sAtendimento.carregarPedido(token.value)
    naoEncontrado.value = false
    erro.value = false
  } catch (e) {
    if (e.response?.status === 404) {
      naoEncontrado.value = true
    } else {
      erro.value = true
    }
  }
}

// a página que saiu no meio de uma consulta não agenda a próxima
let timer = null
let desmontado = false
const atualizar = async () => {
  // só muda sozinho enquanto não acabou (o atendente adianta, chama, deixa pronto)
  if (['aberto', 'fila', 'chamado', 'pronto'].includes(pedido.value?.situacao)) {
    if (document.visibilityState === 'visible') await carregar()
  }
  if (!desmontado) timer = setTimeout(atualizar, INTERVALO)
}

const aoVoltarATela = () => {
  if (document.visibilityState === 'visible') carregar()
}

// ---- Já estou na loja: entra na fila; pronto, ganha a senha de retirada ----
// o adiantado e o pronto também pedem o toque: o atendente já está fazendo, mas o cliente ainda
// não chegou
const precisaChegar = computed(() => {
  const p = pedido.value
  if (!p) return false
  if (p.situacao === 'aberto') return true
  if (p.situacao === 'pronto') return !p.retirada
  return p.situacao === 'chamado' && !p.chegada
})
const motivo = ref(null)
const chegar = async () => {
  if (sAtendimento.salvando) return
  motivo.value = null
  try {
    await sAtendimento.chegar(token.value)
  } catch (e) {
    motivo.value = extrairErro(e, 'Não consegui pôr o pedido na fila. Tente de novo.')
  }
}

// ---- cancelar ----
const podeCancelar = computed(() => ['aberto', 'fila', 'chamado'].includes(pedido.value?.situacao))
const cancelar = () => {
  $q.dialog({
    title: 'Cancelar pedido',
    message: 'Cancelar este pedido? Se ele já está na fila, a senha sai da fila.',
    cancel: { label: 'Voltar', flat: true },
    ok: { label: 'Cancelar pedido', flat: true, color: 'red-6' },
  }).onOk(async () => {
    try {
      await sAtendimento.cancelarPedido(token.value)
    } catch (e) {
      $q.notify({ color: 'red-5', message: extrairErro(e, 'Não consegui cancelar o pedido.') })
    }
  })
}

onMounted(async () => {
  // o pedido de outra página (outro token) não aparece enquanto este carrega
  sAtendimento.pedido = null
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
      <q-card v-if="naoEncontrado" flat bordered class="q-pa-lg text-center">
        <q-icon name="search_off" color="grey-5" size="72px" />
        <div class="text-h6 q-mt-md">Pedido não encontrado</div>
        <div class="text-body2 text-grey-7 q-mt-sm">Confira se o link foi copiado inteiro.</div>
      </q-card>

      <template v-else-if="pedido">
        <div class="text-center q-mb-md">
          <div class="text-h6">{{ pedido.setor }}</div>
          <div class="text-caption text-grey-7">
            Pedido {{ formataCodigo(pedido.codatendimentopedido) }} · enviado em
            {{ formataTimestamp(pedido.criacao) }}
          </div>
        </div>

        <!-- ainda não chegou na loja -->
        <q-card v-if="precisaChegar" flat bordered class="q-pa-lg text-center q-mb-md">
          <template v-if="pedido.situacao === 'aberto'">
            <q-icon name="storefront" color="primary" size="56px" />
            <div class="text-h6 q-mt-sm">Pedido recebido</div>
            <div class="text-body2 text-grey-7 q-mt-sm">
              Quando chegar na loja, toque em "Já estou na loja" para entrar na fila.
            </div>
          </template>
          <template v-else-if="pedido.situacao === 'pronto'">
            <q-icon name="inventory_2" color="teal" size="56px" />
            <div class="text-h6 text-teal q-mt-sm">Seu pedido está pronto!</div>
            <div class="text-body2 text-grey-7 q-mt-sm">
              Quando chegar na loja, toque em "Já estou na loja" para pegar a senha de retirada.
            </div>
          </template>
          <template v-else>
            <q-icon name="print" color="primary" size="56px" />
            <div class="text-h6 q-mt-sm">Já estamos preparando o seu pedido</div>
            <div class="text-body2 text-grey-7 q-mt-sm">
              Quando chegar na loja, toque em "Já estou na loja".
            </div>
          </template>
          <q-btn
            unelevated
            color="primary"
            size="lg"
            icon="where_to_vote"
            label="Já estou na loja"
            class="q-mt-lg full-width"
            :loading="sAtendimento.salvando"
            @click="chegar"
          />
          <div v-if="motivo" class="text-body2 text-red-6 q-mt-md">{{ motivo }}</div>
        </q-card>

        <!-- na fila, chamado ou atendido: a senha -->
        <SenhaVez v-else-if="pedido.senha" :senha="pedido.senha" />

        <!-- cancelado -->
        <q-card
          v-else-if="pedido.situacao === 'cancelado'"
          flat
          bordered
          class="q-pa-lg text-center q-mb-md"
        >
          <q-icon name="block" color="grey-5" size="64px" />
          <div class="text-h6 q-mt-sm">Pedido cancelado</div>
          <div class="text-body2 text-grey-7 q-mt-sm">
            Cancelado em {{ formataTimestamp(pedido.cancelado) }}.
          </div>
        </q-card>

        <!-- o resumo -->
        <q-card flat bordered class="q-mb-md">
          <q-item-label header>Seu pedido</q-item-label>
          <q-card-section v-if="!pedido.arquivos.length" class="text-grey-7 q-pt-none">
            Os arquivos foram pelo WhatsApp.
          </q-card-section>
          <q-list>
            <q-item v-for="(a, i) in pedido.arquivos" :key="i">
              <q-item-section avatar>
                <q-icon name="description" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label class="ellipsis">{{ a.nome }}</q-item-label>
                <q-item-label caption>
                  {{ a.paginas }} {{ a.paginas == 1 ? 'página' : 'páginas' }} · {{ a.opcoes }}
                </q-item-label>
              </q-item-section>
              <q-item-section side>{{ formataReal(a.valor) }}</q-item-section>
            </q-item>
            <q-item v-if="pedido.preferencial">
              <q-item-section avatar>
                <q-icon name="accessible" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>Preferencial</q-item-label>
                <q-item-label caption>Fila</q-item-label>
              </q-item-section>
            </q-item>
            <q-item v-if="pedido.arquivos.length">
              <q-item-section avatar>
                <q-icon name="payments" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ formataReal(pedido.valor) }}</q-item-label>
                <q-item-label caption>Estimado; o atendente confere no balcão</q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>

        <div v-if="podeCancelar" class="text-center">
          <q-btn
            flat
            color="grey-7"
            icon="block"
            label="Cancelar pedido"
            :disable="sAtendimento.salvando"
            @click="cancelar"
          />
        </div>

        <!-- daqui para um pedido novo na mesma loja, ou para o início com os pedidos -->
        <div class="row justify-center q-gutter-sm q-mt-sm">
          <q-btn
            flat
            color="primary"
            icon="add"
            label="Fazer outro pedido"
            :to="`/setor/${pedido.codsetor}`"
          />
          <q-btn flat color="primary" icon="list" label="Meus pedidos" to="/" />
        </div>

        <div v-if="erro" class="text-center text-caption text-red-6 q-mt-md">
          Sem conexão agora. Tentando de novo…
        </div>
      </template>

      <div v-else-if="erro" class="text-center q-pa-xl">
        <q-icon name="wifi_off" color="grey-5" size="48px" />
        <div class="text-body1 text-grey-7 q-mt-sm">Sem conexão. Recarregue a página.</div>
      </div>

      <div v-else class="row justify-center q-pa-xl">
        <q-spinner color="primary" size="40px" />
      </div>
    </div>
  </q-page>
</template>
