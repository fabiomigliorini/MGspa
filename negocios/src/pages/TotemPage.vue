<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useQuasar } from 'quasar'
import QRCode from 'qrcode'
import { formataCodigo, formataNumero } from '@components/formatters'
import { atendimentoStore } from 'stores/atendimento'
import { sincronizacaoStore } from 'stores/sincronizacao'

import { notifyError } from '@components/notify'
// Totem de senhas do xerox (TASK-323): o tablet da entrada, em modo quiosque e sem ninguém
// logado, como o aparelho do ponto. O cliente toca na fila e a senha sai na térmica do
// dispositivo pelo MGprint. O MGprint não confirma a impressão, então a senha aparece sempre
// na tela, com o QR que abre a vez dela no celular.
//
// O card "Ganhe tempo e desconto" abre a explicação do pedido pelo celular (TASK-324), com o QR:
// o link da loja com um código que troca a cada minuto. Quem lê aqui prova que está na loja e
// entra na fila sem a localização. A tela é a mesma do totem do Gertec (MGpos, TASK-332).
//
// O "Vim buscar" pede os 4 últimos números do celular e mostra os serviços prontos que batem,
// com o nome abreviado e o valor, para o cliente escolher o dele: a senha T já sai ligada ao
// serviço (TASK-331). Nenhum bate, ou o cliente não acha o dele, e a T sai solta: o atendente
// liga depois.

const $q = useQuasar()
const sAtendimento = atendimentoStore()
const sSinc = sincronizacaoStore()

const TEMPO_SENHA = 5000 // quanto tempo a senha fica na tela
const INTERVALO_QR = 30000 // o código do QR troca a cada minuto; o servidor aceita o anterior

const ativo = computed(() => !!sSinc.pdv.coddispositivoperfil && !sSinc.pdv.inativo)
// só emite o dispositivo com a função Senhas da Fila (PWA) no cadastro (tbldispositivo.totem); sem
// resposta do servidor, segue, e a API recusa a senha se não estiver habilitado
const habilitado = computed(() => sAtendimento.totem?.pwa !== false)
// a fila é do setor do dispositivo: setor sem fila (tblsetor.indicadorfila) não abre o totem
const semFila = computed(() => sAtendimento.totem?.fila === false)
// tablet de 7" deitado (1024 x 600): tudo menor, para caber sem rolar
const compacto = computed(() => $q.screen.height < 720)

// ---- internet ----
const online = ref(navigator.onLine)
const ficouOnline = () => (online.value = true)
const ficouOffline = () => (online.value = false)

// ---- a senha emitida ----
const senha = ref(null)
const qr = ref(null)
let timerSenha = null
// os segundos que faltam para o "Pronto" se tocar sozinho, no próprio botão
const restante = ref(0)
// enquanto a senha sai (da API até o QR dela pronto): o spinner flutua por cima da tela
// escurecida, sem mexer no lugar de nada, e os cards não aceitam outro toque
const emitindo = ref(false)

const avisarErro = (e, padrao) => {
  new Audio('/erro.mp3').play().catch(() => {})
  notifyError(e, padrao, { timeout: 6000 })
}

const emitir = async (fila, codatendimentoorigem = null) => {
  if (emitindo.value || senha.value) return
  emitindo.value = true
  try {
    const ret = await sAtendimento.emitir(fila, codatendimentoorigem)
    fecharBusca()
    qr.value = await QRCode.toDataURL(ret.url, { margin: 1, width: 320 })
    senha.value = ret
    clearInterval(timerSenha)
    restante.value = Math.round(TEMPO_SENHA / 1000)
    timerSenha = setInterval(() => {
      restante.value--
      if (restante.value <= 0) fecharSenha()
    }, 1000)
  } catch (e) {
    avisarErro(e, 'Não consegui emitir a senha. Chame o atendente.')
  } finally {
    emitindo.value = false
  }
}

const fecharSenha = () => {
  clearInterval(timerSenha)
  senha.value = null
  qr.value = null
}

