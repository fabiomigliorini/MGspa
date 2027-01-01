<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useQuasar } from 'quasar'
import { formataHora, formataDataCompleta, formataCodigo } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import MgInput from '@components/MgInput.vue'
import {
  GESTOS,
  carregarHuman,
  cumpriuGesto,
  deFrente,
  fotografar,
  medirRosto,
} from '@components/midia/rosto.js'
import { pontoStore } from 'stores/ponto'
import { sincronizacaoStore } from 'stores/sincronizacao'

import { notifyError } from '@components/notify'
// Bater o ponto no aparelho da loja (TASK-313): a câmera fica ligada, escondida atrás da tela de
// espera e sem ler rosto, para não reconhecer quem só passa na frente (TASK-369); a pessoa toca
// na tela e ela aparece, procurando o rosto por até 20 s. Ligada desde o começo, o toque não
// espera a câmera abrir. Quem reconhece é o servidor (TASK-396): a Human daqui só guia a pessoa
// (o rosto de frente, no tamanho e no lugar certos) e a foto vai para a API, que diz quem é e
// sorteia um gesto. A pessoa confirma o nome, faz o gesto (o servidor confere na foto) e bate.
// Não reconhecido, bate com o usuário e a senha do sistema (a foto da câmera vai junto, para o RH
// conferir). A hora da batida é a do servidor; sem internet, não bate e avisa.

const $q = useQuasar()
const sPonto = pontoStore()
const sSinc = sincronizacaoStore()

const INTERVALO = 400 // entre uma leitura da câmera e a próxima
const INTERVALO_GESTO = 100 // no gesto, lê mais quadros: a foto vai assim que ele aparece
const ESPERA_NAO_RECONHECIDO = 2500
const ESPERA_AJUSTE = 1200 // a foto recusada (perto demais, gesto pequeno): o tempo de ler a dica
const TEMPO_GESTO = 20000
const TEMPO_LEITURA = 20000 // lendo sem reconhecer ninguém: para de ler e volta à espera
const TEMPO_CONFIRMAR = 15000
const TEMPO_FEITO = 3000
const TEMPO_LOCALIZACAO = 5 * 60 * 1000

const ativo = computed(() => !!sSinc.pdv.coddispositivoperfil && !sSinc.pdv.inativo)
// só bate o dispositivo que o Administrador habilitou (tbldispositivo.ponto); sem resposta do servidor,
// segue, e a API recusa a batida se não estiver habilitado
const habilitado = computed(() => sPonto.aparelho?.ponto !== false)

// ---- relógio (o do servidor, com os segundos: Portaria 671, Anexo IX, item 3) ----
const agora = ref(new Date())
const hora = computed(() => formataHora(agora.value, true))
const data = computed(() => formataDataCompleta(agora.value))

// ---- internet ----
const online = ref(navigator.onLine)
const ficouOnline = () => (online.value = true)
const ficouOffline = () => (online.value = false)

// ---- localização do aparelho (vai na batida; sem ela, a batida entra assim mesmo) ----
const posicao = ref({ latitude: null, longitude: null, precisao: null })
const localizar = async () => {
  try {
    const pos = await sSinc.localizarDispositivo()
    posicao.value = {
      latitude: pos.coords.latitude,
      longitude: pos.coords.longitude,
      precisao: pos.coords.accuracy,
    }
  } catch {
    // fica a última posição
  }
}

// ---- câmera ----
const video = ref(null)
const cameraPronta = ref(false)
const erroCamera = ref(null)
let stream = null
// a câmera abrindo: quem precisa da foto espera por ela
let abrindo = null
// desligada enquanto abria (saiu da tela no meio): o que chegar depois é descartado
let querCamera = false

const abrirStream = async () => {
  erroCamera.value = null
  let s = null
  try {
    s = await navigator.mediaDevices.getUserMedia({
      audio: false,
      video: { facingMode: { ideal: 'user' }, width: { ideal: 1280 }, height: { ideal: 720 } },
    })
    if (!querCamera) {
      s.getTracks().forEach((t) => t.stop())
      return
    }
    stream = s
    video.value.srcObject = s
    await video.value.play()
    if (stream === s) cameraPronta.value = true
  } catch (e) {
    if (!querCamera || (s && stream !== s)) return
    erroCamera.value =
      e?.name === 'NotAllowedError'
        ? 'O navegador não deixou usar a câmera. Libere no cadeado da barra de endereço.'
        : 'Não consegui abrir a câmera.'
  }
}

