<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { api } from 'src/services/api'
import {
  MODELO,
  carregarHuman,
  carregarOlhos,
  assinaturaDoRosto,
  medirRosto,
  semelhanca,
} from '@components/midia/rosto.js'

// O desafio da selfie (TASK-320), na câmera da frente deste aparelho: olhar para a câmera, os
// gestos que o servidor sorteou, um de cada vez e na ordem, e olhar de novo. A Human confere
// cada passo aqui; no fim, a assinatura do rosto vai para o servidor, que compara com o rosto
// da galeria da pessoa. Serve à janela da confirmação (a câmera do próprio aparelho) e à
// página que o celular abre pelo QR code. Fala com a API só pelo código do desafio, sem login.
const props = defineProps({
  codigo: { type: String, required: true },
  gestos: { type: Array, required: true },
  // manda junto a foto do fim do desafio: quem assina documento guarda a selfie no PDF, como
  // prova, com ou sem rosto marcado na galeria (TASK-337)
  foto: { type: Boolean, default: false },
})
const emit = defineEmits(['confirmou', 'vencido'])

const REAL_MIN = 0.5 // antispoof da Human: rosto de verdade, não foto de foto (o mesmo do ponto)
const VIVO_MIN = 0.5 // prova de vida da Human (o mesmo do ponto)
const FRENTE_MAX = 0.12 // de frente: o nariz quase no meio dos olhos
const VIRADA_MIN = 0.15 // virar o rosto: uns 25 graus
const LEVANTAR_MIN = 0.1 // levantar a cabeça: uns 15 graus
const FECHADO = 0.7 // piscar: os olhos abaixo de 70% da maior abertura vista no passo…
const ABERTO = 0.8 // …e abertos de novo
const MESMO_ROSTO = 0.55 // o rosto do fim é o mesmo do começo (a régua do servidor)
const TEMPO_GESTO = 20000

const PASSOS = {
  piscar: { icone: 'visibility_off', texto: 'Pisque os olhos devagar', curto: 'Piscar' },
  esquerda: { icone: 'arrow_back', texto: 'Vire o rosto para a sua esquerda', curto: 'Esquerda' },
  direita: { icone: 'arrow_forward', texto: 'Vire o rosto para a sua direita', curto: 'Direita' },
  cima: { icone: 'arrow_upward', texto: 'Levante a cabeça', curto: 'Levantar' },
}

const video = ref(null)
// carregando | frente | gesto | final | conferindo | confirmado | erro
const estado = ref('carregando')
const indice = ref(0)
const dica = ref('')
const mensagem = ref('')
// recusado ou código inexistente: não adianta tentar de novo com este código
const semVolta = ref(false)

let stream = null
let rodando = false
let base = null
let assinaturaInicio = null
let inicioGesto = 0
let fechou = false
// a maior abertura dos olhos no passo do piscar: a régua dele, medida com o modelo dos olhos (a
// do quadro de frente sai sem ele e não serve de comparação)
let aberto = 0

const gestoAtual = computed(() => props.gestos[indice.value])

const instrucao = computed(() => {
  switch (estado.value) {
    case 'carregando':
      return { icone: 'hourglass_empty', texto: 'Preparando a câmera…' }
    case 'frente':
      return { icone: 'face', texto: 'Olhe de frente para a câmera' }
    case 'gesto':
      return PASSOS[gestoAtual.value] || { icone: 'help', texto: gestoAtual.value }
    case 'final':
      return { icone: 'face', texto: 'Olhe de frente para a câmera de novo' }
    case 'conferindo':
      return { icone: 'hourglass_empty', texto: 'Conferindo…' }
    case 'confirmado':
      return { icone: 'check_circle', texto: 'Confirmado' }
    default:
      return { icone: 'error', texto: mensagem.value }
  }
})

const feito = (i) =>
  ['final', 'conferindo', 'confirmado'].includes(estado.value) ||
  (estado.value === 'gesto' && i < indice.value)

