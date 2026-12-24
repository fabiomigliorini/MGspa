<script setup lang="ts">
// A prévia do que vai ser impresso: a foto inteira, ou as páginas do PDF lado a lado numa faixa
// que rola de lado. Na faixa cabem umas duas e meia na largura; a página única aparece inteira.
// Tocar numa página abre ela grande.
const props = defineProps<{
  arquivo: File
  altura: number
}>()

const ehImagem = computed(() => props.arquivo.type.startsWith('image/'))
const imagem = computed(() => (ehImagem.value ? URL.createObjectURL(props.arquivo) : null))
watch(imagem, (_, antiga) => antiga && URL.revokeObjectURL(antiga))
onBeforeUnmount(() => imagem.value && URL.revokeObjectURL(imagem.value))

const { total, proporcao, falhou, desenhar } = usePaginasPdf(() => (ehImagem.value ? null : props.arquivo))

const faixa = useTemplateRef<HTMLElement>('faixa')
const { width: larguraFaixa } = useElementSize(faixa)

const alturaPagina = computed(() => {
  const largura = larguraFaixa.value || 320
  const cabe = (total.value ?? 1) > 1 ? (largura / 2.4) * proporcao.value : largura * proporcao.value
  return Math.round(Math.min(props.altura, cabe))
})
const larguraPagina = computed(() => Math.round(alturaPagina.value / proporcao.value))

// a página grande, do tamanho que cabe na tela
const aberta = ref<number | null>(null)
const { width: larguraTela, height: alturaTela } = useWindowSize()
const grande = computed(() => {
  const altura = Math.round(Math.min(alturaTela.value - 140, ((larguraTela.value - 48) * proporcao.value)))
  return { altura, largura: Math.round(altura / proporcao.value) }
})
</script>

<template>
  <div>
    <div
      v-if="ehImagem"
      class="flex justify-center"
    >
      <img
        :src="imagem!"
        alt=""
        class="max-w-full object-contain shadow-sm"
        :style="{ maxHeight: `${altura}px` }"
      >
    </div>

    <div
      v-else-if="falhou"
      class="flex flex-col items-center justify-center gap-2 text-sm text-muted"
      :style="{ height: `${Math.min(altura, 140)}px` }"
    >
      <UIcon
        name="i-lucide-eye-off"
        class="size-8"
      />
      Não consegui mostrar este arquivo aqui.
    </div>

    <div
      v-else
      ref="faixa"
      class="flex gap-3 overflow-x-auto pb-2"
    >
      <div
        v-for="n in total ?? 0"
        :key="n"
        class="flex flex-col items-center gap-1 shrink-0 first:ms-auto last:me-auto"
      >
        <button
          type="button"
          :disabled="(total ?? 0) < 2"
          @click="aberta = n"
        >
          <CopiasPaginaPdf
            :numero="n"
            :largura="larguraPagina"
            :altura="alturaPagina"
            :desenhar="desenhar"
            :raiz="faixa"
          />
        </button>
        <span
          v-if="(total ?? 0) > 1"
          class="text-xs text-muted"
        >{{ n }}</span>
      </div>
    </div>

    <UModal
      :open="aberta !== null"
      :title="`Página ${aberta} de ${total}`"
      :ui="{ content: 'max-w-fit', body: 'flex justify-center' }"
      @update:open="aberta = null"
    >
      <template #body>
        <CopiasPaginaPdf
          v-if="aberta"
          :key="aberta"
          :numero="aberta"
          :largura="grande.largura"
          :altura="grande.altura"
          :desenhar="desenhar"
        />
      </template>
    </UModal>
  </div>
</template>