// a abertura que foi desligada no meio não deixa câmera: quem ainda quer abre de novo
const ligarCamera = async () => {
  querCamera = true
  while (abrindo) await abrindo
  if (stream || !querCamera) return
  abrindo = abrirStream().finally(() => (abrindo = null))
  await abrindo
}

const desligarCamera = () => {
  querCamera = false
  stream?.getTracks().forEach((t) => t.stop())
  stream = null
  if (video.value) video.value.srcObject = null
  cameraPronta.value = false
}

// a foto de quem bate com senha: o quadro da câmera agora, em jpeg
const fotoDaCamera = () =>
  new Promise((resolve) => {
    const v = video.value
    if (!cameraPronta.value || !v?.videoWidth) return resolve(null)
    const canvas = document.createElement('canvas')
    canvas.width = v.videoWidth
    canvas.height = v.videoHeight
    canvas.getContext('2d').drawImage(v, 0, 0, canvas.width, canvas.height)
    canvas.toBlob((blob) => resolve(blob), 'image/jpeg', 0.9)
  })

// ---- reconhecimento ----
// carregando | espera (câmera desligada) | procurando | gesto | confirmar | feito
const estado = ref('carregando')
const humanPronta = ref(false)
const erroHuman = ref(null)
const dica = ref('Olhe para a câmera')
// o reconhecido: o nome, a foto e o desafio (o gesto sorteado e o código dele)
const pessoa = ref(null)
const batida = ref(null)
// a foto do gesto indo para o servidor
const conferindo = ref(false)
// as medidas da cabeça na foto que reconheceu: o gesto se mede contra ela
let base = null
// muda a cada volta à espera: a leitura de antes que responder depois é descartada
let rodada = 0
let pausaAte = 0
let timerLoop = null
let timerEstado = null
let montado = false

const carregarReconhecimento = async () => {
  erroHuman.value = null
  try {
    await carregarHuman()
    humanPronta.value = true
  } catch {
    erroHuman.value = 'Não consegui carregar o reconhecimento do rosto. Bata com usuário e senha.'
  }
}

// a Human guarda o modelo que não baixou e não tenta de novo: só a tela recarregada baixa outra vez
const recarregar = () => window.location.reload()

const limpar = () => {
  clearTimeout(timerEstado)
  rodada++
  pessoa.value = null
  batida.value = null
  conferindo.value = false
  base = null
}

// a câmera continua ligada, escondida e sem ler
const voltarAEspera = () => {
  limpar()
  estado.value = 'espera'
}

// o toque na tela de espera: mostra a câmera e procura o rosto por até TEMPO_LEITURA (se ela
// não abriu ao entrar na tela, tenta de novo aqui)
const abrirCamera = async () => {
  if (estado.value !== 'espera' || !humanPronta.value) return
  limpar()
  estado.value = 'procurando'
  dica.value = 'Abrindo a câmera…'
  pausaAte = 0
  timerEstado = setTimeout(voltarAEspera, TEMPO_LEITURA)
  await ligarCamera()
  if (estado.value === 'procurando' && cameraPronta.value) dica.value = 'Olhe para a câmera'
}

// a foto recusada pelo servidor: a dica e a pausa antes da próxima
const recusada = (e, padrao) => {
  pausaAte = Date.now() + ESPERA_AJUSTE
  dica.value = extrairErro(e, padrao)
}

const procurar = async () => {
  const minha = rodada
  const valendo = () => estado.value === 'procurando' && rodada === minha
  const r = await medirRosto(video.value)
  if (!valendo()) return
  if (r.rostos === 0) {
    dica.value = 'Olhe para a câmera'
    return
  }
  if (r.rostos > 1) {
    dica.value = 'Um de cada vez, por favor'
    return
  }
  if (r.enquadramento) {
    dica.value = r.enquadramento
    return
  }
  if (!deFrente(r.medidas)) {
    dica.value = 'Olhe de frente para a câmera'
    return
  }
  dica.value = 'Reconhecendo…'
  try {
    const foto = await fotografar(video.value)
    const achado = await sPonto.reconhecer(foto)
    if (!valendo()) return
    base = r.medidas
    pessoa.value = achado
    pedirGesto()
  } catch (e) {
    if (!valendo()) return
    if (e?.response?.status === 422) {
      // perto demais, sem prova de vida, sem rosto: a mensagem do servidor diz o que fazer
      recusada(e, 'Olhe para a câmera')
      return
    }
    pausaAte = Date.now() + ESPERA_NAO_RECONHECIDO
    dica.value =
      e?.response?.status === 404
        ? 'Não reconheci. Tente de novo ou bata com usuário e senha.'
        : extrairErro(e, 'Não consegui falar com o servidor.')
  }
}

