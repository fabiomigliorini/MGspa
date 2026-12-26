<script setup lang="ts">
// A folha aberta em tela cheia. A folha é desenhada no Konva, em mm, com a escala que cabe no
// espaço entre o cabeçalho e os botões: tocar seleciona a foto, arrastar troca de lugar (ou muda
// para a vaga vazia), e no modo livre a foto anda e muda de tamanho pelos cantos. As ações vêm do
// encaixe; quem abriu guarda como as folhas estavam, para o Cancelar.
// O voltar do aparelho fecha uma camada por vez (pergunta, janelas, escolha, a tela cheia): a
// tela cheia põe uma entrada no histórico ao abrir e tira ao fechar pelos botões.
import Konva from 'konva'

const props = defineProps<{
  open: boolean
  indice: number
  folha: Tamanho
  layoutTodas: LayoutMontagem | null
  fotos: FotoLida[]
  // as folhas como estavam ao abrir
  original: PaginaFotos[]
  gerando?: boolean
}>()

const paginas = defineModel<PaginaFotos[]>('paginas', { required: true })
const aviso = defineModel<string | null>('aviso', { required: true })

const emit = defineEmits<{
  confirmar: []
  cancelar: []
  tirarFolha: []
  adicionar: [Vaga]
}>()

const confirmar = useConfirmar()
const overlay = useOverlay()

const pagina = computed(() => paginas.value[props.indice])
const selecionado = ref<number | null>(null)
const item = computed(() => pagina.value?.itens.find(it => it.id === selecionado.value) ?? null)
const livre = computed(() => !!pagina.value?.livre)

// a escolha de layout ou de tamanho abre no lugar da folha
const modo = ref<'folha' | 'layout' | 'tamanho'>('folha')
const escolha = useTemplateRef<{ voltar: () => void }>('escolha')
const rolagem = useTemplateRef<HTMLElement>('rolagem')

// a vaga vazia tocada, para "Qual foto vai aqui?"
// shallowRef: a vaga é procurada pela referência na lista de vazias
const vagaVazia = shallowRef<Vaga | null>(null)
const qualFotoAberta = computed({
  get: () => !!vagaVazia.value,
  set: (v) => {
    if (!v) vagaVazia.value = null
  }
})
const enquadrando = ref<number | null>(null)
const enquadrarAberto = computed({
  get: () => enquadrando.value !== null,
  set: (v) => {
    if (!v) enquadrando.value = null
  }
})
const itemEnquadrando = computed(() => pagina.value?.itens.find(it => it.id === enquadrando.value) ?? null)
// uma pergunta (useConfirmar) aberta
const perguntando = ref(false)

watch(() => props.open, (aberto) => {
  if (!aberto) return
  selecionado.value = null
  modo.value = 'folha'
  vagaVazia.value = null
  enquadrando.value = null
})

// a folha que sumiu (foto tirada pela página): nada mais a fazer nela
watch(item, (it) => {
  if (!it && modo.value === 'tamanho') modo.value = 'folha'
})

// ---------------------------------------------------------------- ações

function mudarPagina(nova: PaginaFotos) {
  paginas.value = paginas.value.map((p, i) => (i === props.indice ? nova : p))
}

function textoDoAviso(m: MudancaFolhas, deQuem?: 'foto' | 'copia'): string | null {
  const i = props.indice
  if (deQuem && m.destino !== undefined && m.destino !== i) {
    return deQuem === 'foto' ? `A foto foi para a folha ${m.destino + 1}` : `A cópia foi para a folha ${m.destino + 1}`
  }
  if (m.novas === 1) return `O que não coube foi para a folha ${i + 2}`
  if (m.novas > 1) return `O que não coube foi para as folhas ${i + 2} a ${i + 1 + m.novas}`
  return null
}

function aplicar(m: MudancaFolhas, deQuem?: 'foto' | 'copia') {
  paginas.value = m.paginas
  aviso.value = textoDoAviso(m, deQuem)
}

function abrirEscolha(qual: 'layout' | 'tamanho') {
  aviso.value = null
  modo.value = qual
}

