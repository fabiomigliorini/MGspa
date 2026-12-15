<script setup>
// Tela de corte da montagem de fotos (TASK-324): a moldura fica parada no meio, na proporção
// pedida, e a foto corre por baixo dela (arrastar; aproximar com dois dedos ou com a barra). A
// foto sempre cobre a moldura: nunca sobra borda nem distorce. O recorte volta normalizado
// (x, y, w, h de 0 a 1 sobre a foto inteira) no v-model:corte.
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'
import Konva from 'konva'

const props = defineProps({
  // a prévia da foto (HTMLImageElement)
  imagem: { type: Object, required: true },
  // largura ÷ altura da moldura
  proporcao: { type: Number, required: true },
  // mostra o botão de girar a moldura (quem usa troca a proporção e o recorte)
  podeGirar: { type: Boolean, default: false },
  altura: { type: Number, default: 360 },
})
const corte = defineModel('corte', { type: Object, required: true })
const emit = defineEmits(['girar'])

const ZOOM_MAXIMO = 5
const caixa = ref(null)
// 1 = a foto do menor tamanho que ainda cobre a moldura
const zoom = ref(1)

let stage = null
let layer = null
let foto = null
let moldura = { x: 0, y: 0, w: 0, h: 0 }
let escalaMinima = 1
let observador = null

const limitar = (pos) => ({
  x: Math.min(moldura.x, Math.max(moldura.x + moldura.w - foto.width(), pos.x)),
  y: Math.min(moldura.y, Math.max(moldura.y + moldura.h - foto.height(), pos.y)),
})

const salvar = () => {
  const iw = props.imagem.naturalWidth
  const ih = props.imagem.naturalHeight
  const s = foto.width() / iw
  const w = Math.min(1, moldura.w / (iw * s))
  const h = Math.min(1, moldura.h / (ih * s))
  corte.value = {
    x: Math.min(1 - w, Math.max(0, (moldura.x - foto.x()) / (iw * s))),
    y: Math.min(1 - h, Math.max(0, (moldura.y - foto.y()) / (ih * s))),
    w,
    h,
  }
}

// aproxima mantendo parado o ponto do centro (o meio da moldura ou o meio dos dois dedos)
const aplicarZoom = (z, centro = null) => {
  if (!foto) return
  z = Math.min(ZOOM_MAXIMO, Math.max(1, z))
  zoom.value = z
  const c = centro || { x: moldura.x + moldura.w / 2, y: moldura.y + moldura.h / 2 }
  const antes = foto.width() / props.imagem.naturalWidth
  const depois = escalaMinima * z
  const px = (c.x - foto.x()) / antes
  const py = (c.y - foto.y()) / antes
  foto.size({
    width: props.imagem.naturalWidth * depois,
    height: props.imagem.naturalHeight * depois,
  })
  foto.position(limitar({ x: c.x - px * depois, y: c.y - py * depois }))
  layer.batchDraw()
  salvar()
}

