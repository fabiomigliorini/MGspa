<script setup lang="ts">
// "Quais páginas vai imprimir?", só no PDF de mais de uma página. Com Só algumas, o campo e as
// miniaturas andam juntos; o Continuar corta o PDF no celular.
const pedido = usePedidoCopias()
const { documentos, irPara, escolherPaginas } = pedido
const item = pedido.itemAtual.value!
const toast = useToast()

const total = computed(() => item.paginasOriginal ?? 0)
const modo = ref<'todas' | 'algumas'>(item.selecao ? 'algumas' : 'todas')
const texto = ref(item.selecao ?? '')
const marcadas = ref<number[]>(item.selecao ? (lerPaginas(item.selecao, total.value).paginas ?? []) : [])
const erro = ref<string | undefined>()
const cortando = ref(false)

const leitura = computed(() => lerPaginas(texto.value, total.value))

// escrever no campo marca as miniaturas; o texto que não vale deixa as marcas como estavam e o
// erro aparece enquanto escreve. O do campo vazio, só no Continuar
watch(texto, (t) => {
  erro.value = undefined
  if (!t.trim()) marcadas.value = []
  else if (leitura.value.paginas) marcadas.value = leitura.value.paginas
})

// tocar reescreve o campo na forma curta
function marcar(paginas: number[]) {
  marcadas.value = paginas
  texto.value = escreverPaginas(paginas)
}

// ---- os atalhos Coloridas / Preto e branco: uma sugestão, o cliente confere nas miniaturas
const procurando = ref<'cor' | 'pb' | null>(null)
const progresso = ref({ feitas: 0, total: 0 })
const alturaPrevia = useAlturaPrevia()
let busca: AbortController | null = null

async function marcarPorCor(qual: 'cor' | 'pb') {
  if (!item.original) return
  procurando.value = qual
  try {
    if (!item.coloridas) {
      busca = new AbortController()
      item.coloridas = await acharColoridas(item.original, (feitas, total) => {
        progresso.value = { feitas, total }
      }, busca.signal)
    }
    const paginas = item.coloridas.flatMap((cor, i) => (cor === (qual === 'cor') ? [i + 1] : []))
    if (!paginas.length) {
      toast.add({
        title: qual === 'cor' ? 'Não achei página colorida neste arquivo.' : 'Todas as páginas deste arquivo têm cor.',
        color: 'neutral'
      })
      return
    }
    marcar(paginas)
  } catch (e) {
    if (!foiCancelado(e)) {
      toast.add({ title: 'Não consegui procurar as cores deste PDF aqui. Marque tocando nas páginas.', color: 'error' })
    }
  } finally {
    procurando.value = null
    busca = null
  }
}

function pararBusca() {
  busca?.abort()
}
watch(modo, m => m === 'todas' && pararBusca())
onBeforeUnmount(pararBusca)

const modos = computed(() => [
  { value: 'todas', label: 'Todas', description: `As ${total.value} páginas do arquivo`, icon: 'i-copias-todas' },
  { value: 'algumas', label: 'Só algumas', description: 'Você diz quais, como 10-20, 30-35', icon: 'i-copias-algumas' }
])

async function continuar() {
  let selecao: string | null = null
  let paginas: number[] = []
  if (modo.value === 'algumas') {
    if (leitura.value.erro) {
      erro.value = leitura.value.erro
      return
    }
    paginas = leitura.value.paginas!
    selecao = escreverPaginas(paginas)
  }
  cortando.value = true
  try {
    await escolherPaginas(item, selecao, paginas)
    irPara('como', item.chave)
  } catch (e) {
    toast.add({
      title: e instanceof PdfProtegido
        ? 'Este PDF é protegido e não dá para separar as páginas. Escolha Todas ou mande um PDF sem proteção.'
        : 'Não deu para separar as páginas deste PDF. Tente de novo.',
      color: 'error'
    })
  } finally {
    cortando.value = false
  }
}
</script>

<template>
  <div class="space-y-4">
    <p class="text-sm text-center text-muted">
      Arquivo {{ documentos.indexOf(item) + 1 }} de {{ documentos.length }}
    </p>

    <CopiasPrevia
      v-if="modo === 'todas' && item.original"
      :arquivo="item.original"
      :altura="alturaPrevia"
    />

    <URadioGroup
      v-model="modo"
      legend="Quais páginas vai imprimir?"
      :items="modos"
      variant="card"
      orientation="horizontal"
      indicator="hidden"
      :ui="{ legend: 'text-lg font-semibold text-highlighted mb-2', fieldset: 'grid grid-cols-2 gap-2', item: 'p-3 justify-center has-data-[state=checked]:bg-primary/10', icon: 'size-10 text-primary' }"
    />

    <template v-if="modo === 'algumas'">
      <UFormField
        label="Quais páginas?"
        help="Ex.: 10-20, 30-35"
        :error="texto.trim() ? leitura.erro : erro"
      >
        <!-- o teclado inteiro: o numérico do iPhone não tem o traço nem a vírgula -->
        <UInput
          v-model="texto"
          size="lg"
          class="w-full"
        />
      </UFormField>

      <p class="text-sm text-muted">
        <template v-if="marcadas.length">
          Marcadas: <strong class="text-highlighted">{{ escreverPaginas(marcadas) }}</strong>
          ({{ marcadas.length }} de {{ total }} páginas).
        </template>
        <template v-else>
          Nenhuma página marcada.
        </template>
        Toque na página para marcar ou desmarcar, escreva no campo ou marque só as coloridas ou só as
        preto e branco.
      </p>

      <div class="grid grid-cols-2 gap-2">
        <UButton
          :label="procurando === 'cor' ? `${progresso.feitas} de ${progresso.total}` : 'Coloridas'"
          icon="i-lucide-palette"
          color="neutral"
          variant="outline"
          block
          :loading="procurando === 'cor'"
          :disabled="!!procurando"
          @click="marcarPorCor('cor')"
        />
        <UButton
          :label="procurando === 'pb' ? `${progresso.feitas} de ${progresso.total}` : 'Preto e branco'"
          icon="i-lucide-contrast"
          color="neutral"
          variant="outline"
          block
          :loading="procurando === 'pb'"
          :disabled="!!procurando"
          @click="marcarPorCor('pb')"
        />
      </div>

      <CopiasMiniaturas
        v-if="item.original"
        :arquivo="item.original"
        :model-value="marcadas"
        @update:model-value="marcar"
      />
    </template>

    <CopiasRodape
      rotulo="Continuar"
      :carregando="cortando"
      @continuar="continuar"
    />
  </div>
</template>