function escolherLayout(layout: LayoutMontagem) {
  if (pagina.value && layout !== pagina.value.layout) aplicar(trocarLayoutDaFolha(paginas.value, props.indice, layout, props.folha))
  selecionado.value = null
  modo.value = 'folha'
}

function escolherTamanho(layout: LayoutMontagem) {
  const it = item.value
  const t = medidaDoLayout(layout)
  modo.value = 'folha'
  if (!it || !t) return
  const m = trocarTamanhoDaFoto(paginas.value, props.indice, it.id, t, props.folha)
  aplicar(m, 'foto')
  if (m.destino !== props.indice) selecionado.value = null
}

function girar() {
  if (pagina.value && item.value) mudarPagina(girarItem(pagina.value, item.value.id, props.folha))
}

function alternar() {
  if (pagina.value && item.value) mudarPagina(alternarInteira(pagina.value, item.value.id))
}

function copiar() {
  if (!item.value) return
  aplicar(copiarItem(paginas.value, props.indice, item.value.id, props.folha), 'copia')
  selecionado.value = null
}

function tirar() {
  if (pagina.value && item.value) mudarPagina(tirarItem(pagina.value, item.value.id))
  selecionado.value = null
}

function enquadrar(corte: CorteFoto) {
  if (pagina.value && enquadrando.value !== null) mudarPagina(enquadrarItem(pagina.value, enquadrando.value, corte))
}

function mover() {
  if (pagina.value) mudarPagina(entrarLivre(pagina.value))
}

async function perguntar(pergunta: Parameters<typeof confirmar>[0]): Promise<boolean> {
  perguntando.value = true
  try {
    return await confirmar(pergunta)
  } finally {
    perguntando.value = false
  }
}

async function encaixar() {
  const ok = await perguntar({
    titulo: 'Voltar ao encaixe automático?',
    mensagem: 'As fotos desta folha voltam para as vagas e o que foi mudado no modo livre se perde.'
  })
  if (!ok) return
  aplicar(voltarAoEncaixe(paginas.value, props.indice, props.layoutTodas, props.folha))
  selecionado.value = null
}

async function tirarFolha() {
  const n = pagina.value?.itens.length ?? 0
  if (n) {
    const ok = await perguntar({
      titulo: 'Tirar esta folha?',
      mensagem: n === 1 ? 'A foto dela sai da montagem.' : `As ${n} fotos dela saem da montagem.`,
      cor: 'error'
    })
    if (!ok) return
  }
  emit('tirarFolha')
}

function porNaVaga(foto: FotoLida) {
  const p = pagina.value
  const vaga = vagaVazia.value
  vagaVazia.value = null
  const k = p && vaga ? p.vazias.indexOf(vaga) : -1
  if (!p || k < 0) return
  const nova = porFotoNaVaga(p, k, { foto })
  mudarPagina(nova)
  selecionado.value = nova.itens.at(-1)!.id
}

function adicionar() {
  const vaga = vagaVazia.value
  vagaVazia.value = null
  if (vaga && !props.gerando) emit('adicionar', vaga)
}

// ---------------------------------------------------------------- avisos

const borradas = computed(() => pagina.value?.itens.filter(itemBorrado).length ?? 0)

const faixa = computed<{ texto: string, cor: string, icone: string } | null>(() => {
  if (aviso.value) return { texto: aviso.value, cor: 'text-info', icone: 'i-lucide-info' }
  if (item.value && itemBorrado(item.value)) {
    return { texto: 'Esta foto é pequena para este tamanho: vai sair borrada.', cor: 'text-warning', icone: 'i-lucide-triangle-alert' }
  }
  if (!item.value && borradas.value) {
    const n = borradas.value
    return {
      texto: n === 1
        ? '1 foto vai sair borrada (marcadas com !): a foto é pequena para o tamanho.'
        : `${n} fotos vão sair borradas (marcadas com !): a foto é pequena para o tamanho.`,
      cor: 'text-warning',
      icone: 'i-lucide-triangle-alert'
    }
  }
  return null
})

