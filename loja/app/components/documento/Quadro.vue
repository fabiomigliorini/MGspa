<script setup lang="ts">
// O quadro da assinatura desenhada com o dedo. Quem usa lê a assinatura em SVG com svg(); o
// v-model:vazio diz se já tem traço.
//
// girado: o quadro está desenhado de lado (90 graus no sentido do relógio), para assinar com o
// celular deitado mesmo com a rotação da tela travada. O dedo chega nas coordenadas da tela e o
// ponto se converte para as do quadro.
// mouse: no computador, o quadro é mais alto e o texto fala do mouse em vez do dedo.
const props = defineProps<{ girado?: boolean, mouse?: boolean }>()

const vazio = defineModel<boolean>('vazio', { default: true })

// a tinta e o papel do quadro: fixos, também no modo escuro, como a assinatura sai no PDF
const TINTA = '#212121'
const PAPEL = '#ffffff'

const canvas = useTemplateRef<HTMLCanvasElement>('canvas')
const tracos: [number, number][][] = []
let tracoAtual: [number, number][] | null = null

function desenhar() {
  const c = canvas.value
  const ctx = c?.getContext('2d')
  if (!c || !ctx) return
  ctx.fillStyle = PAPEL
  ctx.fillRect(0, 0, c.width, c.height)
  ctx.lineWidth = 2
  ctx.lineCap = 'round'
  ctx.lineJoin = 'round'
  ctx.strokeStyle = TINTA
  for (const t of tracos) {
    const [primeiro] = t
    if (!primeiro) continue
    ctx.beginPath()
    t.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)))
    // o toque sem arrastar vira um ponto
    if (t.length === 1) ctx.lineTo(primeiro[0] + 0.5, primeiro[1] + 0.5)
    ctx.stroke()
  }
  vazio.value = !tracos.length
}

function ponto(e: PointerEvent): [number, number] {
  const r = canvas.value!.getBoundingClientRect()
  if (props.girado) return [Math.round(e.clientY - r.top), Math.round(r.right - e.clientX)]
  return [Math.round(e.clientX - r.left), Math.round(e.clientY - r.top)]
}

function inicio(e: PointerEvent) {
  canvas.value?.setPointerCapture(e.pointerId)
  tracoAtual = [ponto(e)]
  tracos.push(tracoAtual)
  desenhar()
}

function move(e: PointerEvent) {
  if (!tracoAtual) return
  tracoAtual.push(ponto(e))
  desenhar()
}

function fim() {
  tracoAtual = null
}

function limpar() {
  tracos.length = 0
  desenhar()
}

function svg(): string {
  const c = canvas.value!
  const caminhos = tracos
    .map(t => 'M' + t.map(([x, y]) => `${x} ${y}`).join(' L'))
    .map(d => `<path d="${d}"/>`)
    .join('')
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${c.width} ${c.height}">`
    + `<g fill="none" stroke="${TINTA}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">`
    + caminhos
    + '</g></svg>'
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
  <div class="flex flex-col">
    <div class="flex items-center justify-between gap-2 mb-1">
      <p class="text-sm text-muted">
        Assine com o {{ mouse ? 'mouse' : 'dedo' }} no quadro
      </p>
      <UTooltip text="Limpar">
        <UButton
          icon="i-lucide-eraser"
          color="neutral"
          variant="ghost"
          aria-label="Limpar"
          @click="limpar"
        />
      </UTooltip>
    </div>
    <canvas
      ref="canvas"
      class="w-full rounded-lg ring ring-default touch-none"
      :class="girado ? 'flex-1 min-h-0' : mouse ? 'h-60' : 'h-45'"
      @pointerdown.prevent="inicio"
      @pointermove.prevent="move"
      @pointerup="fim"
      @pointercancel="fim"
      @pointerleave="fim"
    />
  </div>
</template>