// ---- o "Vim buscar": os 4 últimos números do celular ----
const TEMPO_BUSCA = 30000 // parado nesse tempo, o totem volta para as filas
const buscando = ref(false)
const digitos = ref('')
// null = ainda digitando; [] nunca fica na tela: sem nenhum, a senha sai solta
const prontos = ref(null)
const procurando = ref(false)
let timerBusca = null

const mexeu = () => {
  clearTimeout(timerBusca)
  timerBusca = setTimeout(fecharBusca, TEMPO_BUSCA)
}

const abrirBusca = () => {
  if (emitindo.value || senha.value) return
  digitos.value = ''
  prontos.value = null
  buscando.value = true
  mexeu()
}

const fecharBusca = () => {
  clearTimeout(timerBusca)
  buscando.value = false
  digitos.value = ''
  prontos.value = null
}

const digitar = (d) => {
  mexeu()
  if (procurando.value || digitos.value.length >= 4) return
  digitos.value += d
  if (digitos.value.length === 4) procurar()
}

const apagar = () => {
  mexeu()
  if (procurando.value) return
  digitos.value = digitos.value.slice(0, -1)
}

const procurar = async () => {
  procurando.value = true
  try {
    const lista = await sAtendimento.prontosPeloCelular(digitos.value)
    if (!buscando.value) return
    if (!lista.length) {
      await emitir('retirada')
      return
    }
    prontos.value = lista
    mexeu()
  } catch (e) {
    digitos.value = ''
    avisarErro(e, 'Não consegui procurar o seu serviço. Chame o atendente.')
  } finally {
    procurando.value = false
  }
}

const redigitar = () => {
  mexeu()
  digitos.value = ''
  prontos.value = null
}

// ---- o pedido pelo celular: a explicação com o QR ----
const TEMPO_PEDIDO = 15000 // quanto tempo a explicação do pedido fica na tela
const pedido = ref(false)
const restantePedido = ref(0)
let timerPedido = null

const abrirPedido = () => {
  if (emitindo.value || senha.value) return
  pedido.value = true
  clearInterval(timerPedido)
  restantePedido.value = Math.round(TEMPO_PEDIDO / 1000)
  timerPedido = setInterval(() => {
    restantePedido.value--
    if (restantePedido.value <= 0) fecharPedido()
  }, 1000)
}

const fecharPedido = () => {
  clearInterval(timerPedido)
  pedido.value = false
}

const qrPedido = ref(null)
let timerQr = null
let desmontado = false
const atualizarQrPedido = async () => {
  try {
    const url = await sAtendimento.carregarQrTotem()
    qrPedido.value = await QRCode.toDataURL(url, { margin: 1, width: 320 })
  } catch {
    // sem servidor o QR some: o código velho não vale mais
    qrPedido.value = null
    fecharPedido()
  }
  if (!desmontado) timerQr = setTimeout(atualizarQrPedido, INTERVALO_QR)
}

// ---- tela acesa ----
let wakeLock = null
const manterTelaAcesa = async () => {
  try {
    wakeLock = await navigator.wakeLock?.request('screen')
  } catch {
    // sem suporte: segue
  }
}
const aoVoltarATela = () => {
  if (document.visibilityState === 'visible') manterTelaAcesa()
}

const alternarTelaCheia = () => $q.fullscreen.toggle()

onMounted(async () => {
  if (!ativo.value) return
  window.addEventListener('online', ficouOnline)
  window.addEventListener('offline', ficouOffline)
  document.addEventListener('visibilitychange', aoVoltarATela)
  manterTelaAcesa()
  try {
    await sAtendimento.carregarTotem()
  } catch (e) {
    avisarErro(e, 'Não consegui falar com o servidor.')
  }
  if (habilitado.value && !semFila.value && !desmontado) atualizarQrPedido()
})

onUnmounted(() => {
  desmontado = true
  clearInterval(timerSenha)
  clearTimeout(timerBusca)
  clearInterval(timerPedido)
  clearTimeout(timerQr)
  window.removeEventListener('online', ficouOnline)
  window.removeEventListener('offline', ficouOffline)
  document.removeEventListener('visibilitychange', aoVoltarATela)
  wakeLock?.release().catch(() => {})
})
</script>