// o tamanho atual da vaga da foto, arredondado ao mm: a grade aparece como personalizado
const tamanhoDaVaga = computed(() =>
  item.value ? chaveDoTamanho(Math.round(item.value.w) / 10, Math.round(item.value.h) / 10) : null
)

// ---------------------------------------------------------------- a folha no Konva

const caixa = useTemplateRef<HTMLElement>('caixa')
const palco = useTemplateRef<HTMLDivElement>('palco')
const { width: caixaL, height: caixaA } = useElementSize(caixa)

const medida = computed(() => {
  const papel = FOLHA_MM[props.folha]
  const l = Math.max(100, caixaL.value)
  const a = Math.max(100, caixaA.value)
  const largura = Math.max(1, Math.min(l - 16, ((a - 16) * papel.l) / papel.a))
  return { largura, altura: (largura * papel.a) / papel.l, escala: largura / papel.l }
})

let stage: Konva.Stage | null = null
let camada: Konva.Layer | null = null

watch(palco, (el) => {
  stage?.destroy()
  stage = null
  camada = null
  if (!el) return
  stage = new Konva.Stage({ container: el, width: medida.value.largura, height: medida.value.altura })
  camada = new Konva.Layer()
  stage.add(camada)
  desenhar()
}, { flush: 'post' })

onBeforeUnmount(() => stage?.destroy())

watch([medida, pagina, selecionado], () => desenhar(), { flush: 'post' })

const AZUL = '#1976d2'
const CINZA = '#bdbdbd'

function desenharVazia(v: Vaga): Konva.Group {
  const g = new Konva.Group({ x: v.x, y: v.y })
  g.add(new Konva.Rect({ width: v.w, height: v.h, fill: '#fafafa', stroke: CINZA, strokeWidth: 0.5, dash: [3, 2] }))
  const lado = Math.min(14, v.w / 3, v.h / 3)
  const cx = v.w / 2
  const cy = v.h / 2
  const traco = { stroke: '#9e9e9e', strokeWidth: lado / 8, lineCap: 'round' as const }
  g.add(
    new Konva.Line({ points: [cx - lado / 2, cy, cx + lado / 2, cy], ...traco }),
    new Konva.Line({ points: [cx, cy - lado / 2, cx, cy + lado / 2], ...traco })
  )
  g.on('click tap', () => {
    selecionado.value = null
    vagaVazia.value = v
  })
  return g
}

// a foto recortada pela vaga; a inteira com a sobra branca tracejada; a linha de corte e o ! da
// borrada por cima
function desenharFoto(it: ItemFoto, p: PaginaFotos): Konva.Group {
  const escala = medida.value.escala
  const papel = FOLHA_MM[props.folha]
  const g = new Konva.Group({ x: it.x, y: it.y, draggable: true })
  const conteudo = new Konva.Group({ clip: { x: 0, y: 0, width: it.w, height: it.h } })
  if (it.conter) conteudo.add(new Konva.Rect({ width: it.w, height: it.h, fill: '#ffffff', stroke: CINZA, strokeWidth: 0.5, dash: [3, 2] }))
  const previa = (it.foto as FotoLida).previa
  const iw = previa.naturalWidth
  const ih = previa.naturalHeight
  const crop = { x: it.corte.x * iw, y: it.corte.y * ih, width: it.corte.w * iw, height: it.corte.h * ih }
  const d = desenhoDoItem(it)
  const x = d.x - it.x
  const y = d.y - it.y
  conteudo.add(it.rot === 90
    ? new Konva.Image({ image: previa, crop, x: x + d.w / 2, y: y + d.h / 2, width: d.h, height: d.w, offsetX: d.h / 2, offsetY: d.w / 2, rotation: 90 })
    : new Konva.Image({ image: previa, crop, x, y, width: d.w, height: d.h }))
  g.add(conteudo)
  if (it.linha) g.add(new Konva.Rect({ width: it.w, height: it.h, stroke: CINZA, strokeWidth: 0.4, listening: false }))
  if (itemBorrado(it)) {
    const r = Math.min(5, it.w / 8)
    const cx = it.w - 2 - r
    const cy = 2 + r
    g.add(
      new Konva.Circle({ x: cx, y: cy, radius: r, fill: '#ef6c00', listening: false }),
      new Konva.Text({ text: '!', x: cx - r, y: cy - r, width: 2 * r, height: 2 * r, align: 'center', verticalAlign: 'middle', fontSize: r * 1.4, fontStyle: 'bold', fill: '#ffffff', listening: false })
    )
  }

  g.on('click tap', () => {
    selecionado.value = it.id
  })
  if (p.livre) {
    // a foto pode entrar na margem não impressa, mas não sai da folha
    g.dragBoundFunc(pos => ({
      x: Math.min(Math.max(0, pos.x), (papel.l - it.w) * escala),
      y: Math.min(Math.max(0, pos.y), (papel.a - it.h) * escala)
    }))
    // a seleção só vale ao soltar: redesenhar no meio do arrasto soltaria a foto
    g.on('dragend', () => {
      mudarPagina(posicionarItem(p, it.id, { x: g.x(), y: g.y(), w: it.w, h: it.h }))
      selecionado.value = it.id
    })
    g.on('transformend', () => {
      const w = it.w * g.scaleX()
      mudarPagina(posicionarItem(p, it.id, { x: g.x(), y: g.y(), w, h: w / (it.w / it.h) }))
    })
  } else {
    g.on('dragstart', () => g.moveToTop())
    g.on('dragend', () => soltar(it, g, p))
  }
  return g
}