// o gesto: a foto vai quando a Human vê a cabeça virada para o lado pedido; o servidor confere e,
// conferido, a tela pede para confirmar
const fazerGesto = async () => {
  const minha = rodada
  const valendo = () => estado.value === 'gesto' && rodada === minha
  const r = await medirRosto(video.value)
  if (!valendo()) return
  if (r.rostos > 1) {
    dica.value = 'Um de cada vez, por favor'
    return
  }
  // virando, a Human pode perder o rosto por um instante: espera o próximo quadro
  if (r.rostos === 0 || !r.medidas) return
  if (r.enquadramento) {
    dica.value = r.enquadramento
    return
  }
  if (!cumpriuGesto(pessoa.value.gesto, base, r.medidas)) return
  conferindo.value = true
  try {
    const foto = await fotografar(video.value)
    await sPonto.gesto(pessoa.value.desafio, foto)
    if (!valendo()) return
    estado.value = 'confirmar'
    clearTimeout(timerEstado)
    timerEstado = setTimeout(voltarAEspera, TEMPO_CONFIRMAR)
  } catch (e) {
    if (!valendo()) return
    const motivo = e?.response?.data?.motivo
    if (e?.response?.status === 422 && ['gesto', 'afastar', 'vivo', 'semrosto'].includes(motivo)) {
      // o gesto ainda pequeno, a foto ruim: a dica e a próxima foto
      recusada(e, 'Faça o gesto de novo')
      return
    }
    // o tempo acabou, o rosto mudou: começa de novo
    avisarErro(e, 'Não consegui conferir o gesto.')
    voltarAEspera()
  } finally {
    conferindo.value = false
  }
}

const ler = async () => {
  if (
    !['procurando', 'gesto'].includes(estado.value) ||
    !humanPronta.value ||
    !cameraPronta.value ||
    !online.value ||
    Date.now() < pausaAte ||
    dialogSenha.value
  ) {
    return
  }
  if (estado.value === 'procurando') await procurar()
  else await fazerGesto()
}

const loop = async () => {
  try {
    await ler()
  } catch (e) {
    console.error(e)
  }
  if (montado) timerLoop = setTimeout(loop, estado.value === 'gesto' ? INTERVALO_GESTO : INTERVALO)
}

const mostrarFeito = (ret) => {
  limpar()
  batida.value = ret
  estado.value = 'feito'
  new Audio('/sucesso.mp3').play().catch(() => {})
  timerEstado = setTimeout(voltarAEspera, TEMPO_FEITO)
}

const avisarErro = (e, padrao) => {
  new Audio('/erro.mp3').play().catch(() => {})
  notifyError(e, padrao, { timeout: 6000 })
}

// reconhecido: o nome e o gesto sorteado, que o servidor confere na foto da câmera (TASK-396)
const pedirGesto = () => {
  clearTimeout(timerEstado)
  dica.value = ''
  pausaAte = 0
  estado.value = 'gesto'
  timerEstado = setTimeout(() => {
    avisarErro(null, 'Não percebi o gesto. Toque na tela para bater o ponto de novo.')
    voltarAEspera()
  }, TEMPO_GESTO)
}

// o gesto conferido e o nome confirmado: bate
const bater = async () => {
  if (estado.value !== 'confirmar' || !pessoa.value || sPonto.salvando) return
  clearTimeout(timerEstado)
  try {
    const ret = await sPonto.bater({ desafio: pessoa.value.desafio, ...posicao.value })
    mostrarFeito(ret)
  } catch (e) {
    avisarErro(e, 'Não consegui registrar o ponto.')
    voltarAEspera()
  }
}

// ---- batida com usuário e senha ----
const dialogSenha = ref(false)
const usuario = ref('')
const senha = ref('')

