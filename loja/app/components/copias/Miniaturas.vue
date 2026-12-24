<script setup lang="ts">
// As páginas do PDF em miniatura, 4 por linha, para marcar ou desmarcar com o toque. Desenha as
// que aparecem e as logo abaixo, uma de cada vez.
const props = defineProps<{
  arquivo: File
}>()

const marcadas = defineModel<number[]>({ required: true })

const { total, proporcao, falhou, desenhar } = usePaginasPdf(() => props.arquivo)

const grade = useTemplateRef<HTMLElement>('grade')
const { width } = useElementSize(grade)
// 4 por linha, com o espaço entre elas
const largura = computed(() => Math.max(40, Math.floor((width.value - 3 * 8) / 4)))

function alternar(n: number) {
  marcadas.value = marcadas.value.includes(n)
    ? marcadas.value.filter(p => p !== n)
    : [...marcadas.value, n].sort((a, b) => a - b)
}

// 240 px: nítida na tela densa do celular, em JPEG leve
function desenharMiniatura(n: number) {
  return desenhar(n, 240, 0.7)
}
</script>

<template>
  <p
    v-if="falhou"
    class="text-sm text-muted"
  >
    Não consegui mostrar as páginas deste arquivo aqui. Escreva no campo quais você quer.
  </p>
  <div
    v-else
    ref="grade"
    class="grid grid-cols-4 gap-2"
  >
    <button
      v-for="n in total ?? 0"
      :key="n"
      type="button"
      class="relative flex flex-col items-center gap-1 rounded-md p-1"
      :class="marcadas.includes(n) ? 'bg-primary/10' : ''"
      :aria-pressed="marcadas.includes(n)"
      @click="alternar(n)"
    >
      <CopiasPaginaPdf
        :numero="n"
        :largura="largura - 8"
        :altura="Math.round((largura - 8) * proporcao)"
        :desenhar="desenharMiniatura"
        margem="400px"
        :class="marcadas.includes(n) ? '' : 'opacity-40'"
      />
      <span class="flex items-center gap-1 text-xs text-muted">
        <UIcon
          :name="marcadas.includes(n) ? 'i-lucide-circle-check' : 'i-lucide-circle'"
          class="size-4"
          :class="marcadas.includes(n) ? 'text-primary' : 'text-dimmed'"
        />
        {{ n }}
      </span>
    </button>
  </div>
</template>