// vale o centro da foto arrastada: sobre outra foto compatível, trocam; sobre uma vaga vazia
// compatível, muda para lá; senão volta
function soltar(it: ItemFoto, g: Konva.Group, p: PaginaFotos) {
  const cx = g.x() + it.w / 2
  const cy = g.y() + it.h / 2
  const dentro = (v: Vaga) => cx >= v.x && cx <= v.x + v.w && cy >= v.y && cy <= v.y + v.h
  const outro = p.itens.find(o => o.id !== it.id && dentro(o) && vagasCompativeis(p, it, o))
  if (outro) {
    mudarPagina(trocarItens(p, it.id, outro.id))
    selecionado.value = it.id
    return
  }
  const k = p.vazias.findIndex(v => dentro(v) && vagasCompativeis(p, it, v))
  if (k >= 0) {
    mudarPagina(moverItem(p, it.id, k))
    selecionado.value = it.id
    return
  }
  desenhar()
}

function desenhar() {
  const p = pagina.value
  if (!stage || !camada || !p) return
  const { largura, altura, escala } = medida.value
  const papel = FOLHA_MM[props.folha]
  stage.size({ width: largura, height: altura })
  camada.destroyChildren()
  camada.scale({ x: escala, y: escala })

  // tocar no branco da folha tira a seleção
  const fundo = new Konva.Rect({ width: papel.l, height: papel.a, fill: '#ffffff' })
  fundo.on('click tap', () => {
    selecionado.value = null
  })
  camada.add(fundo)
  camada.add(new Konva.Rect({
    x: MARGEM,
    y: MARGEM,
    width: papel.l - 2 * MARGEM,
    height: papel.a - 2 * MARGEM,
    stroke: '#e0e0e0',
    strokeWidth: 0.4,
    dash: [2, 2],
    listening: false
  }))
  for (const v of p.vazias) camada.add(desenharVazia(v))

  // no livre, a selecionada vem para a frente (no PDF vale a ordem dos itens)
  const ordem = p.livre && item.value ? [...p.itens.filter(it => it.id !== item.value!.id), item.value] : p.itens
  let grupoSelecionado: Konva.Group | null = null
  for (const it of ordem) {
    const g = desenharFoto(it, p)
    if (it.id === selecionado.value) grupoSelecionado = g
    camada.add(g)
  }

  const it = item.value
  if (it && !p.livre) {
    camada.add(new Konva.Rect({ x: it.x + 0.9, y: it.y + 0.9, width: it.w - 1.8, height: it.h - 1.8, stroke: AZUL, strokeWidth: 1.8, listening: false }))
  }
  if (it && p.livre && grupoSelecionado) {
    // mudar o tamanho pelos cantos, na proporção: no mínimo 15 mm de largura, dentro da folha
    camada.add(new Konva.Transformer({
      nodes: [grupoSelecionado],
      keepRatio: true,
      rotateEnabled: false,
      flipEnabled: false,
      enabledAnchors: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
      anchorSize: 14,
      borderStroke: AZUL,
      anchorStroke: AZUL,
      boundBoxFunc: (velha, nova) => {
        const fora = nova.x < -0.5 || nova.y < -0.5 || nova.x + nova.width > largura + 0.5 || nova.y + nova.height > altura + 0.5
        return nova.width < 15 * escala || fora ? velha : nova
      }
    }))
  }
  camada.batchDraw()
}

