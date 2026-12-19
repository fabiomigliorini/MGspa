<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { formataCodigo, formataReal, formataTimestamp, linkMaps } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import AvisoPrazo from 'components/AvisoPrazo.vue'
import CardArquivo from 'components/CardArquivo.vue'
import SenhaVez from 'components/SenhaVez.vue'
import LinhaDoTempo from 'components/LinhaDoTempo.vue'
import { atendimentoStore } from 'stores/atendimento'

// A página do pedido pelo celular (TASK-324): o resumo, o "Já estou na loja" e, depois dele, a
// senha e a vez, que se atualizam sozinhas. O cliente cancela daqui enquanto não foi atendido.
// O atendente pode adiantar o pedido de quem ainda não chegou e deixar pronto: o "Já estou na
// loja" do pronto dá a senha de retirada, que qualquer atendente chama. O pedido pelo WhatsApp
// não tem arquivos aqui: eles foram pelo WhatsApp. Embaixo da vez, a linha do tempo do pedido,
// a mesma do PDV, só para ler (TASK-331).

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

// ---- a loja no mapa, para quem ainda vai buscar ----
const enderecoDaLoja = computed(() => {
  const p = pedido.value
  if (!p?.endereco) return null
  const cidade = [p.cidade, p.uf].filter(Boolean).join('/')
  return [[p.endereco, p.numero].filter(Boolean).join(', '), cidade].filter(Boolean).join(' · ')
})
const linkDoMapa = computed(() => {
  const p = pedido.value
  return p?.endereco ? linkMaps(p.cidade, p.endereco, p.numero, p.cep) : null
})

// ---- as prévias dos arquivos: o conteúdo no lugar do nome, baixadas uma vez só (a página se
// atualiza sozinha). Por código: null baixando, false sem prévia (apagado ou sem conexão) ----
const previas = ref({})
// o título do card, como no resumo do passo a passo: a montagem conta as fotos e as folhas
const tituloDoArquivo = (a, i) => {
  const n = a.paginas
  if (a.fotos) return `Fotos (${a.fotos}) · ${n} ${n == 1 ? 'folha' : 'folhas'}`
  return `Arquivo ${i + 1} · ${n} ${n == 1 ? 'página' : 'páginas'}`
}
const alturaPrevia = computed(() =>
  Math.round(Math.max(140, Math.min(220, $q.screen.height * 0.22))),
)
const baixarPrevias = async () => {
  for (const a of pedido.value?.arquivos || []) {
    const cod = a.codatendimentopedidoarquivo
    if (!cod || cod in previas.value) continue
    if (a.apagado) {
      previas.value[cod] = false
      continue
    }
    previas.value[cod] = null
    try {
      const blob = await sAtendimento.arquivoDoPedido(token.value, cod)
      previas.value[cod] = new File([blob], a.nome, { type: blob.type || 'application/pdf' })
    } catch {
      previas.value[cod] = false
    }
  }
}

// o pedido que ainda vai ser feito: mostra o aviso de prazo (TASK-333)
const aguardando = computed(() => ['aberto', 'fila', 'chamado'].includes(pedido.value?.situacao))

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
  baixarPrevias()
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
          <!-- onde fica a loja: ele ainda vai até lá -->
          <div v-if="enderecoDaLoja" class="text-body2 text-grey-8 q-mt-lg">
            <q-icon name="place" color="grey-6" />
            {{ enderecoDaLoja }}
          </div>
          <q-btn
            v-if="linkDoMapa"
            flat
            no-caps
            color="primary"
            icon="map"
            label="Ver no mapa"
            :href="linkDoMapa"
            target="_blank"
          />
        </q-card>

        <!-- na fila, chamado ou entregue: a senha -->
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

        <LinhaDoTempo v-if="pedido.linha" :pontos="pedido.linha" />

        <!-- o resumo: um card por arquivo, como o Confira o pedido, e o total embaixo -->
        <div class="text-h6 q-mb-sm">Seu pedido</div>
        <q-card v-if="!pedido.arquivos.length" flat bordered class="q-mb-md">
          <q-card-section class="text-grey-7">Os arquivos foram pelo WhatsApp.</q-card-section>
        </q-card>
        <CardArquivo
          v-for="(a, i) in pedido.arquivos"
          :key="a.codatendimentopedidoarquivo ?? i"
          :arquivo="previas[a.codatendimentopedidoarquivo] ?? null"
          :altura="alturaPrevia"
          :titulo="tituloDoArquivo(a, i)"
          :descricao="a.opcoes"
          :valor="a.valor"
        />
        <q-card v-if="pedido.arquivos.length || pedido.preferencial" flat bordered class="q-mb-md">
          <q-item v-if="pedido.preferencial">
            <q-item-section>Atendimento preferencial</q-item-section>
            <q-item-section side>
              <q-icon name="accessibility_new" color="grey-7" />
            </q-item-section>
          </q-item>
          <q-item v-if="pedido.arquivos.length">
            <q-item-section class="text-weight-bold">Total estimado</q-item-section>
            <q-item-section side class="text-weight-bold text-grey-10">
              {{ formataReal(pedido.valor) }}
            </q-item-section>
          </q-item>
        </q-card>
        <!-- o recado que ele escreveu no Confira o pedido (TASK-330) -->
        <q-card v-if="pedido.observacoes" flat bordered class="q-mb-md">
          <q-item>
            <q-item-section avatar>
              <q-icon name="chat" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label style="white-space: pre-line">{{ pedido.observacoes }}</q-item-label>
              <q-item-label caption>Observação para o atendente</q-item-label>
            </q-item-section>
          </q-item>
        </q-card>
        <div v-if="pedido.arquivos.length" class="text-body2 text-grey-8 q-mb-md">
          O atendente confere o valor no balcão.
        </div>
        <!-- o prazo é a equipe que decide (TASK-333); pronto, entregue ou cancelado, já não importa -->
        <AvisoPrazo v-if="aguardando" class="q-mb-md" />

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