// a foto que vai junto da batida é da câmera, sem ler rosto (se ela não abriu, tenta de novo)
const abrirSenha = () => {
  limpar()
  estado.value = 'espera'
  usuario.value = ''
  senha.value = ''
  dialogSenha.value = true
  ligarCamera()
}

const baterComSenha = async () => {
  if (sPonto.salvando) return
  try {
    while (abrindo) await abrindo
    const foto = await fotoDaCamera()
    const ret = await sPonto.baterComSenha({
      usuario: usuario.value,
      senha: senha.value,
      foto,
      ...posicao.value,
    })
    dialogSenha.value = false
    mostrarFeito(ret)
  } catch (e) {
    avisarErro(e, 'Não consegui registrar o ponto.')
  } finally {
    senha.value = ''
  }
}

const fecharSenha = () => {
  usuario.value = ''
  senha.value = ''
  if (estado.value !== 'feito') voltarAEspera()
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

let timerRelogio = null
let timerLocalizacao = null

onMounted(async () => {
  if (!ativo.value) return
  montado = true
  window.addEventListener('online', ficouOnline)
  window.addEventListener('offline', ficouOffline)
  document.addEventListener('visibilitychange', aoVoltarATela)
  manterTelaAcesa()
  timerRelogio = setInterval(() => (agora.value = new Date(Date.now() + sPonto.diferenca)), 250)
  try {
    await sPonto.carregarAparelho()
  } catch (e) {
    avisarErro(e, 'Não consegui falar com o servidor.')
  }
  if (!habilitado.value) return
  localizar()
  timerLocalizacao = setInterval(localizar, TEMPO_LOCALIZACAO)
  ligarCamera()
  await carregarReconhecimento()
  if (estado.value === 'carregando') estado.value = 'espera'
  loop()
})

onUnmounted(() => {
  montado = false
  clearTimeout(timerLoop)
  clearTimeout(timerEstado)
  clearInterval(timerRelogio)
  clearInterval(timerLocalizacao)
  window.removeEventListener('online', ficouOnline)
  window.removeEventListener('offline', ficouOffline)
  document.removeEventListener('visibilitychange', aoVoltarATela)
  wakeLock?.release().catch(() => {})
  desligarCamera()
})
</script>

<template>
  <q-page class="column bg-grey-2">
    <!-- dispositivo inativo -->
    <div v-if="!ativo" class="col column flex-center text-center q-pa-xl">
      <q-icon name="gpp_bad" color="negative" size="120px" />
      <div class="text-h4 text-weight-bold text-grey-9 q-mt-lg">Dispositivo inativo</div>
      <div class="text-h6 text-weight-light text-grey-7 q-mt-md">
        Peça ao gerente para ativar este dispositivo.
      </div>
      <q-btn flat class="q-mt-xl" color="primary" icon="home" label="Voltar" :to="{ path: '/' }" />
    </div>

    <!-- dispositivo sem o ponto habilitado no cadastro -->
    <div v-else-if="!habilitado" class="col column flex-center text-center q-pa-xl">
      <q-icon name="how_to_reg" color="grey-5" size="120px" />
      <div class="text-h4 text-weight-bold text-grey-9 q-mt-lg">
        Dispositivo não habilitado para o ponto
      </div>
      <div class="text-h6 text-weight-light text-grey-7 q-mt-md">
        Peça ao Administrador para habilitar este dispositivo no cadastro dele.
      </div>
      <q-btn flat class="q-mt-xl" color="primary" icon="home" label="Voltar" :to="{ path: '/' }" />
    </div>

    <template v-else>
      <!-- cabeçalho: o aparelho e o relógio -->
      <div class="row items-center q-px-lg q-pt-md">
        <div class="col">
          <div class="text-subtitle1 text-grey-8">
            {{ sPonto.aparelho?.apelido || formataCodigo(sSinc.pdv.coddispositivoperfil) }}
          </div>
          <div class="text-caption text-grey-6">{{ sPonto.aparelho?.filial }}</div>
        </div>
        <div class="text-right">
          <div class="text-h3 text-weight-bold text-grey-9">{{ hora }}</div>
          <div class="text-caption text-grey-7">{{ data }}</div>
        </div>
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          class="q-ml-md"
          :icon="$q.fullscreen.isActive ? 'fullscreen_exit' : 'fullscreen'"
          @click="alternarTelaCheia"
        >
          <q-tooltip>{{ $q.fullscreen.isActive ? 'Sair da tela cheia' : 'Tela cheia' }}</q-tooltip>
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

      <q-banner v-if="!online" class="bg-red-6 text-white q-mx-lg q-mt-md rounded-borders">
        <template #avatar><q-icon name="wifi_off" /></template>
        Sem internet: o ponto não está sendo registrado. Avise o gerente.
      </q-banner>

      <!-- a câmera, com o que está acontecendo por cima: ocupa a altura livre da tela, na proporção
           da foto (3:4); na tela mais estreita que isso, ocupa a largura toda -->
      <div class="col column no-wrap items-center q-pa-lg">
        <div class="col relative-position full-width">
          <div class="absolute-full row justify-center">
            <div
              class="relative-position bg-grey-10 overflow-hidden rounded-borders full-height"
              style="aspect-ratio: 3 / 4; min-width: min(100%, 320px); max-width: 100%"
            >
              <video
                ref="video"
                autoplay
                playsinline
                muted
                class="absolute-full fit"
                style="object-fit: cover; transform: scaleX(-1)"
              />

              <!-- a Human ainda carregando (também na espera, ao fechar a janela da senha antes) -->
              <div
                v-if="
                  estado === 'carregando' || (estado === 'espera' && !humanPronta && !erroHuman)
                "
                class="absolute-full column flex-center bg-white text-grey-7"
              >
                <q-spinner size="48px" />
                <div class="text-subtitle1 q-mt-md">Preparando o reconhecimento…</div>
              </div>

              <!-- espera: a câmera escondida, sem ler, e o cartão inteiro é o botão (TASK-369) -->
              <div
                v-else-if="estado === 'espera' && erroHuman"
                class="absolute-full column flex-center bg-white text-center q-pa-lg"
              >
                <q-icon name="face_retouching_off" color="grey-5" size="120px" />
                <div class="text-h6 text-grey-8 q-mt-md">{{ erroHuman }}</div>
                <q-btn
                  flat
                  color="primary"
                  icon="refresh"
                  label="Tentar de novo"
                  class="q-mt-md"
                  @click="recarregar"
                />
              </div>
              <div
                v-else-if="estado === 'espera'"
                v-ripple
                class="absolute-full column flex-center bg-white text-center cursor-pointer q-pa-lg"
                @click="abrirCamera"
              >
                <q-icon name="face" color="primary" size="160px" />
                <div class="text-h4 text-weight-bold text-grey-9 q-mt-md">
                  Toque para bater o ponto
                </div>
              </div>

              <!-- o gesto conferido: confirma o nome. A foto ocupa o card inteiro e a faixa do nome e dos
               botões fica por cima, embaixo: os botões aparecem sempre, sem rolar -->
              <div v-else-if="estado === 'confirmar' && pessoa" class="absolute-full bg-white">
                <!-- o rosto é a foto do termo, 3:4, de pé (TASK-361) -->
                <q-img v-if="pessoa.foto" :src="pessoa.foto" fit="cover" no-spinner class="fit">
                  <template #error>
                    <div class="absolute-full column flex-center bg-grey-4 text-grey-7">
                      <q-icon name="person" size="160px" />
                    </div>
                  </template>
                </q-img>
                <div v-else class="fit column flex-center bg-grey-4 text-grey-7">
                  <q-icon name="person" size="160px" />
                </div>
                <div
                  class="absolute-bottom text-center q-pa-md"
                  style="background: rgba(238, 238, 238, 0.7)"
                >
                  <div class="text-h4 text-weight-bold text-grey-9">{{ pessoa.nome }}</div>
                  <div class="row q-col-gutter-sm q-mt-xs">
                    <div class="col-6">
                      <q-btn
                        unelevated
                        padding="md sm"
                        color="primary"
                        icon="how_to_reg"
                        label="Confirmar"
                        class="full-width"
                        :loading="sPonto.salvando"
                        @click="bater"
                      />
                    </div>
                    <div class="col-6">
                      <q-btn
                        unelevated
                        padding="md sm"
                        color="negative"
                        icon="close"
                        label="Cancelar"
                        class="full-width"
                        :disable="sPonto.salvando"
                        @click="voltarAEspera"
                      />
                    </div>
                  </div>
                </div>
              </div>

              <!-- registrado -->
              <div
                v-else-if="estado === 'feito' && batida"
                class="absolute-full column no-wrap bg-white scroll-y"
              >
                <div class="q-my-auto column no-wrap items-center text-center q-pa-lg">
                  <q-icon name="check_circle" color="positive" size="120px" />
                  <div class="text-h4 text-weight-bold text-grey-9 q-mt-md">{{ batida.nome }}</div>
                  <div class="text-h2 text-weight-bold text-positive q-mt-sm">
                    {{ batida.hora }}
                  </div>
                  <div class="text-subtitle1 text-grey-7 q-mt-sm">
                    <!-- o toque duplo: o servidor devolve a batida de antes, com o mesmo NSR -->
                    {{ batida.repetida ? 'Esse ponto já estava registrado' : 'Ponto registrado' }}
                    · NSR {{ String(batida.nsr).padStart(9, '0') }}
                  </div>
                  <div class="text-caption text-grey-6 q-mt-xs">
                    O comprovante fica no Meu Painel e vai por e-mail.
                  </div>
                  <q-btn
                    unelevated
                    size="lg"
                    color="primary"
                    label="Continuar"
                    class="q-mt-xl"
                    @click="voltarAEspera"
                  />
                </div>
              </div>

              <!-- reconhecido: a câmera à mostra, o nome e o gesto sorteado, por até TEMPO_GESTO -->
              <div
                v-else-if="estado === 'gesto' && pessoa"
                class="absolute-bottom column items-center text-white text-center q-pa-md bg-black"
                style="opacity: 0.8"
              >
                <div class="text-h4 text-weight-bold">{{ pessoa.nome }}</div>
                <div class="row items-center no-wrap q-mt-sm">
                  <q-spinner v-if="conferindo" size="40px" class="q-mr-sm" />
                  <q-icon v-else :name="GESTOS[pessoa.gesto]?.icone" size="40px" class="q-mr-sm" />
                  <div class="text-h5">{{ GESTOS[pessoa.gesto]?.texto }}</div>
                </div>
                <div v-if="erroCamera || dica" class="text-h6 text-weight-regular q-mt-sm">
                  {{ erroCamera || dica }}
                </div>
                <q-btn flat color="white" label="Cancelar" class="q-mt-sm" @click="voltarAEspera" />
              </div>

              <!-- procurando: a câmera à mostra, lendo por até TEMPO_LEITURA -->
              <div
                v-else-if="estado === 'procurando'"
                class="absolute-bottom row items-center justify-center text-white text-h6 q-pa-md bg-black"
                style="opacity: 0.7"
              >
                {{ erroCamera || dica }}
                <q-btn flat color="white" label="Cancelar" class="q-ml-md" @click="voltarAEspera" />
              </div>
            </div>
          </div>
        </div>

        <q-btn
          flat
          color="grey-8"
          icon="password"
          label="Bater com usuário e senha"
          class="q-mt-lg"
          :disable="estado === 'feito' || sPonto.salvando"
          @click="abrirSenha"
        />
      </div>
    </template>

    <!-- batida com usuário e senha -->
    <q-dialog v-model="dialogSenha" @hide="fecharSenha">
      <q-card flat style="width: 400px; max-width: 90vw">
        <q-form @submit.prevent="baterComSenha">
          <q-item-label header class="text-h6">Bater com usuário e senha</q-item-label>
          <q-separator inset />
          <q-card-section>
            <div class="text-caption text-grey-7 q-mb-md">
              Use o mesmo usuário e senha do Meu Painel. Sua foto vai junto, para o RH conferir.
            </div>
            <div class="row q-col-gutter-md">
              <div class="col-12">
                <MgInput
                  v-model="usuario"
                  label="Usuário"
                  autofocus
                  autocomplete="off"
                  autocapitalize="off"
                  :rules="[(v) => !!v || 'Informe o usuário']"
                />
              </div>
              <div class="col-12">
                <MgInput
                  v-model="senha"
                  label="Senha"
                  type="password"
                  autocomplete="off"
                  :rules="[(v) => !!v || 'Informe a senha']"
                />
              </div>
            </div>
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn
              flat
              type="submit"
              label="Bater o ponto"
              color="primary"
              :loading="sPonto.salvando"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>