const espera = (ms) => new Promise((r) => setTimeout(r, ms))

const ligarCamera = async () => {
  try {
    stream = await navigator.mediaDevices.getUserMedia({
      audio: false,
      video: { facingMode: { ideal: 'user' }, width: { ideal: 640 }, height: { ideal: 480 } },
    })
    if (!rodando) {
      desligarCamera()
      return false
    }
    video.value.srcObject = stream
    await video.value.play()
    return true
  } catch (e) {
    falhar(
      e?.name === 'NotAllowedError'
        ? 'O navegador não deixou usar a câmera. Libere no cadeado da barra de endereço.'
        : 'Não consegui abrir a câmera.',
      true,
    )
    return false
  }
}

const desligarCamera = () => {
  stream?.getTracks().forEach((t) => t.stop())
  stream = null
}

const falhar = (texto, final = false) => {
  estado.value = 'erro'
  mensagem.value = texto
  semVolta.value = final
}

const recomecar = () => {
  base = null
  assinaturaInicio = null
  fechou = false
  aberto = 0
  indice.value = 0
  dica.value = ''
  mensagem.value = ''
  semVolta.value = false
  estado.value = 'frente'
}

const comecarGesto = () => {
  fechou = false
  aberto = 0
  dica.value = ''
  inicioGesto = Date.now()
  estado.value = 'gesto'
}

const cumpriu = (gesto, m) => {
  switch (gesto) {
    case 'piscar':
      aberto = Math.max(aberto, m.olhos)
      if (m.olhos < aberto * FECHADO) fechou = true
      return fechou && m.olhos > aberto * ABERTO
    case 'esquerda':
      return m.virada - base.virada >= VIRADA_MIN
    case 'direita':
      return base.virada - m.virada >= VIRADA_MIN
    case 'cima':
      return base.inclinacao - m.inclinacao >= LEVANTAR_MIN
    default:
      return false
  }
}

// o quadro da câmera como JPEG, sem o espelho da tela
const fotografar = () => {
  const v = video.value
  const canvas = document.createElement('canvas')
  canvas.width = v.videoWidth
  canvas.height = v.videoHeight
  canvas.getContext('2d').drawImage(v, 0, 0)
  return canvas.toDataURL('image/jpeg', 0.85)
}

const conferir = async (assinatura) => {
  const foto = props.foto ? fotografar() : undefined
  estado.value = 'conferindo'
  try {
    await api.post(`v1/rosto/confirmacao/${props.codigo}/desafio`, {
      assinatura,
      modelo: MODELO,
      foto,
    })
    estado.value = 'confirmado'
    await espera(700)
    emit('confirmou')
  } catch (e) {
    const status = e?.response?.status
    const dados = e?.response?.data || {}
    if (status === 409) {
      // já conferida (o mesmo pedido duas vezes): vale
      estado.value = 'confirmado'
      emit('confirmou')
    } else if (status === 410) {
      falhar(dados.message || 'O código venceu.', true)
      emit('vencido')
    } else if (status === 404) {
      falhar(dados.message || 'Este código não existe.', true)
    } else if (status === 422) {
      falhar(
        dados.mensagem || dados.message || 'O rosto não conferiu.',
        dados.situacao === 'recusado',
      )
    } else {
      falhar('Não consegui falar com o servidor. Tente de novo.')
    }
  }
}

