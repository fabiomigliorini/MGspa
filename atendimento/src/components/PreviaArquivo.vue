<script setup>
import { ref, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'

// A prévia do arquivo antes de escolher as opções (TASK-324): a página do PDF, uma de cada vez,
// ou a foto. Tudo no próprio celular, sem esperar o envio. O pdf.js só carrega quando aparece
// um PDF: a página do setor abre leve.

const props = defineProps({
  arquivo: { type: File, required: true },
  // a altura máxima da página na tela
  altura: { type: Number, default: 360 },
})
const emit = defineEmits(['paginas'])

const caixa = ref(null)
const canvas = ref(null)
const urlImagem = ref(null)
const pagina = ref(1)
const total = ref(0)
const carregando = ref(true)
const semPrevia = ref(false)

let documento = null
// no pdf.js 6 quem libera o documento é a tarefa que o abriu
let tarefa = null
let renderizando = null
// a resposta de um arquivo trocado no meio do caminho não desenha por cima do novo
let geracao = 0

const ehPdf = () => props.arquivo.type === 'application/pdf'

const desenhar = async () => {
  if (!documento || !canvas.value || !caixa.value) return
  const n = geracao
  renderizando?.cancel()
  const folha = await documento.getPage(pagina.value)
  if (n !== geracao) return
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
  const n = ++geracao
  carregando.value = true
  semPrevia.value = false
  pagina.value = 1
  total.value = 0
  tarefa?.destroy()
  tarefa = null
  documento = null
  if (urlImagem.value) URL.revokeObjectURL(urlImagem.value)
  urlImagem.value = null

  if (!ehPdf()) {
    urlImagem.value = URL.createObjectURL(props.arquivo)
    total.value = 1
    emit('paginas', 1)
    carregando.value = false
    return
  }
  try {
    const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs')
    const worker = await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default
    const dados = await props.arquivo.arrayBuffer()
    const esta = pdfjs.getDocument({ data: dados })
    const doc = await esta.promise
    if (n !== geracao) {
      esta.destroy()
      return
    }
    tarefa = esta
    documento = doc
    total.value = doc.numPages
    emit('paginas', doc.numPages)
    carregando.value = false
    await nextTick()
    await desenhar()
  } catch {
    // PDF com senha ou que o celular não abre: o envio diz o motivo
    if (n === geracao) {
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

watch(() => props.arquivo, abrir)
onMounted(abrir)
onBeforeUnmount(() => {
  geracao++
  renderizando?.cancel()
  tarefa?.destroy()
  if (urlImagem.value) URL.revokeObjectURL(urlImagem.value)
})
</script>

<template>
  <div ref="caixa" class="column items-center">
    <div
      v-if="carregando"
      class="row items-center justify-center"
      :style="{ height: `${altura}px` }"
    >
      <q-spinner color="primary" size="40px" />
    </div>

    <div
      v-else-if="semPrevia"
      class="column items-center justify-center text-grey-7 text-center q-pa-md"
      :style="{ height: `${altura / 2}px` }"
    >
      <q-icon name="visibility_off" size="48px" color="grey-5" />
      <div class="text-body2 q-mt-sm">Não consegui mostrar este arquivo aqui.</div>
    </div>

    <img
      v-else-if="urlImagem"
      :src="urlImagem"
      :alt="arquivo.name"
      class="shadow-2 bg-white"
      :style="{ maxWidth: '100%', maxHeight: `${altura}px` }"
    />

    <template v-else>
      <canvas ref="canvas" class="shadow-2 bg-white" />
      <div v-if="total > 1" class="row items-center q-mt-sm">
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="chevron_left"
          aria-label="Página anterior"
          :disable="pagina <= 1"
          @click="irPara(pagina - 1)"
        >
          <q-tooltip>Página anterior</q-tooltip>
        </q-btn>
        <div class="text-body2 text-grey-8 q-mx-md">Página {{ pagina }} de {{ total }}</div>
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="chevron_right"
          aria-label="Próxima página"
          :disable="pagina >= total"
          @click="irPara(pagina + 1)"
        >
          <q-tooltip>Próxima página</q-tooltip>
        </q-btn>
      </div>
    </template>
  </div>
</template>
