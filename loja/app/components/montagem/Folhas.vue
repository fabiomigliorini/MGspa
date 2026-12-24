<script setup lang="ts">
// A lista das folhas montadas, em miniatura: tocar numa abre o editor; o + põe uma folha vazia
// no fim. Embaixo, o aviso das fotos borradas, o resumo e o Concluir, que gera o PDF.
const props = defineProps<{
  paginas: PaginaFotos[]
  folha: Tamanho
  lendo: boolean
  gerando: boolean
  progresso: { atual: number, total: number } | null
  precoFolha?: number | null
}>()

const emit = defineEmits<{
  abrir: [number]
  mais: []
  montarDeNovo: []
  voltar: []
  concluir: []
}>()

const confirmar = useConfirmar()

// a miniatura só redesenha a folha que mudou, e 150 ms depois da última mudança
const miniaturas = ref<string[]>([])
let assinaturas: string[] = []
const largura = 240 * Math.min(2, window.devicePixelRatio || 1)

function assinatura(p: PaginaFotos): string {
  return JSON.stringify([
    props.folha,
    p.vazias,
    p.itens.map(it => [it.foto.chave, !!(it.foto as FotoLida).previa?.complete, it.x, it.y, it.w, it.h, it.rot, it.corte, it.conter, it.linha])
  ])
}

function redesenhar() {
  const novas = props.paginas.map(assinatura)
  const urls = [...miniaturas.value]
  novas.forEach((a, i) => {
    if (assinaturas[i] !== a) urls[i] = desenharMiniatura(props.paginas[i]!, props.folha, largura)
  })
  urls.length = novas.length
  assinaturas = novas
  miniaturas.value = urls
}

redesenhar()
watchDebounced(() => [props.paginas, props.folha], redesenhar, { debounce: 150 })

const borradasPorFolha = computed(() => props.paginas.map(p => p.itens.filter(itemBorrado).length))
const borradas = computed(() => borradasPorFolha.value.reduce((a, b) => a + b, 0))

const comFoto = computed(() => props.paginas.filter(p => p.itens.length).length)
const fotos = computed(() => props.paginas.reduce((soma, p) => soma + p.itens.length, 0))

const proporcao = computed(() => (props.folha === 'A3' ? 'aspect-[297/420]' : 'aspect-[210/297]'))

async function montarDeNovo() {
  const ok = await confirmar({
    titulo: 'Montar de novo?',
    mensagem: 'Todas as fotos voltam para as folhas como no começo, na ordem. As fotos tiradas voltam, e as cópias a mais e os ajustes se perdem.'
  })
  if (ok) emit('montarDeNovo')
}
</script>

<template>
  <div class="space-y-4">
    <p class="text-sm text-muted">
      Toque numa folha para mexer nas fotos dela.
    </p>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <div
        v-for="(p, i) in paginas"
        :key="i"
        class="flex flex-col items-center gap-1"
      >
        <button
          type="button"
          class="relative w-full bg-default shadow-md"
          :class="proporcao"
          :aria-label="`Folha ${i + 1}`"
          @click="emit('abrir', i)"
        >
          <img
            v-if="miniaturas[i]"
            :src="miniaturas[i]"
            alt=""
            class="size-full"
          >
          <UTooltip
            v-if="borradasPorFolha[i]"
            text="Tem foto que vai sair borrada"
          >
            <span class="absolute top-1 right-1 flex size-6 items-center justify-center rounded-full bg-warning text-sm font-bold text-inverted">!</span>
          </UTooltip>
        </button>
        <span class="text-sm text-muted">Folha {{ i + 1 }}</span>
      </div>

      <div class="flex flex-col items-center gap-1">
        <UButton
          color="neutral"
          variant="outline"
          icon="i-lucide-plus"
          class="w-full justify-center border-dashed"
          :class="proporcao"
          :ui="{ leadingIcon: 'size-10 text-dimmed' }"
          aria-label="Mais uma folha"
          @click="emit('mais')"
        />
        <span class="text-sm text-muted">Mais uma folha</span>
      </div>
    </div>

    <p
      v-if="borradas"
      class="flex items-start gap-2 text-sm text-warning"
    >
      <UIcon
        name="i-lucide-triangle-alert"
        class="size-5 shrink-0"
      />
      <span v-if="borradas === 1">1 foto vai sair borrada (as folhas com !): a foto é pequena para o tamanho.</span>
      <span v-else>{{ borradas }} fotos vão sair borradas (as folhas com !): a foto é pequena para o tamanho.</span>
    </p>

    <UButton
      label="Montar de novo"
      icon="i-lucide-rotate-ccw"
      color="neutral"
      variant="outline"
      :disabled="gerando || lendo"
      @click="montarDeNovo"
    />

    <p class="text-sm text-toned">
      {{ plural(comFoto, 'folha', 'folhas') }} {{ folha }} · {{ plural(fotos, 'foto', 'fotos') }}<template v-if="typeof precoFolha === 'number'">
        · <strong class="text-highlighted">{{ formataMoeda(comFoto * precoFolha) }}</strong>
      </template>
    </p>

    <div
      v-if="gerando && progresso"
      class="space-y-1"
    >
      <p class="text-sm text-muted">
        Montando a folha {{ progresso.atual }} de {{ progresso.total }}…
      </p>
      <UProgress
        :model-value="progresso.atual"
        :max="progresso.total"
      />
    </div>

    <div class="flex items-center gap-2 pt-2">
      <UButton
        label="Voltar"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        size="lg"
        :disabled="gerando || lendo"
        @click="emit('voltar')"
      />
      <UButton
        label="Concluir"
        size="xl"
        block
        class="flex-1"
        :loading="gerando"
        :disabled="!comFoto || lendo"
        @click="emit('concluir')"
      />
    </div>
  </div>
</template>
