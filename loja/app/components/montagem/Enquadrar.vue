<script setup lang="ts">
// Enquadrar: a moldura fica parada no meio, na proporção da vaga do ponto de vista da foto, e a
// foto corre por baixo. Aproxima pela barra, pela pinça ou pela roda do mouse. A foto sempre
// cobre a moldura: nunca sobra borda nem distorce. Pronto devolve o recorte novo.
import Konva from 'konva'

const props = defineProps<{
  foto: FotoLida | null
  // largura ÷ altura da moldura
  proporcao: number
  corte: CorteFoto
}>()

const aberto = defineModel<boolean>('open', { required: true })

const emit = defineEmits<{ pronto: [CorteFoto] }>()

const ZOOM_MAXIMO = 5
// a folga em volta da moldura, em px
const FOLGA = 16

const area = useTemplateRef<HTMLDivElement>('area')
const { width: larguraArea } = useElementSize(area)
const { height: alturaTela } = useWindowSize()
const altura = computed(() => Math.round(Math.min(420, alturaTela.value * 0.55)))

const zoom = ref(1)
let corte: CorteFoto = props.corte
let palco: Konva.Stage | null = null
let imagem: Konva.Image | null = null
let moldura = { x: 0, y: 0, w: 1, h: 1 }
let escalaMinima = 1
let pinca: { distancia: number, zoom: number } | null = null

const limita = (v: number, min: number, max: number) => Math.min(max, Math.max(min, v))

function tamanhoDaFoto() {
  return { iw: props.foto!.previa.naturalWidth, ih: props.foto!.previa.naturalHeight }
}

// a posição que mantém a foto cobrindo a moldura inteira
function limitarPosicao(x: number, y: number) {
  const { iw, ih } = tamanhoDaFoto()
  const s = escalaMinima * zoom.value
  return {
    x: limita(x, moldura.x + moldura.w - iw * s, moldura.x),
    y: limita(y, moldura.y + moldura.h - ih * s, moldura.y)
  }
}

function gravar() {
  if (!imagem) return
  const { iw, ih } = tamanhoDaFoto()
  const s = escalaMinima * zoom.value
  const w = Math.min(1, moldura.w / (iw * s))
  const h = Math.min(1, moldura.h / (ih * s))
  corte = {
    x: limita((moldura.x - imagem.x()) / (iw * s), 0, 1 - w),
    y: limita((moldura.y - imagem.y()) / (ih * s), 0, 1 - h),
    w,
    h
  }
}

// o ponto do centro fica parado na tela ao aproximar
function aplicarZoom(novo: number, cx: number, cy: number) {
  if (!imagem) return
  const { iw, ih } = tamanhoDaFoto()
  const antes = escalaMinima * zoom.value
  zoom.value = limita(novo, 1, ZOOM_MAXIMO)
  const s = escalaMinima * zoom.value
  imagem.size({ width: iw * s, height: ih * s })
  imagem.position(limitarPosicao(cx - (cx - imagem.x()) * (s / antes), cy - (cy - imagem.y()) * (s / antes)))
  imagem.getLayer()?.batchDraw()
  gravar()
}

function zoomDaBarra(v: number | undefined) {
  if (typeof v === 'number') aplicarZoom(v, moldura.x + moldura.w / 2, moldura.y + moldura.h / 2)
}

function desmontar() {
  palco?.destroy()
  palco = null
  imagem = null
  pinca = null
}

