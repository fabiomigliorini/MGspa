<script setup>
import { ref, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { useQuasar } from 'quasar'

// A prévia do arquivo antes de escolher as opções (TASK-324): as páginas do PDF lado a lado, numa
// faixa que rola para o lado (cada página desenha quando aparece, para o PDF grande não travar o
// celular), e o toque abre a página grande; o PDF de uma página e a foto aparecem inteiros. Tudo
// no próprio celular, sem esperar o envio. O pdf.js só carrega quando aparece um PDF: a página do
// setor abre leve.

const props = defineProps({
  arquivo: { type: File, required: true },
  // a altura máxima da página na tela
  altura: { type: Number, default: 360 },
})
const emit = defineEmits(['paginas'])

const $q = useQuasar()
const caixa = ref(null)
const faixa = ref(null)
const urlImagem = ref(null)
const total = ref(0)
const carregando = ref(true)
const semPrevia = ref(false)
// o tamanho de cada página na faixa: a altura de todas, e a largura (a da primeira até a página
// desenhar com a dela)
const alturaPagina = ref(0)
const larguraPadrao = ref(0)
const larguras = ref({})

let documento = null
// no pdf.js 6 quem libera o documento é a tarefa que o abriu
let tarefa = null
// a resposta de um arquivo trocado no meio do caminho não desenha por cima do novo
let geracao = 0
// as páginas desenhadas uma de cada vez, só as que aparecem
const telas = new Map()
const feitas = new Set()
let filaDesenho = Promise.resolve()
let observador = null

const ehPdf = () => props.arquivo.type === 'application/pdf'

// a página n do PDF no canvas, na altura dada
const desenharEm = async (tela, n, altura) => {
  const folha = await documento.getPage(n)
  const base = folha.getViewport({ scale: 1 })
  const escala = altura / base.height
  const nitidez = window.devicePixelRatio || 1
  const viewport = folha.getViewport({ scale: escala * nitidez })
  tela.width = Math.floor(viewport.width)
  tela.height = Math.floor(viewport.height)
  tela.style.width = `${Math.floor(viewport.width / nitidez)}px`
  tela.style.height = `${Math.floor(viewport.height / nitidez)}px`
  try {
    await folha.render({ canvas: tela, viewport }).promise
  } catch {
    // o arquivo trocou no meio: o novo desenha
  }
  return Math.floor(viewport.width / nitidez)
}

const desenharPagina = (n) => {
  if (feitas.has(n)) return
  feitas.add(n)
  const g = geracao
  filaDesenho = filaDesenho.then(async () => {
    const tela = telas.get(n)
    if (g !== geracao || !tela || !documento) return
    try {
      const largura = await desenharEm(tela, n, alturaPagina.value)
      if (g === geracao) larguras.value = { ...larguras.value, [n]: largura }
    } catch {
      // a página que não abre fica em branco
    }
  })
}

const registrar = (n, el) => {
  if (el) {
    telas.set(n, el)
    observador?.observe(el)
  } else {
    telas.delete(n)
  }
}

const abrir = async () => {
  const n = ++geracao
  carregando.value = true
  semPrevia.value = false
  total.value = 0
  larguras.value = {}
  feitas.clear()
  observador?.disconnect()
  observador = null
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
    // o tamanho das páginas sai da primeira: na faixa cabem umas duas e meia na largura; a página
    // única aparece inteira
    const primeira = (await doc.getPage(1)).getViewport({ scale: 1 })
    const proporcao = primeira.height / primeira.width
    const largura = caixa.value?.clientWidth || 300
    alturaPagina.value = Math.floor(
      Math.min(props.altura, doc.numPages > 1 ? (largura / 2.4) * proporcao : largura * proporcao),
    )
    larguraPadrao.value = Math.floor(alturaPagina.value / proporcao)
    total.value = doc.numPages
    emit('paginas', doc.numPages)
    carregando.value = false
    await nextTick()
    // desenha as que aparecem na faixa e as logo ao lado
    observador = new IntersectionObserver(
      (vistas) => {
        for (const v of vistas) {
          if (v.isIntersecting) desenharPagina(Number(v.target.dataset.pagina))
        }
      },
      { root: faixa.value, rootMargin: '0px 300px' },
    )
    for (const el of telas.values()) observador.observe(el)
  } catch {
    // PDF com senha ou que o celular não abre: o envio diz o motivo
    if (n === geracao) {
      semPrevia.value = true
      carregando.value = false
    }
  }
}

// a página tocada, grande
const grande = ref(null) // o número da página
const telaGrande = ref(null)
const verGrande = (n) => {
  if (total.value < 2) return
  grande.value = n
}
const vendoGrande = ref(false)
watch(grande, (n) => {
  vendoGrande.value = !!n
})
watch(vendoGrande, (v) => {
  if (!v) grande.value = null
})
const aoMostrarGrande = async () => {
  const n = grande.value
  if (!n || !documento || !telaGrande.value) return
  const folha = await documento.getPage(n)
  const base = folha.getViewport({ scale: 1 })
  // cabe na largura e na altura da tela
  const altura = Math.min(
    $q.screen.height - 140,
    (($q.screen.width - 48) * base.height) / base.width,
  )
  await desenharEm(telaGrande.value, n, altura)
}

watch(() => props.arquivo, abrir)
onMounted(abrir)
onBeforeUnmount(() => {
  geracao++
  observador?.disconnect()
  tarefa?.destroy()
  if (urlImagem.value) URL.revokeObjectURL(urlImagem.value)
})
</script>

<template>
  <div ref="caixa">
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

    <div v-else-if="urlImagem" class="column items-center">
      <img
        :src="urlImagem"
        :alt="arquivo.name"
        class="shadow-2 bg-white"
        :style="{ maxWidth: '100%', maxHeight: `${altura}px` }"
      />
    </div>

    <!-- as páginas lado a lado; as margens automáticas centralizam a faixa curta e somem na
         comprida, que rola -->
    <div v-else ref="faixa" class="row no-wrap scroll-x q-pb-xs">
      <div
        v-for="n in total"
        :key="n"
        class="column items-center"
        :class="{
          'q-ml-auto': n === 1,
          'q-mr-auto': n === total,
          'q-mr-sm': n < total,
          'cursor-pointer': total > 1,
        }"
        @click="verGrande(n)"
      >
        <div
          class="bg-white shadow-2 overflow-hidden"
          :style="{
            width: `${larguras[n] || larguraPadrao}px`,
            height: `${alturaPagina}px`,
          }"
        >
          <canvas :ref="(el) => registrar(n, el)" :data-pagina="n" class="block" />
        </div>
        <div v-if="total > 1" class="text-caption text-grey-8 q-mt-xs">{{ n }}</div>
      </div>
    </div>

    <!-- a página tocada, grande -->
    <q-dialog v-model="vendoGrande" @show="aoMostrarGrande">
      <q-card flat>
        <q-card-section class="row items-center no-wrap q-pb-sm">
          <q-item-label header class="text-h6 q-pa-none col">
            Página {{ grande }} de {{ total }}
          </q-item-label>
          <q-btn v-close-popup flat dense round size="sm" color="grey-7" icon="close">
            <q-tooltip>Fechar</q-tooltip>
          </q-btn>
        </q-card-section>
        <q-card-section class="q-pt-none row justify-center">
          <canvas ref="telaGrande" class="block shadow-2 bg-white" />
        </q-card-section>
      </q-card>
    </q-dialog>
  </div>
</template>