const montar = () => {
  if (!caixa.value) return
  const W = caixa.value.clientWidth
  const H = props.altura
  if (!W) return
  if (!stage) {
    stage = new Konva.Stage({ container: caixa.value, width: W, height: H })
    layer = new Konva.Layer()
    stage.add(layer)
    ouvirDedos()
  } else {
    stage.size({ width: W, height: H })
    layer.destroyChildren()
  }

  // a moldura: o maior retângulo da proporção, com folga em volta
  const folga = 16
  const maxW = W - 2 * folga
  const maxH = H - 2 * folga
  let w = maxW
  let h = w / props.proporcao
  if (h > maxH) {
    h = maxH
    w = h * props.proporcao
  }
  moldura = { x: (W - w) / 2, y: (H - h) / 2, w, h }

  const iw = props.imagem.naturalWidth
  const ih = props.imagem.naturalHeight
  escalaMinima = Math.max(w / iw, h / ih)
  const c = corte.value
  const s = Math.max(escalaMinima, Math.min(w / (c.w * iw), h / (c.h * ih)))
  zoom.value = Math.min(ZOOM_MAXIMO, s / escalaMinima)

  foto = new Konva.Image({
    image: props.imagem,
    width: iw * s,
    height: ih * s,
    draggable: true,
    dragBoundFunc: limitar,
  })
  foto.position(limitar({ x: moldura.x - c.x * iw * s, y: moldura.y - c.y * ih * s }))
  foto.on('dragend', salvar)
  layer.add(foto)

  // fora da moldura, escurecido
  const sombra = { fill: 'rgba(0, 0, 0, 0.6)', listening: false }
  layer.add(new Konva.Rect({ x: 0, y: 0, width: W, height: moldura.y, ...sombra }))
  layer.add(
    new Konva.Rect({
      x: 0,
      y: moldura.y + h,
      width: W,
      height: H - moldura.y - h,
      ...sombra,
    }),
  )
  layer.add(new Konva.Rect({ x: 0, y: moldura.y, width: moldura.x, height: h, ...sombra }))
  layer.add(
    new Konva.Rect({
      x: moldura.x + w,
      y: moldura.y,
      width: W - moldura.x - w,
      height: h,
      ...sombra,
    }),
  )
  layer.add(
    new Konva.Rect({
      x: moldura.x,
      y: moldura.y,
      width: w,
      height: h,
      stroke: 'white',
      strokeWidth: 2,
      listening: false,
    }),
  )
  layer.batchDraw()
  salvar()
}

// dois dedos aproximam; a roda do mouse também
let pinca = null
const ouvirDedos = () => {
  const noPalco = (t) => {
    const r = caixa.value.getBoundingClientRect()
    return { x: t.clientX - r.left, y: t.clientY - r.top }
  }
  stage.on('touchmove', (e) => {
    const toques = e.evt.touches
    if (toques.length !== 2) return
    e.evt.preventDefault()
    const a = noPalco(toques[0])
    const b = noPalco(toques[1])
    const distancia = Math.hypot(a.x - b.x, a.y - b.y)
    const centro = { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }
    if (!pinca) {
      foto.stopDrag()
      foto.draggable(false)
      pinca = { distancia, zoom: zoom.value }
      return
    }
    aplicarZoom((pinca.zoom * distancia) / pinca.distancia, centro)
  })
  stage.on('touchend touchcancel', (e) => {
    if (pinca && e.evt.touches.length < 2) {
      pinca = null
      foto.draggable(true)
    }
  })
  stage.on('wheel', (e) => {
    e.evt.preventDefault()
    aplicarZoom(zoom.value * (e.evt.deltaY < 0 ? 1.1 : 1 / 1.1), stage.getPointerPosition())
  })
}

watch(() => [props.imagem, props.proporcao, props.altura], montar)

onMounted(() => {
  montar()
  observador = new ResizeObserver(() => {
    if (stage && caixa.value.clientWidth !== stage.width()) montar()
  })
  observador.observe(caixa.value)
})

onBeforeUnmount(() => {
  observador?.disconnect()
  stage?.destroy()
})
</script>

<template>
  <div>
    <div
      ref="caixa"
      class="bg-grey-10 rounded-borders overflow-hidden"
      :style="{ height: `${altura}px`, touchAction: 'none' }"
    />
    <div class="row items-center no-wrap q-mt-sm q-px-sm">
      <q-icon name="zoom_out" color="grey-7" size="sm" />
      <q-slider
        :model-value="zoom"
        :min="1"
        :max="ZOOM_MAXIMO"
        :step="0.01"
        class="q-mx-md"
        aria-label="Aproximar a foto"
        @update:model-value="aplicarZoom"
      />
      <q-icon name="zoom_in" color="grey-7" size="sm" />
    </div>
    <div class="row items-center justify-between">
      <div class="text-caption text-grey-7">Arraste a foto para enquadrar</div>
      <q-btn
        v-if="podeGirar"
        flat
        no-caps
        color="primary"
        icon="crop_rotate"
        label="Girar a moldura"
        @click="emit('girar')"
      />
    </div>
  </div>
</template>