<template>
  <q-page class="column bg-grey-2 relative-position">
    <!-- dispositivo inativo -->
    <div v-if="!ativo" class="col column flex-center text-center q-pa-xl">
      <q-icon name="gpp_bad" color="negative" size="120px" />
      <div class="text-h4 text-weight-bold text-grey-9 q-mt-lg">Dispositivo inativo</div>
      <div class="text-h6 text-weight-light text-grey-7 q-mt-md">
        Peça ao gerente para ativar este dispositivo.
      </div>
      <q-btn flat class="q-mt-xl" color="primary" icon="home" label="Voltar" :to="{ path: '/' }" />
    </div>

    <!-- dispositivo que não é o totem no cadastro -->
    <div v-else-if="!habilitado" class="col column flex-center text-center q-pa-xl">
      <q-icon name="confirmation_number" color="grey-5" size="120px" />
      <div class="text-h4 text-weight-bold text-grey-9 q-mt-lg">
        Dispositivo não habilitado como totem de senhas
      </div>
      <div class="text-h6 text-weight-light text-grey-7 q-mt-md">
        Peça ao Administrador para habilitar este dispositivo no cadastro dele.
      </div>
      <q-btn flat class="q-mt-xl" color="primary" icon="home" label="Voltar" :to="{ path: '/' }" />
    </div>

    <!-- o setor do dispositivo não tem fila -->
    <div v-else-if="semFila" class="col column flex-center text-center q-pa-xl">
      <q-icon name="confirmation_number" color="grey-5" size="120px" />
      <div class="text-h4 text-weight-bold text-grey-9 q-mt-lg">
        O setor {{ sAtendimento.totem.setor }} não tem fila de senhas
      </div>
      <div class="text-h6 text-weight-light text-grey-7 q-mt-md">
        Peça ao Administrador para trocar o setor no cadastro deste dispositivo.
      </div>
      <q-btn flat class="q-mt-xl" color="primary" icon="home" label="Voltar" :to="{ path: '/' }" />
    </div>

    <template v-else>
      <!-- cabeçalho: o setor numa linha só, como no Gertec -->
      <div class="relative-position q-px-xl q-pt-sm text-center">
        <div class="text-subtitle1 text-grey-7">
          {{ sAtendimento.totem?.setor || formataCodigo(sSinc.pdv.coddispositivoperfil) }}
        </div>
        <div class="absolute-top-right q-pa-xs">
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            :icon="$q.fullscreen.isActive ? 'fullscreen_exit' : 'fullscreen'"
            @click="alternarTelaCheia"
          >
            <q-tooltip>{{
              $q.fullscreen.isActive ? 'Sair da tela cheia' : 'Tela cheia'
            }}</q-tooltip>
          </q-btn>
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            :icon="sSinc.fazNegocio ? 'point_of_sale' : 'phonelink_setup'"
            :to="{ path: '/' }"
          >
            <q-tooltip>{{ sSinc.fazNegocio ? 'Voltar ao PDV' : 'Meu Dispositivo' }}</q-tooltip>
          </q-btn>
        </div>
      </div>

      <q-banner v-if="!online" class="bg-red-6 text-white q-mx-lg q-mt-md rounded-borders">
        <template #avatar><q-icon name="wifi_off" /></template>
        Sem internet: a senha não está saindo. Chame o atendente.
      </q-banner>

      <!-- a senha que acabou de sair -->
      <div v-if="senha" class="col column flex-center text-center q-pa-lg">
        <div class="text-h5 text-grey-7">Sua senha</div>
        <div
          class="text-weight-bold text-grey-10"
          :style="{ fontSize: compacto ? '80px' : '120px', lineHeight: 1.1 }"
        >
          {{ senha.senha }}
        </div>
        <div class="text-h5 text-weight-medium text-primary">{{ senha.descricao }}</div>
        <img
          v-if="qr"
          :src="qr"
          :class="compacto ? 'q-mt-sm' : 'q-mt-lg'"
          :style="{ width: compacto ? '150px' : '220px', height: compacto ? '150px' : '220px' }"
        />
        <div v-if="senha.fila === 'retirada'" class="text-subtitle1 text-grey-8 q-mt-sm">
          Leia o QR com a câmera do celular para acompanhar a sua vez
        </div>
        <div v-else class="text-subtitle1 text-grey-8 q-mt-sm">
          Ganhe tempo e desconto: leia o QR com a câmera do celular e adiante seu pedido enquanto
          espera.
        </div>
        <div class="text-body1 text-grey-7 q-mt-md">
          Pegue o papel da senha logo abaixo. Se ele não saiu, anote o número ou tire uma foto desta
          tela.
        </div>
        <q-btn
          unelevated
          color="primary"
          size="lg"
          class="q-px-xl"
          :class="compacto ? 'q-mt-md' : 'q-mt-xl'"
          :label="`Pronto (${restante})`"
          @click="fecharSenha"
        />
      </div>

      <!-- o "Vim buscar": os 4 últimos números do celular, depois os prontos que batem -->
      <div v-else-if="buscando" class="col column flex-center q-pa-lg">
        <template v-if="!prontos">
          <div
            class="text-weight-bold text-grey-9 text-center"
            :class="compacto ? 'text-h5' : 'text-h4'"
          >
            Digite os 4 últimos números do seu celular
          </div>
          <div class="text-body1 text-grey-7 q-mt-sm text-center">
            O celular que você deixou no pedido
          </div>
          <div class="row q-gutter-md justify-center" :class="compacto ? 'q-my-md' : 'q-my-lg'">
            <q-card
              v-for="i in 4"
              :key="i"
              flat
              bordered
              class="column flex-center text-weight-bold text-grey-10"
              :class="i === digitos.length + 1 ? 'bg-blue-1' : 'bg-white'"
              :style="{
                width: compacto ? '56px' : '72px',
                height: compacto ? '64px' : '84px',
                fontSize: compacto ? '36px' : '48px',
              }"
            >
              {{ digitos[i - 1] || '' }}
            </q-card>
          </div>
          <div class="row q-col-gutter-md" style="width: 100%; max-width: 420px">
            <div v-for="d in ['1', '2', '3', '4', '5', '6', '7', '8', '9']" :key="d" class="col-4">
              <q-btn
                unelevated
                color="white"
                text-color="grey-10"
                class="full-width text-h4"
                :style="{ height: compacto ? '56px' : '72px' }"
                :label="d"
                :disable="procurando"
                @click="digitar(d)"
              />
            </div>
            <div class="col-4">
              <q-btn
                flat
                color="grey-8"
                class="full-width"
                :style="{ height: compacto ? '56px' : '72px' }"
                icon="arrow_back"
                label="Voltar"
                :disable="procurando"
                @click="fecharBusca"
              />
            </div>
            <div class="col-4">
              <q-btn
                unelevated
                color="white"
                text-color="grey-10"
                class="full-width text-h4"
                :style="{ height: compacto ? '56px' : '72px' }"
                label="0"
                :disable="procurando"
                @click="digitar('0')"
              />
            </div>
            <div class="col-4">
              <q-btn
                flat
                color="grey-8"
                class="full-width"
                :style="{ height: compacto ? '56px' : '72px' }"
                icon="backspace"
                :disable="procurando || !digitos.length"
                @click="apagar"
              />
            </div>
          </div>
          <q-btn
            flat
            color="primary"
            size="lg"
            :class="compacto ? 'q-mt-sm' : 'q-mt-lg'"
            label="Não deixei celular no pedido"
            :disable="procurando"
            @click="emitir('retirada')"
          />
        </template>

        <template v-else>
          <div
            class="text-weight-bold text-grey-9 text-center"
            :class="compacto ? 'text-h5 q-mb-md' : 'text-h4 q-mb-xl'"
          >
            Toque no seu serviço
          </div>
          <div class="row q-col-gutter-lg full-width justify-center" style="max-width: 1200px">
            <div v-for="p in prontos" :key="p.codatendimento" class="col-12 col-sm-4">
              <q-card
                flat
                bordered
                class="cursor-pointer full-height q-pa-lg text-center"
                :class="{ 'no-pointer-events': emitindo }"
                v-ripple
                @click="emitir('retirada', p.codatendimento)"
              >
                <q-icon name="shopping_bag" color="orange-8" :size="compacto ? '48px' : '64px'" />
                <div class="text-h4 text-weight-bold text-grey-10 q-mt-md">{{ p.nome }}</div>
                <div v-if="p.valor !== null" class="text-h5 text-grey-8 q-mt-sm">
                  R$ {{ formataNumero(p.valor) }}
                </div>
                <div v-else-if="p.whatsapp" class="text-h6 text-grey-7 q-mt-sm">
                  Pedido pelo WhatsApp
                </div>
              </q-card>
            </div>
          </div>
          <div class="row q-gutter-md justify-center" :class="compacto ? 'q-mt-md' : 'q-mt-xl'">
            <q-btn
              flat
              color="grey-8"
              size="lg"
              icon="arrow_back"
              label="Digitar de novo"
              @click="redigitar"
            />
            <q-btn
              flat
              color="primary"
              size="lg"
              label="O meu não está aqui"
              @click="emitir('retirada')"
            />
          </div>
        </template>
      </div>

      <!-- o pedido pelo celular: as vantagens, os passos e o QR da loja, como no Gertec -->
      <div
        v-else-if="pedido && qrPedido"
        class="col row items-center justify-center no-wrap q-pa-lg"
      >
        <div class="q-mr-xl">
          <div class="text-weight-bold text-teal" :class="compacto ? 'text-h4' : 'text-h3'">
            Ganhe tempo e desconto
          </div>
          <div class="q-mt-sm">
            <q-chip
              icon="schedule"
              color="teal-1"
              text-color="teal"
              size="lg"
              class="text-weight-bold q-ml-none"
              label="Menos espera"
            />
            <q-chip
              icon="local_offer"
              color="teal-1"
              text-color="teal"
              size="lg"
              class="text-weight-bold"
              label="Com desconto"
            />
          </div>
          <div class="text-h6 text-weight-bold text-grey-8 q-mt-md">
            Para imprimir PDFs e fotos:
          </div>
          <div class="row items-center no-wrap q-mt-sm">
            <q-avatar color="teal" text-color="white" size="40px" class="text-weight-bold">
              1
            </q-avatar>
            <div class="text-h6 text-weight-regular text-grey-9 q-ml-md">
              Leia o QR Code com o celular
            </div>
          </div>
          <div class="row items-center no-wrap q-mt-sm">
            <q-avatar color="teal" text-color="white" size="40px" class="text-weight-bold">
              2
            </q-avatar>
            <div class="text-h6 text-weight-regular text-grey-9 q-ml-md">
              Envie seus PDFs e fotos
            </div>
          </div>
          <div class="row items-center no-wrap q-mt-sm">
            <q-avatar color="teal" text-color="white" size="40px" class="text-weight-bold">
              3
            </q-avatar>
            <div class="text-h6 text-weight-regular text-grey-9 q-ml-md">
              Escolha o papel, a cor e monte suas fotos do seu jeito
            </div>
          </div>
          <div class="row items-center no-wrap q-mt-sm">
            <q-avatar color="teal" text-color="white" size="40px" class="text-weight-bold">
              4
            </q-avatar>
            <div class="text-h6 text-weight-regular text-grey-9 q-ml-md">
              Seu pedido chega adiantado
            </div>
          </div>
        </div>
        <div class="column items-center">
          <img
            :src="qrPedido"
            :style="{ width: compacto ? '260px' : '340px', height: compacto ? '260px' : '340px' }"
          />
          <q-btn
            unelevated
            color="primary"
            size="lg"
            class="q-px-xl q-mt-md"
            :label="`Voltar (${restantePedido})`"
            @click="fecharPedido"
          />
        </div>
      </div>

      <!-- as filas -->
      <div v-else class="col column flex-center q-pa-lg">
        <div
          class="text-weight-bold text-grey-9 text-center"
          :class="compacto ? 'text-h4 q-mb-md' : 'text-h3 q-mb-xl'"
        >
          Toque para pegar a sua senha
        </div>
        <!-- a largura fica no div de fora: o full-width na própria grade anula o recuo do
        q-col-gutter e desloca os cards para a direita -->
        <div class="full-width" style="max-width: 1200px">
          <div class="row q-col-gutter-lg justify-center">
            <div class="col-12 col-sm-4">
              <q-card
                flat
                bordered
                class="cursor-pointer full-height q-pa-lg text-center"
                :class="{ 'no-pointer-events': emitindo }"
                v-ripple
                @click="emitir('preferencial')"
              >
                <q-icon name="accessible" color="deep-purple" :size="compacto ? '64px' : '96px'" />
                <div class="text-h4 text-weight-bold text-deep-purple q-mt-md">Preferencial</div>
                <div
                  class="text-grey-8 q-mt-sm"
                  :class="compacto ? 'text-body1' : 'text-h6 text-weight-regular'"
                >
                  Idosos, gestantes, criança de colo e pessoas com deficiência
                </div>
              </q-card>
            </div>
            <div class="col-12 col-sm-4">
              <q-card
                flat
                bordered
                class="cursor-pointer full-height q-pa-lg text-center"
                :class="{ 'no-pointer-events': emitindo }"
                v-ripple
                @click="emitir('normal')"
              >
                <q-icon
                  name="confirmation_number"
                  color="primary"
                  :size="compacto ? '64px' : '96px'"
                />
                <div class="text-h4 text-weight-bold text-primary q-mt-md">Normal</div>
                <div
                  class="text-grey-8 q-mt-sm"
                  :class="compacto ? 'text-body1' : 'text-h6 text-weight-regular'"
                >
                  Todos os outros atendimentos
                </div>
              </q-card>
            </div>
            <div class="col-12 col-sm-4">
              <q-card
                flat
                bordered
                class="cursor-pointer full-height q-pa-lg text-center"
                :class="{ 'no-pointer-events': emitindo }"
                v-ripple
                @click="abrirBusca"
              >
                <q-icon name="shopping_bag" color="orange-8" :size="compacto ? '64px' : '96px'" />
                <div class="text-h4 text-weight-bold text-orange-8 q-mt-md">Vim buscar</div>
                <div
                  class="text-grey-8 q-mt-sm"
                  :class="compacto ? 'text-body1' : 'text-h6 text-weight-regular'"
                >
                  O seu serviço já está pronto
                </div>
              </q-card>
            </div>
            <!-- o pedido pelo celular: numa linha inteira da mesma grade, para as bordas alinharem.
          Só aparece com o QR do servidor e abre a explicação -->
            <div v-if="qrPedido" class="col-12">
              <q-card
                flat
                bordered
                class="cursor-pointer row items-center no-wrap q-pa-lg"
                :class="{ 'no-pointer-events': emitindo }"
                v-ripple
                @click="abrirPedido"
              >
                <q-icon name="smartphone" color="teal" :size="compacto ? '64px' : '96px'" />
                <div class="col q-ml-lg">
                  <div class="text-h4 text-weight-bold text-teal">Ganhe tempo e desconto</div>
                  <div
                    class="text-grey-8 q-mt-sm"
                    :class="compacto ? 'text-body1' : 'text-h6 text-weight-regular'"
                  >
                    Impressões de PDFs e fotos ficam mais rápidas e baratas por aqui
                  </div>
                </div>
                <div class="column items-end q-ml-md">
                  <q-chip
                    icon="schedule"
                    color="teal-1"
                    text-color="teal"
                    size="lg"
                    class="text-weight-bold"
                    label="Menos espera"
                  />
                  <q-chip
                    icon="local_offer"
                    color="teal-1"
                    text-color="teal"
                    size="lg"
                    class="text-weight-bold"
                    label="Com desconto"
                  />
                </div>
                <q-icon name="chevron_right" color="teal" size="48px" class="q-ml-sm" />
              </q-card>
            </div>
          </div>
        </div>
      </div>
    </template>

    <q-inner-loading :showing="emitindo || procurando" dark color="white" size="96px" />
  </q-page>
</template>
