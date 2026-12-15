<script setup>
import { ref, onMounted, onBeforeUnmount, nextTick } from 'vue'

// A prévia de um arquivo do pedido de cópias (TASK-323/324), ao lado do que fazer com ele: a
// página do PDF, uma de cada vez, ou a foto. O pdf.js só carrega quando aparece um PDF.
// O clique na página abre o arquivo inteiro numa aba nova.

const props = defineProps({
  // a rota assinada do arquivo
  url: { type: String, default: null },
  // 'pdf' ou o tipo da imagem
  tipo: { type: String, default: 'pdf' },
  // a altura máxima da página na tela
  altura: { type: Number, default: 300 },
})

const caixa = ref(null)
const canvas = ref(null)
const pagina = ref(1)
const total = ref(0)
const carregando = ref(true)
const semPrevia = ref(false)

let documento = null
// no pdf.js 6 quem libera o documento é a tarefa que o abriu
let tarefa = null
let renderizando = null
let desmontado = false

const desenhar = async () => {
  if (!documento || !canvas.value || !caixa.value) return
  renderizando?.cancel()
  const folha = await documento.getPage(pagina.value)
  if (desmontado) return
  const base = folha.getViewport({ scale: 1 })
  // cabe na largura da caixa e na altura máxima
  const escala = Math.min(caixa.value.clientWidth / base.width, props.altura / base.height)
  const nitidez = window.devicePixelRatio || 1
  const viewport = folha.getViewport({ scale: escala * nitidez })
  canvas.value.width = Math.floor(viewport.width)
  canvas.value.height = Math.floor(viewport.height)
  canvas.value.style.width = `${Math.floor(viewport.width / nitidez)}px`
  canvas.value.style.height = `${Math.floor(viewport.height / nitidez)}px`
  renderizando = folha.render({ canvas: canvas.value, viewport })
  try {
    await renderizando.promise
  } catch {
    // trocou de página no meio: a nova desenha
  }
}

const abrir = async () => {
  if (!props.url) {
    semPrevia.value = true
    carregando.value = false
    return
  }
  if (props.tipo !== 'pdf') {
    total.value = 1
    carregando.value = false
    return
  }
  try {
    const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs')
    const worker = await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default
    const esta = pdfjs.getDocument({ url: props.url })
    const doc = await esta.promise
    if (desmontado) {
      esta.destroy()
      return
    }
    tarefa = esta
    documento = doc
    total.value = doc.numPages
    carregando.value = false
    await nextTick()
    await desenhar()
  } catch {
    // PDF com senha, apagado ou que o navegador não abre: o link continua ao lado
    if (!desmontado) {
      semPrevia.value = true
      carregando.value = false
    }
  }
}

const irPara = (n) => {
  if (n < 1 || n > total.value) return
  pagina.value = n
  desenhar()
}

onMounted(abrir)
onBeforeUnmount(() => {
  desmontado = true
  renderizando?.cancel()
  tarefa?.destroy()
})
</script>

<template>
  <div ref="caixa" class="column items-center full-width">
    <div
      v-if="carregando"
      class="row items-center justify-center full-width"
      :style="{ height: `${altura}px` }"
    >
      <q-spinner color="primary" size="32px" />
    </div>

    <div
      v-else-if="semPrevia"
      class="column items-center justify-center text-grey-6 text-center q-pa-md full-width"
      :style="{ height: `${altura / 2}px` }"
    >
      <q-icon name="visibility_off" size="40px" color="grey-5" />
      <div class="text-caption q-mt-sm">Sem prévia deste arquivo</div>
    </div>

    <a v-else-if="tipo !== 'pdf'" :href="url" target="_blank">
      <img
        :src="url"
        class="rounded-borders shadow-1"
        :style="{ maxHeight: `${altura}px`, maxWidth: '100%' }"
      />
    </a>

    <template v-else>
      <a :href="url" target="_blank" class="cursor-pointer">
        <canvas ref="canvas" class="rounded-borders shadow-1 bg-white" />
      </a>
      <div v-if="total > 1" class="row items-center q-mt-xs">
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="chevron_left"
          :disable="pagina <= 1"
          @click="irPara(pagina - 1)"
        />
        <div class="text-caption text-grey-7 q-mx-sm">{{ pagina }} / {{ total }}</div>
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="chevron_right"
          :disable="pagina >= total"
          @click="irPara(pagina + 1)"
        />
      </div>
    </template>
  </div>
</template>
