<script setup>
import { ref, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'

// As páginas do PDF em miniatura, quatro por linha, para o cliente tocar nas que quer imprimir
// (TASK-324, Só algumas). Cada miniatura desenha quando aparece na tela, uma de cada vez, e vira
// uma imagem pequena: a apostila de 300 páginas não trava o celular. O v-model é a lista das
// páginas marcadas, que a tela mantém junto com o campo de texto. O pdf.js só carrega aqui.

const props = defineProps({
  arquivo: { type: File, required: true },
  modelValue: { type: Array, default: () => [] },
})
const emit = defineEmits(['update:modelValue'])

// a largura em que a página é desenhada: nítida na miniatura da tela densa do celular
const LARGURA = 240

const total = ref(0)
// altura / largura da primeira página: o espaço de cada miniatura antes de ela desenhar
const proporcao = ref(1.414)
const imagens = ref({}) // página → a imagem desenhada
const carregando = ref(true)
const semPrevia = ref(false)

let tarefa = null
let documento = null
// a resposta de um arquivo trocado no meio do caminho não desenha por cima do novo
let geracao = 0
let fila = Promise.resolve()
const pedidas = new Set()
const caixas = new Map()
let observador = null

const marcada = (n) => props.modelValue.includes(n)

const alternar = (n) => {
  const lista = marcada(n)
    ? props.modelValue.filter((p) => p !== n)
    : [...props.modelValue, n].sort((a, b) => a - b)
  emit('update:modelValue', lista)
}

const desenhar = (n) => {
  if (pedidas.has(n)) return
  pedidas.add(n)
  const g = geracao
  fila = fila.then(async () => {
    if (g !== geracao || !documento) return
    try {
      const folha = await documento.getPage(n)
      const base = folha.getViewport({ scale: 1 })
      const viewport = folha.getViewport({ scale: LARGURA / base.width })
      const canvas = document.createElement('canvas')
      canvas.width = Math.floor(viewport.width)
      canvas.height = Math.floor(viewport.height)
      const contexto = canvas.getContext('2d')
      contexto.fillStyle = '#fff'
      contexto.fillRect(0, 0, canvas.width, canvas.height)
      await folha.render({ canvas, viewport }).promise
      folha.cleanup()
      if (g === geracao) imagens.value[n] = canvas.toDataURL('image/jpeg', 0.7)
    } catch {
      // a página que não abre fica em branco
    }
  })
}

const registrar = (n, el) => {
  if (el) {
    caixas.set(n, el)
    observador?.observe(el)
  } else {
    caixas.delete(n)
  }
}

const abrir = async () => {
  const g = ++geracao
  carregando.value = true
  semPrevia.value = false
  total.value = 0
  imagens.value = {}
  pedidas.clear()
  observador?.disconnect()
  observador = null
  tarefa?.destroy()
  tarefa = null
  documento = null
  try {
    const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs')
    const worker = await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default
    const esta = pdfjs.getDocument({ data: await props.arquivo.arrayBuffer() })
    const doc = await esta.promise
    if (g !== geracao) {
      esta.destroy()
      return
    }
    tarefa = esta
    documento = doc
    const primeira = (await doc.getPage(1)).getViewport({ scale: 1 })
    proporcao.value = primeira.height / primeira.width
    total.value = doc.numPages
    carregando.value = false
    await nextTick()
    // desenha as que aparecem na tela e as logo abaixo, conforme a página rola
    observador = new IntersectionObserver(
      (vistas) => {
        for (const v of vistas) {
          if (v.isIntersecting) desenhar(Number(v.target.dataset.pagina))
        }
      },
      { rootMargin: '400px 0px' },
    )
    for (const el of caixas.values()) observador.observe(el)
  } catch {
    if (g === geracao) {
      semPrevia.value = true
      carregando.value = false
    }
  }
}

watch(() => props.arquivo, abrir)
onMounted(abrir)
onBeforeUnmount(() => {
  geracao++
  observador?.disconnect()
  tarefa?.destroy()
})
</script>

<template>
  <div>
    <div v-if="carregando" class="row justify-center q-py-lg">
      <q-spinner color="primary" size="40px" />
    </div>

    <div v-else-if="semPrevia" class="text-body2 text-grey-7 text-center q-py-md">
      Não consegui mostrar as páginas deste arquivo aqui. Escreva no campo quais você quer.
    </div>

    <div v-else class="row q-col-gutter-sm">
      <div v-for="n in total" :key="n" class="col-3">
        <q-card
          v-ripple
          flat
          bordered
          class="cursor-pointer q-pa-xs"
          :class="marcada(n) ? 'bg-blue-1' : 'bg-white'"
          @click="alternar(n)"
        >
          <div :ref="(el) => registrar(n, el)" :data-pagina="n">
            <q-img
              :src="imagens[n]"
              :ratio="1 / proporcao"
              :alt="`Página ${n}`"
              no-spinner
              class="bg-white shadow-1"
              :class="{ 'light-dimmed': !marcada(n) }"
            />
          </div>
          <div class="row items-center no-wrap q-mt-xs">
            <q-icon
              :name="marcada(n) ? 'check_circle' : 'radio_button_unchecked'"
              :color="marcada(n) ? 'primary' : 'grey-5'"
              size="18px"
            />
            <div class="text-caption q-ml-xs ellipsis">{{ n }}</div>
          </div>
        </q-card>
      </div>
    </div>
  </div>
</template>
