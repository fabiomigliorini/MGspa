<script setup lang="ts">
// Uma página do PDF que só desenha quando aparece na tela (ou está perto de aparecer).
const props = defineProps<{
  numero: number
  largura: number
  altura: number
  desenhar: (numero: number, largura: number) => Promise<string | null>
  margem?: string
  raiz?: HTMLElement | null
}>()

const el = useTemplateRef<HTMLElement>('el')
const imagem = ref<string | null>(null)
let pedida = false

const { stop } = useIntersectionObserver(el, async ([entrada]) => {
  if (!entrada?.isIntersecting || pedida) return
  pedida = true
  stop()
  imagem.value = await props.desenhar(props.numero, Math.round(props.largura * (window.devicePixelRatio || 1)))
}, { root: () => props.raiz ?? undefined, rootMargin: props.margem ?? '300px' })
</script>

<template>
  <div
    ref="el"
    class="bg-default shadow-sm"
    :style="{ width: `${largura}px`, height: `${altura}px` }"
  >
    <img
      v-if="imagem"
      :src="imagem"
      :alt="`Página ${numero}`"
      class="size-full"
    >
  </div>
</template>
