<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { api } from 'src/services/api'
import {
  GESTOS,
  carregarHuman,
  cumpriuGesto,
  deFrente,
  fotografar,
  medirRosto,
} from '@components/midia/rosto.js'

// O desafio da selfie (TASK-320), na câmera da frente deste aparelho: olhar para a câmera, os
// gestos que o servidor sorteou, um de cada vez e na ordem, e olhar de novo. Quem confere é o
// servidor (TASK-396): a cada passo a tela manda uma foto, e o servidor lê o rosto, a prova de
// vida e o gesto e diz o próximo passo (ou o que faltou). A Human daqui só guia a pessoa (o rosto
// no tamanho e no lugar certos, o gesto feito) para a tela mandar a foto na hora certa. Serve à
// janela da confirmação (a câmera do próprio aparelho) e à página que o celular abre pelo QR
// code. Fala com a API só pelo código do desafio, sem login.
const props = defineProps({
  codigo: { type: String, required: true },
  gestos: { type: Array, required: true },
})
const emit = defineEmits(['confirmou', 'vencido'])

const TEMPO_GESTO = 20000
// a foto que o servidor recusou: espera um pouco antes da próxima, para a pessoa ler a dica
const PAUSA_RECUSA = 1000

const video = ref(null)
// carregando | lendo | enviando | confirmado | erro
const estado = ref('carregando')
// o passo de agora em passos: 0 é a frente, depois os gestos, e o último é a frente de novo
const indice = ref(0)
const dica = ref('')
const mensagem = ref('')
// recusado ou código inexistente: não adianta tentar de novo com este código
const semVolta = ref(false)

let stream = null
let rodando = false
// as medidas da foto de frente que o servidor aceitou: os gestos se medem contra ela
let base = null
let inicioPasso = 0
let pausaAte = 0

const passos = computed(() => ['frente', ...props.gestos, 'final'])
const passoAtual = computed(() => passos.value[indice.value])

const instrucao = computed(() => {
  switch (estado.value) {
    case 'carregando':
      return { icone: 'hourglass_empty', texto: 'Preparando a câmera…' }
    case 'confirmado':
      return { icone: 'check_circle', texto: 'Confirmado' }
    case 'erro':
      return { icone: 'error', texto: mensagem.value }
  }
  if (passoAtual.value === 'frente') return { icone: 'face', texto: 'Olhe de frente para a câmera' }
  if (passoAtual.value === 'final') {
    return { icone: 'face', texto: 'Olhe de frente para a câmera de novo' }
  }
  return GESTOS[passoAtual.value] || { icone: 'help', texto: passoAtual.value }
})

// o gesto i (0 é o primeiro) já passou; é o de agora
const feito = (i) => estado.value === 'confirmado' || indice.value > i + 1
const agora = (i) => estado.value !== 'confirmado' && indice.value === i + 1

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

const irPara = (i) => {
  indice.value = i
  inicioPasso = Date.now()
  estado.value = 'lendo'
}

const recomecar = () => {
  base = null
  dica.value = ''
  mensagem.value = ''
  semVolta.value = false
  pausaAte = 0
  irPara(0)
}

// o que o servidor disse da foto: confirmado, o próximo passo, ou o que faltou nela
const responder = async (dados, passo, medidas) => {
  if (dados.confirmado) {
    estado.value = 'confirmado'
    dica.value = ''
    await espera(700)
    emit('confirmou')
    return
  }
  if (dados.situacao === 'recusado') {
    falhar(dados.mensagem || 'O rosto não conferiu.', true)
    return
  }
  if (dados.mensagem) {
    // o servidor manda começar de novo (o rosto mudou, a prova de vida não passou) ou repetir
    // o passo (o gesto ainda pequeno, o rosto perto demais)
    dica.value = dados.mensagem
    pausaAte = Date.now() + PAUSA_RECUSA
    if (dados.passo === 'frente') {
      base = null
      irPara(0)
    } else {
      estado.value = 'lendo'
    }
    return
  }
  if (passo === 'frente') base = medidas
  dica.value = ''
  irPara(Math.max(0, passos.value.indexOf(dados.passo)))
}

