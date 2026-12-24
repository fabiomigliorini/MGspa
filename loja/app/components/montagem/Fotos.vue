<script setup lang="ts">
// A montagem de fotos: as fotos da página postas em folhas A4 ou A3, prontas para a copiadora. O
// cliente escolhe o layout de todas, vê as folhas em miniatura, mexe em cada uma em tela cheia e
// conclui: sai um PDF, uma página por folha com foto. A montagem não grava nada sozinha: o estado
// (dados simples) sai pelo v-model a cada mudança fora do editor e, quando entra de novo, ela
// reabre como estava. As fotos são lidas uma de cada vez; a tela usa a prévia pequena.
const props = withDefaults(defineProps<{
  // as folhas que o cliente pode escolher; com uma só, os quadros não aparecem
  folhas?: { tamanho: Tamanho, titulo: string, detalhe: string[] }[]
  // na ordem; a lista pode mudar a qualquer hora (entra e sai foto)
  fotos: FotoEntrada[]
  precoFolha?: number | null
  // o maior PDF que quem usa aceita, em bytes
  tamanhoMaximo?: number | null
  // v-model:estado. Entra como veio do aparelho ou do servidor (é conferido ao reabrir); sai
  // sempre no formato de EstadoMontagem
  estado?: EstadoMontagem | Record<string, unknown> | null
}>(), {
  folhas: () => [],
  precoFolha: null,
  tamanhoMaximo: null,
  estado: null
})

const folha = defineModel<Tamanho>('folha', { required: true })

const emit = defineEmits<{
  'pronto': [{ arquivo: File, tamanho: Tamanho, folhas: number }]
  'cancelar': []
  'adicionar': []
  'update:estado': [EstadoMontagem]
}>()

const toast = useToast()

// o layout de quem começou: fotos e folhas novas nascem nele
const layout = ref<LayoutMontagem | null>(null)
const paginas = shallowRef<PaginaFotos[]>([])
const etapa = ref<'escolha' | 'folhas'>('escolha')
// um layout já foi escolhido (ou a montagem reabriu): daí em diante o estado sai
const montou = ref(false)

// ---------------------------------------------------------------- editor

const aberta = ref<number | null>(null)
// a última aberta: ao fechar, a tela cheia desce mostrando a mesma folha
const indiceEditor = ref(0)
// as folhas como estavam ao abrir o editor: o Cancelar volta a elas
const antesDoEditor = shallowRef<PaginaFotos[]>([])
const aviso = ref<string | null>(null)
// o editor só carrega (com o Konva) quando abre a primeira vez
const editorUsado = ref(false)

function abrir(i: number, antes = paginas.value) {
  antesDoEditor.value = antes
  aviso.value = null
  editorUsado.value = true
  indiceEditor.value = i
  aberta.value = i
}

function fecharEditor() {
  aberta.value = null
  antesDoEditor.value = []
  alvo = null
}

// a folha que ficou sem foto sai, menos se for a única
function confirmarEditor() {
  const i = aberta.value
  if (i !== null && !paginas.value[i]?.itens.length && paginas.value.length > 1) {
    paginas.value = paginas.value.filter((_, j) => j !== i)
  }
  fecharEditor()
}

function cancelarEditor() {
  paginas.value = antesDoEditor.value
  fecharEditor()
}

// não volta com o Cancelar
function tirarFolhaAberta() {
  const i = aberta.value
  if (i !== null) paginas.value = paginas.value.filter((_, j) => j !== i)
  fecharEditor()
}

// a folha nova não fica no Cancelar
function maisUma() {
  if (!layout.value) return
  const antes = paginas.value
  paginas.value = maisUmaFolha(antes, layout.value, folha.value)
  if (paginas.value.length > antes.length) abrir(paginas.value.length - 1, antes)
}

// ---------------------------------------------------------------- as fotos

const lidas = shallowRef<FotoLida[]>([])
// a que falhou não é tentada de novo enquanto a mesma chave continuar na entrada
const falharam = new Set<string>()
const lendo = ref(false)
const abrindo = ref(true)
let deNovo = false
// a vaga vazia do Adicionar: a primeira foto nova que chegar vai nela
let alvo: { pagina: number, vaga: Vaga } | null = null

function naOrdem(lista: FotoLida[]): FotoLida[] {
  const ordem = new Map(props.fotos.map((f, i) => [f.chave, i]))
  return lista.filter(f => ordem.has(f.chave)).sort((a, b) => ordem.get(a.chave)! - ordem.get(b.chave)!)
}