// ---------------------------------------------------------------- fechar e o voltar do aparelho

function textoDas(lista: PaginaFotos[]): string {
  return JSON.stringify(paraEstado(props.folha, null, [], lista).paginas)
}

function mudou(): boolean {
  return textoDas(paginas.value) !== textoDas(props.original)
}

// a folha como abriu: a nova do "Mais uma folha" já entra vazia, e o voltar sem mexer nela fecha
// sem perguntar (o Cancelar a tira)
let comoAbriu = ''
function mexeu(): boolean {
  return textoDas(paginas.value) !== comoAbriu
}

async function perguntarDescartar() {
  const ok = await perguntar({
    titulo: 'Descartar o que mudou nesta folha?',
    mensagem: 'A folha volta a ficar como estava quando você abriu.',
    confirmar: 'Descartar',
    cancelar: 'Continuar',
    cor: 'error'
  })
  if (ok) emit('cancelar')
}

function fecharPergunta() {
  const aberta = [...overlay.overlays].reverse().find(o => o.isOpen)
  if (aberta) overlay.close(aberta.id, false)
}

// Esc ou o gesto de fechar: o Cancelar; com a escolha aberta, o Voltar dela
function fecharDeOutroJeito() {
  if (modo.value !== 'folha') escolha.value?.voltar()
  else emit('cancelar')
}

function voltarUmaCamada() {
  if (perguntando.value) fecharPergunta()
  else if (vagaVazia.value) vagaVazia.value = null
  else if (enquadrando.value !== null) enquadrando.value = null
  else if (modo.value !== 'folha') escolha.value?.voltar()
  else if (!mudou() || !mexeu()) emit('cancelar')
  else void perguntarDescartar()
}

let comEntrada = false
let ignorarVolta = false

function porEntrada() {
  history.pushState({ ...history.state, montagemEditor: true }, '')
  comEntrada = true
}

// tira a entrada desta tela cheia, se ela ainda é a de cima (não volta a página de ninguém)
function tirarEntrada() {
  if (!comEntrada) return
  comEntrada = false
  if (!history.state?.montagemEditor) return
  ignorarVolta = true
  history.back()
}

// aberto, a página volta a 100% e o zoom com dois dedos trava
useTravaZoom(() => props.open)

// fechou pelos botões: a entrada sai sem passar pelas camadas. Imediato: o editor monta já aberto
watch(() => props.open, (aberto) => {
  if (aberto) {
    comoAbriu = textoDas(paginas.value)
    porEntrada()
  } else {
    tirarEntrada()
  }
}, { immediate: true })

useEventListener(window, 'popstate', () => {
  if (ignorarVolta) {
    ignorarVolta = false
    return
  }
  if (!props.open || !comEntrada) return
  comEntrada = false
  voltarUmaCamada()
  void nextTick(() => {
    if (props.open && !comEntrada) porEntrada()
  })
})

onBeforeUnmount(tirarEntrada)

function rolarParaOTopo() {
  rolagem.value?.scrollTo({ top: 0 })
}
</script>

