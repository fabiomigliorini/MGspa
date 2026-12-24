<script setup lang="ts">
// O desenho de uma opção de "Várias por folha": a folha em pé nas proporções reais, com as vagas
// cheias. A borda e o espaço entre as vagas são exagerados de propósito, para aparecerem no
// tamanho de um ícone.
const props = defineProps<{
  grade: OpcaoGrade
  folha: Tamanho
  marcado?: boolean
}>()

const desenho = computed(() => {
  const papel = FOLHA_MM[props.folha]
  // em cm, como a folha
  const l = papel.l / 10
  const a = papel.a / 10
  const borda = 0.07 * l
  const espaco = 0.06 * l
  const largura = l - 2 * borda
  const altura = a - 2 * borda
  const g = props.grade
  let vagas: Vaga[]
  if (g.chave === 'mosaico') {
    // a altura dividida entre a grande e as pequenas na proporção das alturas reais
    const [grande, pequena] = vagasDoLayout('mosaico', props.folha)
    const hg = ((altura - espaco) * grande!.h) / (grande!.h + pequena!.h)
    const hp = altura - espaco - hg
    const wp = (largura - espaco) / 2
    vagas = [
      { x: borda, y: borda, w: largura, h: hg },
      { x: borda, y: borda + hg + espaco, w: wp, h: hp },
      { x: borda + wp + espaco, y: borda + hg + espaco, w: wp, h: hp }
    ]
  } else {
    const w = (largura - (g.colunas - 1) * espaco) / g.colunas
    const h = (altura - (g.linhas - 1) * espaco) / g.linhas
    vagas = Array.from({ length: g.colunas * g.linhas }, (_, k) => ({
      x: borda + (k % g.colunas) * (w + espaco),
      y: borda + Math.floor(k / g.colunas) * (h + espaco),
      w,
      h
    }))
  }
  return { l, a, vagas, traco: 0.03 * l }
})
</script>

<template>
  <svg
    :viewBox="`0 0 ${desenho.l} ${desenho.a}`"
    class="h-10 w-auto shrink-0"
    :class="marcado ? 'text-primary' : 'text-dimmed'"
    aria-hidden="true"
  >
    <rect
      :x="desenho.traco / 2"
      :y="desenho.traco / 2"
      :width="desenho.l - desenho.traco"
      :height="desenho.a - desenho.traco"
      fill="none"
      stroke="currentColor"
      :stroke-width="desenho.traco"
    />
    <rect
      v-for="(v, k) in desenho.vagas"
      :key="k"
      :x="v.x"
      :y="v.y"
      :width="v.w"
      :height="v.h"
      fill="currentColor"
    />
  </svg>
</template>
