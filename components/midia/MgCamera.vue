<script setup>
import { onBeforeUnmount, ref } from 'vue'

// Janela da câmera (TASK-82): mostra a webcam (no celular, de preferência a câmera de trás) e
// tira a foto. Base da midia: não sabe de API. A foto sai em `foto(blob)`, em jpeg; o botão
// Carregar foto emite `carregar`, e quem chama abre a escolha de arquivo no mesmo clique (o
// navegador só abre a escolha de arquivo dentro de um clique). Para saber antes de abrir se o
// aparelho tem câmera, @components/midia/camera.js.
defineProps({
  modelValue: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'foto', 'carregar'])

const video = ref(null)
const erro = ref(null)
const pronta = ref(false)
const cameras = ref([])
const indiceCamera = ref(0)

let stream = null
// cada ligar() é uma sessão: a câmera que chega depois de fechar a janela (ou de trocar de
// câmera) é desligada na hora, para a luz da câmera não ficar acesa
let sessao = 0

function pararStream() {
  stream?.getTracks().forEach((t) => t.stop())
  stream = null
  if (video.value) video.value.srcObject = null
}

function mensagem(e) {
  switch (e?.name) {
    case 'NotAllowedError':
      return 'O navegador não deixou usar a câmera. Libere no cadeado da barra de endereço, ou carregue uma foto.'
    case 'NotFoundError':
      return 'Nenhuma câmera encontrada. Carregue uma foto.'
    case 'NotReadableError':
      return 'A câmera está em uso por outro programa.'
    default:
      return 'Não consegui abrir a câmera.'
  }
}

async function ligar(deviceId = null) {
  const minha = ++sessao
  pararStream()
  erro.value = null
  pronta.value = false
  const tamanho = { width: { ideal: 1920 }, height: { ideal: 1080 } }
  try {
    const s = await navigator.mediaDevices.getUserMedia({
      audio: false,
      video: deviceId
        ? { deviceId: { exact: deviceId }, ...tamanho }
        : { facingMode: { ideal: 'environment' }, ...tamanho },
    })
    if (minha !== sessao) {
      s.getTracks().forEach((t) => t.stop())
      return
    }
    stream = s
    video.value.srcObject = s
    await video.value.play()
    pronta.value = true
    // com a permissão dada, a lista vem com todas as câmeras (para o Trocar de câmera)
    const dispositivos = await navigator.mediaDevices.enumerateDevices()
    cameras.value = dispositivos.filter((d) => d.kind === 'videoinput')
    const atual = s.getVideoTracks()[0]?.getSettings().deviceId
    const i = cameras.value.findIndex((c) => c.deviceId === atual)
    if (i >= 0) indiceCamera.value = i
  } catch (e) {
    if (minha === sessao) erro.value = mensagem(e)
  }
}

function desligar() {
  sessao++
  pararStream()
  pronta.value = false
}

function trocarCamera() {
  if (cameras.value.length < 2) return
  indiceCamera.value = (indiceCamera.value + 1) % cameras.value.length
  ligar(cameras.value[indiceCamera.value].deviceId)
}

function tirar() {
  const v = video.value
  if (!pronta.value || !v?.videoWidth) return
  const canvas = document.createElement('canvas')
  canvas.width = v.videoWidth
  canvas.height = v.videoHeight
  canvas.getContext('2d').drawImage(v, 0, 0, canvas.width, canvas.height)
  canvas.toBlob((blob) => blob && emit('foto', blob), 'image/jpeg', 0.92)
}

onBeforeUnmount(desligar)
</script>

<template>
  <q-dialog
    :model-value="modelValue"
    @update:model-value="emit('update:modelValue', $event)"
    @show="ligar()"
    @hide="desligar"
  >
    <q-card flat style="width: 600px; max-width: 90vw">
      <q-item-label header class="text-h6 row items-center no-wrap">
        Tirar foto
        <q-space />
        <q-btn
          v-if="cameras.length > 1"
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="cameraswitch"
          @click="trocarCamera"
        >
          <q-tooltip>Trocar de câmera</q-tooltip>
        </q-btn>
      </q-item-label>
      <q-separator inset />
      <q-card-section>
        <div
          class="relative-position bg-grey-10 overflow-hidden rounded-borders"
          style="height: min(380px, 55vh)"
        >
          <video
            ref="video"
            autoplay
            playsinline
            muted
            class="full-width full-height"
            style="object-fit: contain"
          />
          <div v-if="erro" class="absolute-full flex flex-center text-white text-center q-pa-md">
            {{ erro }}
          </div>
          <div v-else-if="!pronta" class="absolute-full flex flex-center">
            <q-spinner color="white" size="md" />
          </div>
        </div>
      </q-card-section>
      <q-separator inset />
      <q-card-actions>
        <q-btn
          flat
          icon="photo_library"
          label="Carregar foto"
          color="grey-8"
          @click="emit('carregar')"
        />
        <q-space />
        <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
        <q-btn flat label="Tirar" color="primary" :disable="!pronta" @click="tirar" />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