// a folha que tinha só fotos tiradas sai inteira
function retirar(saiu: FotoLida[]) {
  const chaves = new Set(saiu.map(f => f.chave))
  saiu.forEach(liberarFoto)
  lidas.value = lidas.value.filter(f => !chaves.has(f.chave))
  const some = (p: PaginaFotos) => p.itens.length > 0 && p.itens.every(it => chaves.has(it.foto.chave))
  const i = aberta.value
  if (i !== null) {
    if (some(paginas.value[i]!)) {
      paginas.value = tirarFotos(paginas.value, chaves)
      fecharEditor()
    } else {
      aberta.value = i - paginas.value.slice(0, i).filter(some).length
      indiceEditor.value = aberta.value
      paginas.value = tirarFotos(paginas.value, chaves)
      antesDoEditor.value = tirarFotos(antesDoEditor.value, chaves)
    }
  } else {
    paginas.value = tirarFotos(paginas.value, chaves)
  }
}

function chegaram(novas: FotoLida[]) {
  lidas.value = naOrdem([...lidas.value, ...novas])
  if (abrindo.value || !layout.value || !paginas.value.length) return
  const r = colocarFotosNovas(paginas.value, novas, layout.value, folha.value, alvo)
  alvo = null
  paginas.value = r.paginas
  // com o editor aberto, avisa a foto que foi parar fora da folha aberta
  if (aberta.value !== null) {
    const fora = r.destinos.filter(d => d !== aberta.value)
    if (fora.length === 1) aviso.value = `A foto nova foi para a folha ${fora[0]! + 1}`
    else if (fora.length > 1) aviso.value = `As fotos novas foram para as folhas a partir da ${Math.min(...fora) + 1}`
  }
}

async function sincronizar() {
  if (lendo.value) {
    deNovo = true
    return
  }
  lendo.value = true
  try {
    do {
      deNovo = false
      const presentes = new Set(props.fotos.map(f => f.chave))
      for (const c of falharam) if (!presentes.has(c)) falharam.delete(c)
      const saiu = lidas.value.filter(f => !presentes.has(f.chave))
      if (saiu.length) retirar(saiu)

      const novas: FotoLida[] = []
      const conhecidas = new Set(lidas.value.map(f => f.chave))
      for (const entrada of [...props.fotos]) {
        if (conhecidas.has(entrada.chave) || falharam.has(entrada.chave)) continue
        conhecidas.add(entrada.chave)
        try {
          novas.push(markRaw(await lerFoto(entrada.chave, entrada.arquivo)))
        } catch (erro) {
          falharam.add(entrada.chave)
          toast.add({
            title: erro instanceof FotoNaoAbre
              ? `Não consegui abrir a foto ${entrada.arquivo.name}. Mande em JPG ou PNG.`
              : `Não consegui abrir a foto ${entrada.arquivo.name}.`,
            color: 'error',
            duration: 6000
          })
        }
      }
      // a que saiu da entrada enquanto era lida não entra
      const ainda = new Set(props.fotos.map(f => f.chave))
      novas.filter(f => !ainda.has(f.chave)).forEach(liberarFoto)
      const ficam = novas.filter(f => ainda.has(f.chave))
      if (ficam.length) chegaram(ficam)
    } while (deNovo)
  } finally {
    lendo.value = false
  }
  if (abrindo.value) {
    abrindo.value = false
    iniciar()
  }
}

watch(() => props.fotos.map(f => f.chave).join('|'), () => void sincronizar(), { immediate: true })

onBeforeUnmount(() => lidas.value.forEach(liberarFoto))

// o estado da mesma folha, com layout e folhas, reabre como estava; senão começa na escolha
function iniciar() {
  const r = deEstado(props.estado, folha.value, lidas.value)
  if (!r) return
  layout.value = r.layout
  montou.value = true
  const novas = lidas.value.filter(f => !r.conhecidas.has(f.chave))
  paginas.value = novas.length && r.paginas.length
    ? colocarFotosNovas(r.paginas, novas, r.layout, folha.value).paginas
    : r.paginas
  etapa.value = paginas.value.length ? 'folhas' : 'escolha'
}

// ---------------------------------------------------------------- escolha de todas e folha

function rolarParaOTopo() {
  window.scrollTo({ top: 0 })
}

function entradas() {
  return lidas.value.map(foto => ({ foto }))
}

// a mesma que já valia, com folhas montadas, volta a elas como estavam; outra remonta tudo
function escolherTodas(l: LayoutMontagem) {
  if (l !== layout.value || !paginas.value.length) {
    layout.value = l
    paginas.value = montarTodas(entradas(), l, folha.value)
  }
  montou.value = true
  etapa.value = 'folhas'
  rolarParaOTopo()
}

function montarDeNovo() {
  if (layout.value) paginas.value = montarTodas(entradas(), layout.value, folha.value)
}

function voltarParaEscolha() {
  etapa.value = 'escolha'
  rolarParaOTopo()
}

// A4 ↔ A3: remonta tudo no layout de quem começou, sem perguntar; se ele não cabe na folha
// nova, esquece o layout e volta à escolha
watch(folha, (nova) => {
  fecharEditor()
  if (!layout.value) return
  if (layoutCabe(layout.value, nova)) {
    paginas.value = montarTodas(entradas(), layout.value, nova)
  } else {
    layout.value = null
    paginas.value = []
    etapa.value = 'escolha'
  }
})

