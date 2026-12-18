<script setup>
import { ref, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'

// A prévia de um arquivo do pedido de cópias (TASK-323/324), no topo do card do trabalho: a
// página do PDF, uma de cada vez, ou a foto. O pdf.js só carrega quando aparece um PDF.
// O clique na página abre o arquivo inteiro numa aba nova. A troca de página fica com quem usa
// (v-model:pagina), que fica sabendo quantas são pelo evento total.
const props = defineProps({
  // a rota assinada do arquivo
  url: { type: String, default: null },
  // 'pdf' ou o tipo da imagem
  tipo: { type: String, default: 'pdf' },
  // a altura máxima da página na tela
  altura: { type: Number, default: 300 },
})
const pagina = defineModel('pagina', { type: Number, default: 1 })
const emit = defineEmits(['total'])

const caixa = ref(null)
const canvas = ref(null)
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
    emit('total', 1)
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
    emit('total', doc.numPages)
    if (pagina.value > doc.numPages) pagina.value = 1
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

watch(pagina, () => desenhar())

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
    </template>
  </div>
</template>