// a foto do passo vai para o servidor conferir
const enviar = async (passo, medidas) => {
  estado.value = 'enviando'
  const foto = await fotografar(video.value)
  const dados = new FormData()
  dados.append('passo', passo)
  dados.append('foto', foto, 'selfie.jpg')
  try {
    const { data } = await api.post(`v1/rosto/confirmacao/${props.codigo}/quadro`, dados, {
      // o json padrão da instância faria o axios converter o FormData em JSON, sem a foto
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    await responder(data, passo, medidas)
  } catch (e) {
    const status = e?.response?.status
    const resposta = e?.response?.data || {}
    if (status === 422 && 'confirmado' in resposta) {
      // a foto que não deu: a mensagem e o que fazer
      await responder(resposta, passo, medidas)
    } else if (status === 409) {
      // já conferida (o mesmo pedido duas vezes): vale
      estado.value = 'confirmado'
      emit('confirmou')
    } else if (status === 410) {
      falhar(resposta.message || 'O código venceu.', true)
      emit('vencido')
    } else if (status === 404) {
      falhar(resposta.message || 'Este código não existe.', true)
    } else if (status === 422) {
      // recusado pelas tentativas, fotos demais para o código, aplicativo antigo
      falhar(resposta.message || 'O rosto não conferiu.', true)
    } else {
      falhar(resposta.message || 'Não consegui falar com o servidor. Tente de novo.')
    }
  }
}

// um quadro da câmera: a foto vai quando o rosto está bom e o passo, feito
const ler = async () => {
  if (estado.value !== 'lendo' || Date.now() < pausaAte) return
  const passo = passoAtual.value
  const gesto = passo !== 'frente' && passo !== 'final'
  if (gesto && Date.now() - inicioPasso > TEMPO_GESTO) {
    falhar('Não percebi o gesto. Vamos de novo.')
    return
  }
  const r = await medirRosto(video.value)
  if (estado.value !== 'lendo' || passoAtual.value !== passo) return
  if (r.rostos === 0) {
    // virando, a Human pode perder o rosto por um instante: no gesto, espera o próximo quadro
    if (!gesto) dica.value = 'Não estou vendo o rosto'
    return
  }
  if (r.rostos > 1) {
    dica.value = 'Só você na frente da câmera'
    return
  }
  if (r.enquadramento) {
    dica.value = r.enquadramento
    return
  }
  if (!r.medidas) return
  if (!gesto && !deFrente(r.medidas)) {
    dica.value = 'Olhe bem de frente'
    return
  }
  if (gesto && !cumpriuGesto(passo, base, r.medidas)) return
  await enviar(passo, r.medidas)
}

const rodar = async () => {
  while (rodando) {
    try {
      await ler()
    } catch (e) {
      console.error(e)
    }
    await espera(estado.value === 'lendo' && indice.value > 0 ? 30 : 150)
  }
}

onMounted(async () => {
  rodando = true
  try {
    await carregarHuman()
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
        :icon="feito(i) ? 'check' : GESTOS[g]?.icone"
        :color="feito(i) ? 'green-5' : agora(i) ? 'primary' : 'grey-4'"
        :text-color="feito(i) || agora(i) ? 'white' : 'grey-8'"
        :label="GESTOS[g]?.curto || g"
      />
    </div>

    <q-item>
      <q-item-section avatar>
        <q-spinner v-if="estado === 'enviando'" color="primary" size="32px" />
        <q-icon
          v-else
          :name="instrucao.icone"
          :color="estado === 'confirmado' ? 'green-6' : estado === 'erro' ? 'red-5' : 'primary'"
          size="32px"
        />
      </q-item-section>
      <q-item-section>
        <q-item-label class="text-h6">{{ instrucao.texto }}</q-item-label>
        <q-item-label v-if="dica && estado !== 'erro'" caption>{{ dica }}</q-item-label>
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