const modeloFolha = computed({
  get: () => folha.value,
  set: (v) => {
    if (v) folha.value = v
  }
})

const quadrosFolha = computed(() => props.folhas.map(f => ({ value: f.tamanho, label: f.tamanho, titulo: f.titulo, detalhe: f.detalhe })))

const subtitulo = computed(() =>
  `${plural(lidas.value.length, 'foto', 'fotos')} na folha ${folha.value}. Vale para todas; depois você muda o que quiser, folha por folha ou foto por foto.`
)

// ---------------------------------------------------------------- o estado sai

let emitido = ''

// só com nenhuma folha aberta no editor: durante a edição, sai no Confirmar ou no Cancelar
watch([paginas, layout, lidas, aberta, folha, abrindo], () => {
  if (!montou.value || aberta.value !== null || abrindo.value) return
  const novo = paraEstado(folha.value, layout.value, lidas.value.map(f => f.chave), paginas.value)
  const texto = JSON.stringify(novo)
  if (texto === emitido) return
  emitido = texto
  emit('update:estado', novo)
})

// ---------------------------------------------------------------- concluir

const gerando = ref(false)
const progresso = ref<{ atual: number, total: number } | null>(null)

async function concluir() {
  const comFoto = paginas.value.filter(p => p.itens.length).length
  if (gerando.value || !comFoto) return
  gerando.value = true
  progresso.value = { atual: 0, total: comFoto }
  try {
    const arquivo = await gerarPdfFolhas(paginas.value, folha.value, props.tamanhoMaximo, (atual, total) => {
      progresso.value = { atual, total }
    })
    emit('pronto', { arquivo, tamanho: folha.value, folhas: comFoto })
  } catch (erro) {
    toast.add({
      title: erro instanceof MontagemGrandeDemais ? erro.message : 'Não consegui montar as folhas. Tente de novo.',
      color: 'error',
      duration: 6000
    })
  } finally {
    gerando.value = false
    progresso.value = null
  }
}

// a primeira foto nova vai na vaga tocada; durante o PDF, não
function adicionarNaVaga(vaga: Vaga) {
  if (gerando.value || aberta.value === null) return
  alvo = { pagina: aberta.value, vaga }
  emit('adicionar')
}
</script>

<template>
  <div>
    <div
      v-if="abrindo"
      class="flex flex-col items-center gap-3 py-16 text-sm text-muted"
    >
      <UIcon
        name="i-lucide-loader-circle"
        class="size-8 animate-spin text-primary"
      />
      Abrindo as fotos…
    </div>

    <MontagemEscolha
      v-else-if="etapa === 'escolha'"
      titulo="Como ficam as fotos na folha?"
      :subtitulo="subtitulo"
      :folha="folha"
      :marcado="layout"
      :voltar-desabilitado="lendo"
      @escolher="escolherTodas"
      @voltar="emit('cancelar')"
      @rolar="rolarParaOTopo"
    >
      <template
        v-if="folhas.length > 1"
        #abaixo
      >
        <URadioGroup
          v-model="modeloFolha"
          legend="Tamanho da folha"
          :items="quadrosFolha"
          variant="card"
          orientation="horizontal"
          indicator="hidden"
          :ui="{
            legend: 'text-base font-semibold text-highlighted mb-2',
            fieldset: 'grid grid-cols-2 gap-2',
            item: 'relative p-3 justify-center text-center has-data-[state=checked]:bg-primary/10 has-data-[state=checked]:border-primary',
            label: 'text-2xl font-bold'
          }"
        >
          <template #label="{ item }">
            <UIcon
              v-if="item.value === folha"
              name="i-lucide-circle-check"
              class="absolute top-2 right-2 size-5 text-primary"
            />
            {{ item.label }}
          </template>
          <template #description="{ item }">
            <span class="block font-medium text-highlighted">{{ item.titulo }}</span>
            <span
              v-for="(linha, i) in item.detalhe"
              :key="i"
              class="block text-xs"
            >{{ linha }}</span>
          </template>
        </URadioGroup>
      </template>
    </MontagemEscolha>

    <MontagemFolhas
      v-else
      :paginas="paginas"
      :folha="folha"
      :lendo="lendo"
      :gerando="gerando"
      :progresso="progresso"
      :preco-folha="precoFolha"
      @abrir="abrir"
      @mais="maisUma"
      @montar-de-novo="montarDeNovo"
      @voltar="voltarParaEscolha"
      @concluir="concluir"
    />

    <LazyMontagemEditor
      v-if="editorUsado"
      v-model:paginas="paginas"
      v-model:aviso="aviso"
      :open="aberta !== null"
      :indice="indiceEditor"
      :folha="folha"
      :layout-todas="layout"
      :fotos="lidas"
      :original="antesDoEditor"
      :gerando="gerando"
      @confirmar="confirmarEditor"
      @cancelar="cancelarEditor"
      @tirar-folha="tirarFolhaAberta"
      @adicionar="adicionarNaVaga"
    />
  </div>
</template>
