<script setup>
import { nextTick, onMounted, ref } from 'vue'

// Quadro da assinatura desenhada com o dedo: cientes da escala e do ponto (doc-10) e os
// documentos assinados no celular (TASK-337).
// O pai lê a assinatura em SVG com svg(); vazio diz se já tem traço.
//
// girado: o quadro ocupa a janela de tela cheia desenhada de lado (90 graus no sentido do
// relógio), para assinar com o celular deitado mesmo com a rotação da tela travada (documentos,
// TASK-337). O dedo chega nas coordenadas da tela e o ponto se converte para as do quadro.

const props = defineProps({
  girado: { type: Boolean, default: false },
})

const vazio = defineModel('vazio', { type: Boolean, default: true })

const canvas = ref(null)
const tracos = ref([])
let tracoAtual = null

const desenhar = () => {
  const c = canvas.value
  if (!c) return
  const ctx = c.getContext('2d')
  ctx.clearRect(0, 0, c.width, c.height)
  ctx.lineWidth = 2
  ctx.lineCap = 'round'
  ctx.lineJoin = 'round'
  ctx.strokeStyle = '#212121'
  for (const t of tracos.value) {
    ctx.beginPath()
    t.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)))
    if (t.length === 1) ctx.lineTo(t[0][0] + 0.5, t[0][1] + 0.5)
    ctx.stroke()
  }
  vazio.value = !tracos.value.length
}

const ponto = (e) => {
  const r = canvas.value.getBoundingClientRect()
  if (props.girado) return [Math.round(e.clientY - r.top), Math.round(r.right - e.clientX)]
  return [Math.round(e.clientX - r.left), Math.round(e.clientY - r.top)]
}

const inicio = (e) => {
  canvas.value.setPointerCapture(e.pointerId)
  tracoAtual = [ponto(e)]
  tracos.value.push(tracoAtual)
  desenhar()
}

const move = (e) => {
  if (!tracoAtual) return
  tracoAtual.push(ponto(e))
  desenhar()
}

const fim = () => {
  tracoAtual = null
}

const limpar = () => {
  tracos.value = []
  desenhar()
}

const svg = () => {
  const c = canvas.value
  const caminhos = tracos.value
    .map((t) => 'M' + t.map(([x, y]) => `${x} ${y}`).join(' L'))
    .map((d) => `<path d="${d}"/>`)
    .join('')
  return (
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${c.width} ${c.height}">` +
    `<g fill="none" stroke="#212121" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">` +
    caminhos +
    '</g></svg>'
  )
}

onMounted(async () => {
  await nextTick()
  const c = canvas.value
  if (!c) return
  c.width = c.clientWidth
  c.height = c.clientHeight
  limpar()
})

defineExpose({ svg, limpar })
</script>

<template>
  <div :class="girado ? 'column no-wrap' : ''">
    <div class="row items-center q-mb-xs">
      <div class="text-caption text-grey-7">Assine com o dedo no quadro</div>
      <q-space />
      <q-btn flat dense round size="sm" color="grey-7" icon="backspace" @click="limpar()">
        <q-tooltip>Limpar</q-tooltip>
      </q-btn>
    </div>
    <canvas
      ref="canvas"
      class="full-width rounded-borders bg-grey-1"
      :class="girado ? 'col' : ''"
      :style="girado ? 'min-height: 0; touch-action: none' : 'height: 180px; touch-action: none'"
      @pointerdown.prevent="inicio"
      @pointermove.prevent="move"
      @pointerup="fim"
      @pointercancel="fim"
      @pointerleave="fim"
    />
  </div>
</template>