<template>
  <UModal
    :open="open"
    fullscreen
    :dismissible="false"
    :title="pagina ? `Folha ${indice + 1} de ${paginas.length}` : 'Folha'"
    description="Mexa nas fotos desta folha"
    :content="{ onOpenAutoFocus: (e: Event) => e.preventDefault() }"
    :ui="{
      content: 'data-[state=open]:animate-[slide-in-from-bottom_250ms_var(--ease-out)] data-[state=closed]:animate-[slide-out-to-bottom_200ms_var(--ease-out)]'
    }"
    @close:prevent="fecharDeOutroJeito"
  >
    <template #content>
      <div
        v-if="pagina"
        class="flex h-full min-h-0 flex-col"
      >
        <header class="flex items-center gap-1 border-b border-default px-3 py-1">
          <h2 class="flex-1 font-semibold text-highlighted">
            Folha {{ indice + 1 }} de {{ paginas.length }}
          </h2>
          <template v-if="modo === 'folha'">
            <UTooltip
              v-if="!livre"
              text="Layout desta folha"
            >
              <UButton
                label="Layout"
                icon="i-lucide-layout-dashboard"
                color="neutral"
                variant="ghost"
                size="xs"
                class="flex-col gap-0.5"
                @click="abrirEscolha('layout')"
              />
            </UTooltip>
            <UTooltip
              v-if="!livre"
              text="Mover à vontade"
            >
              <UButton
                label="Mover"
                icon="i-lucide-move"
                color="neutral"
                variant="ghost"
                size="xs"
                class="flex-col gap-0.5"
                @click="mover"
              />
            </UTooltip>
            <UTooltip
              v-else
              text="Voltar ao encaixe"
            >
              <UButton
                label="Encaixar"
                icon="i-lucide-layout-grid"
                color="neutral"
                variant="ghost"
                size="xs"
                class="flex-col gap-0.5"
                @click="encaixar"
              />
            </UTooltip>
            <UButton
              v-if="paginas.length > 1"
              label="Tirar folha"
              icon="i-lucide-trash-2"
              color="error"
              variant="ghost"
              size="xs"
              class="flex-col gap-0.5"
              @click="tirarFolha"
            />
          </template>
        </header>

        <template v-if="modo === 'folha'">
          <div
            ref="caixa"
            class="flex min-h-0 flex-1 items-center justify-center overflow-hidden bg-muted"
            @pointerdown="aviso = null"
            @click.self="selecionado = null"
          >
            <!-- o dedo na folha mexe a foto, nunca rola nem dá zoom na página -->
            <div
              ref="palco"
              class="shadow-md touch-none"
            />
          </div>

          <div
            class="mx-auto w-full max-w-[600px] px-3"
            @pointerdown="aviso = null"
          >
            <!-- altura fixa: a folha não muda de tamanho quando o aviso aparece -->
            <p
              class="flex h-6 items-center gap-1 text-xs/3"
              :class="faixa?.cor"
            >
              <template v-if="faixa">
                <UIcon
                  :name="faixa.icone"
                  class="size-4 shrink-0"
                />
                <span class="line-clamp-2">{{ faixa.texto }}</span>
              </template>
            </p>
            <div class="flex h-[60px] items-center justify-around">
              <template v-if="item">
                <UButton
                  v-if="!livre"
                  label="Tamanho"
                  icon="i-lucide-scaling"
                  color="neutral"
                  variant="ghost"
                  size="xs"
                  class="flex-col gap-0.5"
                  @click="abrirEscolha('tamanho')"
                />
                <UButton
                  label="Girar"
                  icon="i-lucide-rotate-cw-square"
                  color="neutral"
                  variant="ghost"
                  size="xs"
                  class="flex-col gap-0.5"
                  @click="girar"
                />
                <!-- na inteira não há o que enquadrar: desabilitado, para a fileira não pular -->
                <UButton
                  :disabled="item.conter"
                  label="Enquadrar"
                  icon="i-lucide-crop"
                  color="neutral"
                  variant="ghost"
                  size="xs"
                  class="flex-col gap-0.5"
                  @click="enquadrando = item.id"
                />
                <UButton
                  v-if="!livre"
                  :label="item.conter ? 'Preencher' : 'Inteira'"
                  :icon="item.conter ? 'i-lucide-scan' : 'i-lucide-expand'"
                  color="neutral"
                  variant="ghost"
                  size="xs"
                  class="flex-col gap-0.5"
                  @click="alternar"
                />
                <UTooltip
                  v-if="!livre"
                  text="Mais uma cópia"
                >
                  <UButton
                    label="Cópia"
                    icon="i-lucide-copy-plus"
                    color="neutral"
                    variant="ghost"
                    size="xs"
                    class="flex-col gap-0.5"
                    @click="copiar"
                  />
                </UTooltip>
                <UButton
                  label="Tirar"
                  icon="i-lucide-trash-2"
                  color="error"
                  variant="ghost"
                  size="xs"
                  class="flex-col gap-0.5"
                  @click="tirar"
                />
              </template>
              <p
                v-else
                class="text-center text-sm text-muted"
              >
                <template v-if="livre">
                  Toque numa foto para mover e puxe os cantos para mudar o tamanho.
                </template>
                <template v-else>
                  Toque numa foto para mexer nela. Arraste uma sobre a outra para trocar de lugar; toque no + da vaga vazia para pôr uma foto.
                </template>
              </p>
            </div>
          </div>

          <footer class="mx-auto flex w-full max-w-[600px] items-center gap-2 px-3 pt-1 pb-3">
            <UButton
              label="Cancelar"
              color="neutral"
              variant="ghost"
              size="lg"
              tabindex="-1"
              @click="emit('cancelar')"
            />
            <UButton
              label="Confirmar"
              size="xl"
              block
              class="flex-1"
              @click="emit('confirmar')"
            />
          </footer>
        </template>

        <div
          v-else
          ref="rolagem"
          class="min-h-0 flex-1 overflow-y-auto"
        >
          <div class="mx-auto max-w-[1086px] p-4">
            <MontagemEscolha
              v-if="modo === 'layout'"
              ref="escolha"
              titulo="Qual o layout desta folha?"
              subtitulo="Só esta folha muda; o que não couber vai para uma folha nova logo depois."
              :folha="folha"
              :marcado="pagina.layout === 'misturada' ? null : pagina.layout"
              @escolher="escolherLayout"
              @voltar="modo = 'folha'"
              @rolar="rolarParaOTopo"
            />
            <MontagemEscolha
              v-else-if="item"
              ref="escolha"
              titulo="Qual o tamanho desta foto?"
              subtitulo="A foto é recortada no formato. A folha dela se arruma de novo para caber os tamanhos diferentes; o que não couber vai para uma folha nova logo depois."
              :folha="folha"
              :marcado="tamanhoDaVaga"
              :foto="item.foto"
              so-tamanhos
              @escolher="escolherTamanho"
              @voltar="modo = 'folha'"
              @rolar="rolarParaOTopo"
            >
              <template #acima>
                <div class="flex h-[180px] items-center justify-center rounded-md bg-muted">
                  <img
                    :src="(item.foto as FotoLida).urlPrevia"
                    alt=""
                    class="max-h-full max-w-full object-contain"
                  >
                </div>
              </template>
            </MontagemEscolha>
          </div>
        </div>
      </div>

      <MontagemQualFoto
        v-model:open="qualFotoAberta"
        :fotos="fotos"
        :paginas="paginas"
        @escolher="porNaVaga"
        @adicionar="adicionar"
      />
      <MontagemEnquadrar
        v-model:open="enquadrarAberto"
        :foto="itemEnquadrando ? (itemEnquadrando.foto as FotoLida) : null"
        :proporcao="itemEnquadrando ? (itemEnquadrando.rot === 90 ? itemEnquadrando.h / itemEnquadrando.w : itemEnquadrando.w / itemEnquadrando.h) : 1"
        :corte="itemEnquadrando?.corte ?? { x: 0, y: 0, w: 1, h: 1 }"
        @pronto="enquadrar"
      />
    </template>
  </UModal>
</template>
