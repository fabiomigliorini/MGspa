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

// A página do atendimento no celular do cliente (TASK-343): o QR do papel do totem, o link do
// pedido pelo celular e o do WhatsApp abrem esta mesma página. Em cima, o cartão do momento: fora
// da loja, o "Já estou na loja" (a senha sai ao tocar; pronto, a senha de retirada); na fila, a
// senha e a vez, que se atualizam sozinhas e vibram quando chamam (TASK-323); ou o cancelado. A
// senha do papel sem arquivos manda os arquivos daqui ("Adiantar meu pedido"): o pedido fica neste
// atendimento, com a espera do papel, e a senha normal passa para a fila rápida quando o pedido
// cabe nela (TASK-324). Depois a linha do tempo, a mesma do PDV, só
// para ler (TASK-331), o pedido (os arquivos, o total, a observação) e o Cancelar, enquanto o
// atendimento ainda espera.

const $q = useQuasar()
const route = useRoute()
const sAtendimento = atendimentoStore()

const INTERVALO = 10000

const token = computed(() => route.params.token)
const atendimento = computed(() => sAtendimento.atendimento)
const naoEncontrado = ref(false)
const erro = ref(false)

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
  for (const a of atendimento.value?.arquivos || []) {
    const cod = a.codatendimentoarquivo
    if (!cod || cod in previas.value) continue
    if (a.apagado) {
      previas.value[cod] = false
      continue
    }
    previas.value[cod] = null
    try {
      const blob = await sAtendimento.arquivoDoAtendimento(token.value, cod)
      previas.value[cod] = new File([blob], a.nome, { type: blob.type || 'application/pdf' })
    } catch {
      previas.value[cod] = false
    }
  }
}