// a foto começa no recorte que já tinha: o canto do recorte no canto da moldura
function montar() {
  desmontar()
  const el = area.value
  const W = larguraArea.value
  const H = altura.value
  if (!el || !props.foto || W < 2 * FOLGA + 10) return
  const { iw, ih } = tamanhoDaFoto()
  const cabeL = W - 2 * FOLGA
  const cabeA = H - 2 * FOLGA
  const mw = Math.min(cabeL, cabeA * props.proporcao)
  const mh = mw / props.proporcao
  moldura = { x: (W - mw) / 2, y: (H - mh) / 2, w: mw, h: mh }
  escalaMinima = Math.max(mw / iw, mh / ih)
  const s0 = Math.max(escalaMinima, Math.min(mw / (corte.w * iw), mh / (corte.h * ih)))
  zoom.value = Math.min(ZOOM_MAXIMO, s0 / escalaMinima)
  const s = escalaMinima * zoom.value

  palco = new Konva.Stage({ container: el, width: W, height: H })
  const camada = new Konva.Layer()
  palco.add(camada)
  imagem = new Konva.Image({
    image: props.foto.previa,
    width: iw * s,
    height: ih * s,
    draggable: true,
    dragBoundFunc: pos => limitarPosicao(pos.x, pos.y)
  })
  imagem.position(limitarPosicao(moldura.x - corte.x * iw * s, moldura.y - corte.y * ih * s))
  imagem.on('dragend', gravar)
  camada.add(imagem)

  // fora da moldura, escurecido; a moldura com o contorno branco
  const sombra = { fill: 'rgba(0, 0, 0, 0.6)', listening: false }
  const m = moldura
  camada.add(
    new Konva.Rect({ x: 0, y: 0, width: W, height: m.y, ...sombra }),
    new Konva.Rect({ x: 0, y: m.y + m.h, width: W, height: H - m.y - m.h, ...sombra }),
    new Konva.Rect({ x: 0, y: m.y, width: m.x, height: m.h, ...sombra }),
    new Konva.Rect({ x: m.x + m.w, y: m.y, width: W - m.x - m.w, height: m.h, ...sombra }),
    new Konva.Rect({ x: m.x, y: m.y, width: m.w, height: m.h, stroke: '#ffffff', strokeWidth: 2, listening: false })
  )

  palco.on('wheel', (e) => {
    e.evt.preventDefault()
    const p = palco!.getPointerPosition()
    if (p) aplicarZoom(e.evt.deltaY < 0 ? zoom.value * 1.1 : zoom.value / 1.1, p.x, p.y)
  })
  // a pinça: o arrasto fica suspenso enquanto há dois dedos
  palco.on('touchmove', (e) => {
    const toques = e.evt.touches
    if (toques.length < 2 || !imagem) return
    e.evt.preventDefault()
    if (imagem.isDragging()) imagem.stopDrag()
    imagem.draggable(false)
    const caixa = el.getBoundingClientRect()
    const a = { x: toques[0]!.clientX - caixa.left, y: toques[0]!.clientY - caixa.top }
    const b = { x: toques[1]!.clientX - caixa.left, y: toques[1]!.clientY - caixa.top }
    const distancia = Math.hypot(a.x - b.x, a.y - b.y)
    if (!pinca) pinca = { distancia, zoom: zoom.value }
    else aplicarZoom((pinca.zoom * distancia) / pinca.distancia, (a.x + b.x) / 2, (a.y + b.y) / 2)
  })
  palco.on('touchend touchcancel', (e) => {
    if (e.evt.touches.length < 2) {
      pinca = null
      imagem?.draggable(true)
    }
  })
  gravar()
}

watch(aberto, (a) => {
  if (a) corte = props.corte
  else desmontar()
})

watch([area, larguraArea, altura, () => props.foto, () => props.proporcao], () => {
  if (aberto.value) montar()
}, { flush: 'post' })

onBeforeUnmount(desmontar)

function pronto() {
  emit('pronto', { ...corte })
  aberto.value = false
}
</script>

<template>
  <UModal
    v-model:open="aberto"
    title="Enquadrar"
    :ui="{ content: 'max-w-[600px]', footer: 'justify-end' }"
  >
    <template #body>
      <div class="space-y-3">
        <div
          ref="area"
          class="w-full touch-none overflow-hidden rounded-lg bg-inverted"
          :style="{ height: `${altura}px` }"
        />
        <div class="flex items-center gap-3">
          <UIcon
            name="i-lucide-zoom-out"
            class="size-5 shrink-0 text-muted"
          />
          <USlider
            :model-value="zoom"
            :min="1"
            :max="ZOOM_MAXIMO"
            :step="0.01"
            aria-label="Aproximar a foto"
            class="flex-1"
            @update:model-value="zoomDaBarra"
          />
          <UIcon
            name="i-lucide-zoom-in"
            class="size-5 shrink-0 text-muted"
          />
        </div>
        <p class="text-center text-sm text-muted">
          Arraste a foto para enquadrar
        </p>
      </div>
    </template>
    <template #footer>
      <UButton
        label="Cancelar"
        color="neutral"
        variant="ghost"
        tabindex="-1"
        @click="aberto = false"
      />
      <UButton
        label="Pronto"
        @click="pronto"
      />
    </template>
  </UModal>
</template>