// um quadro da câmera, conforme o passo
const ler = async () => {
  if (estado.value === 'frente' || estado.value === 'final') {
    const r = await assinaturaDoRosto(video.value)
    if (!['frente', 'final'].includes(estado.value)) return
    if (r.rostos === 0) {
      dica.value = 'Não estou vendo o rosto'
      return
    }
    if (r.rostos > 1) {
      dica.value = 'Só você na frente da câmera'
      return
    }
    if (!r.assinatura || !r.medidas || r.real < REAL_MIN || r.vivo < VIVO_MIN) {
      dica.value = 'Aproxime o rosto e procure um lugar com luz'
      return
    }
    if (Math.abs(r.medidas.virada) > FRENTE_MAX) {
      dica.value = 'Olhe bem de frente'
      return
    }
    if (estado.value === 'frente') {
      base = r.medidas
      assinaturaInicio = r.assinatura
      indice.value = 0
      comecarGesto()
      return
    }
    if (semelhanca(assinaturaInicio, r.assinatura) < MESMO_ROSTO) {
      falhar('O rosto mudou no meio. Vamos de novo.')
      return
    }
    await conferir(r.assinatura)
    return
  }
  if (estado.value === 'gesto') {
    if (Date.now() - inicioGesto > TEMPO_GESTO) {
      falhar('Não percebi o gesto. Vamos de novo.')
      return
    }
    const r = await medirRosto(video.value, { olhos: gestoAtual.value === 'piscar' })
    if (estado.value !== 'gesto') return
    if (r.rostos > 1) {
      falhar('Apareceu outro rosto. Vamos de novo.')
      return
    }
    // virando, a Human pode perder o rosto por um instante: espera o próximo quadro
    if (!r.medidas) return
    if (cumpriu(gestoAtual.value, r.medidas)) {
      if (indice.value + 1 < props.gestos.length) {
        indice.value++
        comecarGesto()
      } else {
        dica.value = ''
        estado.value = 'final'
      }
    }
  }
}

const rodar = async () => {
  while (rodando) {
    try {
      await ler()
    } catch (e) {
      console.error(e)
    }
    await espera(estado.value === 'gesto' ? 30 : 150)
  }
}

onMounted(async () => {
  rodando = true
  try {
    await carregarHuman()
    await carregarOlhos()
  } catch {
    falhar('Não consegui carregar o reconhecimento do rosto. Confira a internet.', true)
    return
  }
  if (!rodando || !(await ligarCamera())) return
  recomecar()
  rodar()
})

onBeforeUnmount(() => {
  rodando = false
  desligarCamera()
})

// outro desafio (o código venceu e a janela pediu outro): começa de novo
watch(
  () => props.codigo,
  () => {
    if (stream) recomecar()
  },
)
</script>

<template>
  <div class="column items-center q-gutter-y-md">
    <div
      class="relative-position rounded-borders overflow-hidden bg-black"
      style="width: 280px; height: 280px; max-width: 100%"
    >
      <video
        ref="video"
        autoplay
        playsinline
        muted
        class="absolute-full fit"
        style="object-fit: cover; transform: scaleX(-1)"
      />
      <div v-if="estado === 'carregando'" class="absolute-full flex flex-center">
        <q-spinner color="white" size="48px" />
      </div>
    </div>

    <div class="row justify-center q-gutter-sm">
      <q-chip
        v-for="(g, i) in gestos"
        :key="i"
        :icon="feito(i) ? 'check' : PASSOS[g]?.icone"
        :color="feito(i) ? 'green-5' : estado === 'gesto' && i === indice ? 'primary' : 'grey-4'"
        :text-color="feito(i) || (estado === 'gesto' && i === indice) ? 'white' : 'grey-8'"
        :label="PASSOS[g]?.curto || g"
      />
    </div>

    <q-item>
      <q-item-section avatar>
        <q-icon
          :name="instrucao.icone"
          :color="estado === 'confirmado' ? 'green-6' : estado === 'erro' ? 'red-5' : 'primary'"
          size="32px"
        />
      </q-item-section>
      <q-item-section>
        <q-item-label class="text-h6">{{ instrucao.texto }}</q-item-label>
        <q-item-label v-if="dica" caption>{{ dica }}</q-item-label>
      </q-item-section>
    </q-item>

    <q-btn
      v-if="estado === 'erro' && !semVolta"
      flat
      color="primary"
      label="Tentar de novo"
      @click="recomecar()"
    />
  </div>
</template>