const carregar = async () => {
  try {
    await sAtendimento.carregarAtendimento(token.value)
    naoEncontrado.value = false
    erro.value = false
    // o balcão pode ter montado o pedido enquanto a página estava aberta
    baixarPrevias()
  } catch (e) {
    if (e.response?.status === 404) {
      naoEncontrado.value = true
      sAtendimento.esquecerPedido(token.value)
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
  if (['aberto', 'fila', 'chamado', 'pronto'].includes(atendimento.value?.situacao)) {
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
  const a = atendimento.value
  if (!a) return false
  if (a.situacao === 'aberto') return true
  if (a.situacao === 'pronto') return !a.retirada
  return a.situacao === 'chamado' && !a.chegada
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
  const a = atendimento.value
  if (!a?.endereco) return null
  const cidade = [a.cidade, a.uf].filter(Boolean).join('/')
  return [[a.endereco, a.numero].filter(Boolean).join(', '), cidade].filter(Boolean).join(' · ')
})
const linkDoMapa = computed(() => {
  const a = atendimento.value
  return a?.endereco ? linkMaps(a.cidade, a.endereco, a.numero, a.cep) : null
})

// o pedido: os arquivos, a observação ou o aviso de que foram pelo WhatsApp
const temPedido = computed(() => {
  const a = atendimento.value
  return !!(a?.arquivos.length || a?.observacoes || a?.whatsapp)
})

// o atendimento que ainda espera: o aviso de prazo (TASK-333) e o Cancelar
const aguardando = computed(() =>
  ['aberto', 'fila', 'chamado'].includes(atendimento.value?.situacao),
)

// ---- cancelar ----
const cancelar = () => {
  const senha = atendimento.value.senha
  $q.dialog({
    title: senha ? 'Cancelar senha' : 'Cancelar pedido',
    message: senha
      ? `Cancelar a senha ${senha}? Ela sai da fila.`
      : 'Cancelar este pedido? Ele ainda não está na fila.',
    cancel: { label: 'Voltar', flat: true },
    ok: { label: 'Cancelar', flat: true, color: 'red-6' },
  }).onOk(async () => {
    try {
      await sAtendimento.cancelar(token.value)
    } catch (e) {
      $q.notify({ color: 'red-5', message: extrairErro(e, 'Não consegui cancelar.') })
    }
  })
}

onMounted(async () => {
  // o atendimento de outra página (outro token) não aparece enquanto este carrega
  sAtendimento.atendimento = null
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
        <div class="text-h6 q-mt-md">Atendimento não encontrado</div>
        <div class="text-body2 text-grey-7 q-mt-sm">
          Confira se o link foi copiado inteiro ou se o QR foi lido inteiro.
        </div>
      </q-card>

      <template v-else-if="atendimento">
        <div class="text-center q-mb-md">
          <div class="text-h6">
            {{ atendimento.setor }}
            <template v-if="atendimento.unidade"> · {{ atendimento.unidade }}</template>
          </div>
          <div class="text-caption text-grey-7">
            Atendimento {{ formataCodigo(atendimento.codatendimento) }} · desde
            {{ formataTimestamp(atendimento.criacao) }}
          </div>
        </div>

        <!-- ainda não chegou na loja -->
        <q-card v-if="precisaChegar" flat bordered class="q-pa-lg text-center q-mb-md">
          <template v-if="atendimento.situacao === 'aberto'">
            <q-icon name="storefront" color="primary" size="56px" />
            <div class="text-h6 q-mt-sm">Pedido recebido</div>
            <div class="text-body2 text-grey-7 q-mt-sm">
              Quando chegar na loja, toque em "Já estou na loja" para entrar na fila.
            </div>
          </template>
          <template v-else-if="atendimento.situacao === 'pronto'">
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

        <!-- na fila, chamado, pronto com a retirada ou entregue: a senha e a vez. A do papel que
        mudou fica avisada enquanto ele espera -->
        <SenhaVez
          v-else-if="atendimento.vez"
          :senha="atendimento.vez"
          :papel="aguardando ? atendimento.senhapapel : null"
        />

        <!-- cancelado -->
        <q-card
          v-else-if="atendimento.situacao === 'cancelado'"
          flat
          bordered
          class="q-pa-lg text-center q-mb-md"
        >
          <q-icon name="block" color="grey-5" size="64px" />
          <div class="text-h6 q-mt-sm">
            <template v-if="atendimento.senha">Senha {{ atendimento.senha }} cancelada</template>
            <template v-else>Pedido cancelado</template>
          </div>
          <div class="text-body2 text-grey-7 q-mt-sm">
            Cancelado em {{ formataTimestamp(atendimento.cancelada) }}.
          </div>
        </q-card>

        <!-- a senha do papel sem arquivos: os arquivos vão por aqui e ficam neste atendimento -->
        <q-card v-if="atendimento.mandararquivos" flat bordered class="q-pa-lg text-center q-mb-md">
          <q-icon name="upload_file" color="teal" size="48px" />
          <div class="text-h6 text-teal q-mt-sm">Ganhe tempo e desconto</div>
          <!-- a fila rápida só para a senha normal que ainda espera: o servidor troca quando o
          pedido cabe nela (até 50 páginas, sem acabamento) -->
          <div class="text-body2 text-grey-7 q-mt-sm">
            Adiante seu pedido daqui mesmo, enquanto espera.
            <template v-if="atendimento.fila === 'normal' && atendimento.situacao === 'fila'">
              Pedido pequeno vai para a fila rápida e quem adianta paga menos.
            </template>
            <template v-else>Quem adianta paga menos.</template>
          </div>
          <q-btn
            unelevated
            color="teal"
            size="lg"
            icon="upload_file"
            label="Adiantar meu pedido"
            class="q-mt-lg full-width"
            :to="{ path: `/setor/${atendimento.codsetor}`, query: { senha: token } }"
          />
        </q-card>

        <LinhaDoTempo v-if="atendimento.linha" :pontos="atendimento.linha" />

        <!-- o pedido: um card por arquivo, como o Confira o pedido, e o total embaixo -->
        <template v-if="temPedido">
          <div class="text-h6 q-mb-sm">Seu pedido</div>
          <q-card
            v-if="atendimento.whatsapp && !atendimento.arquivos.length"
            flat
            bordered
            class="q-mb-md"
          >
            <q-card-section class="text-grey-7">Os arquivos foram pelo WhatsApp.</q-card-section>
          </q-card>
          <CardArquivo
            v-for="(a, i) in atendimento.arquivos"
            :key="a.codatendimentoarquivo ?? i"
            :arquivo="previas[a.codatendimentoarquivo] ?? null"
            :altura="alturaPrevia"
            :titulo="tituloDoArquivo(a, i)"
            :descricao="a.opcoes"
            :valor="a.valor"
          />
          <q-card
            v-if="atendimento.arquivos.length || atendimento.fila === 'preferencial'"
            flat
            bordered
            class="q-mb-md"
          >
            <q-item v-if="atendimento.fila === 'preferencial'">
              <q-item-section>Atendimento preferencial</q-item-section>
              <q-item-section side>
                <q-icon name="accessibility_new" color="grey-7" />
              </q-item-section>
            </q-item>
            <q-item v-if="atendimento.arquivos.length">
              <q-item-section class="text-weight-bold">Total estimado</q-item-section>
              <q-item-section side class="text-weight-bold text-grey-10">
                {{ formataReal(atendimento.valor) }}
              </q-item-section>
            </q-item>
          </q-card>
          <!-- o recado que ele escreveu no Confira o pedido (TASK-330) -->
          <q-card v-if="atendimento.observacoes" flat bordered class="q-mb-md">
            <q-item>
              <q-item-section avatar>
                <q-icon name="chat" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label style="white-space: pre-line">{{
                  atendimento.observacoes
                }}</q-item-label>
                <q-item-label caption>Observação para o atendente</q-item-label>
              </q-item-section>
            </q-item>
          </q-card>
          <div v-if="atendimento.arquivos.length" class="text-body2 text-grey-8 q-mb-md">
            O atendente confere o valor no balcão.
          </div>
          <!-- o prazo é a equipe que decide (TASK-333); pronto, entregue ou cancelado, já não importa -->
          <AvisoPrazo v-if="aguardando" class="q-mb-md" />
        </template>

        <div v-if="aguardando" class="text-center">
          <q-btn
            flat
            color="grey-7"
            icon="block"
            label="Cancelar"
            :disable="sAtendimento.salvando"
            @click="cancelar"
          />
        </div>

        <!-- daqui para um pedido novo na mesma loja (com o "Adiantar meu pedido" na tela, o caminho
        é ele, que fica neste atendimento), ou para o início com os pedidos -->
        <div class="row justify-center q-gutter-sm q-mt-sm">
          <q-btn
            v-if="!atendimento.mandararquivos"
            flat
            color="primary"
            icon="add"
            label="Fazer outro pedido"
            :to="`/setor/${atendimento.codsetor}`"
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
