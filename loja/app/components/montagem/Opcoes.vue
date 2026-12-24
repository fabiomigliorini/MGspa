<script setup lang="ts">
// As opções de layout em duas colunas: "Várias por folha" (as grades) e os tamanhos de porta
// retrato, com o personalizado no fim. A marcada fica destacada; o tamanho que não cabe na folha
// fica desabilitado com o motivo (nunca some). Com a foto, avisa os tamanhos em que ela sai
// borrada (só avisa, não impede).
const props = defineProps<{
  folha: Tamanho
  marcado: string | null
  // só a coluna dos tamanhos: o tamanho de uma foto
  soTamanhos?: boolean
  foto?: FotoMedida | null
}>()

defineEmits<{
  escolher: [LayoutMontagem]
  personalizado: []
}>()

// a vaga em cm com uma casa: 98,5 mm → 9,9
function cm(mm: number): string {
  return (Math.round(mm) / 10).toFixed(1).replace('.', ',')
}

function medida(v: Vaga): string {
  return `${cm(v.w)} × ${cm(v.h)} cm`
}

const grades = computed(() => GRADES.map((g) => {
  const vagas = vagasDoLayout(g.chave, props.folha)
  return {
    grade: g,
    titulo: g.nome ? `${g.n} por folha, ${g.nome}` : `${g.n} por folha`,
    legenda: g.chave === 'mosaico'
      ? `Uma deitada de ${medida(vagas[0]!)} e duas de pé de ${medida(vagas[1]!)}`
      : `Vagas de ${medida(vagas[0]!)}`
  }
}))

const tamanhos = computed(() => TAMANHOS_FOTO.map((chave) => {
  const t = medidaDoLayout(chave)!
  const cabe = cabeNaFolha(t, props.folha)
  return {
    chave,
    titulo: `${t.l / 10} × ${t.a / 10} cm`,
    cabe,
    legenda: cabe
      ? `Cabem ${quantasCabem(t, props.folha)} por folha ${props.folha}; a foto é recortada no formato`
      : props.folha === 'A4' ? 'Não cabe no A4: só no A3' : `Não cabe no ${props.folha}`,
    borrada: cabe && !!props.foto && dpiNoTamanho(props.foto, t) < DPI_MINIMO
  }
}))

// o personalizado marcado: o tamanho que não é um dos padrões
const personalizado = computed(() => {
  const m = props.marcado
  if (!m || ehGrade(m) || TAMANHOS_FOTO.includes(m as LayoutMontagem) || !medidaDoLayout(m)) return null
  return m.split('x').map(n => n.replace('.', ',')).join(' × ') + ' cm'
})
</script>

<template>
  <div
    class="grid gap-6"
    :class="soTamanhos ? '' : 'sm:grid-cols-2'"
  >
    <section
      v-if="!soTamanhos"
      class="space-y-1"
    >
      <h3 class="text-base font-semibold text-highlighted mb-2">
        Várias por folha
      </h3>
      <UButton
        v-for="g in grades"
        :key="g.grade.chave"
        color="neutral"
        variant="ghost"
        block
        class="justify-start gap-3 p-3 text-left"
        :class="marcado === g.grade.chave ? 'bg-primary/10' : ''"
        @click="$emit('escolher', g.grade.chave)"
      >
        <MontagemIconeGrade
          :grade="g.grade"
          :folha="folha"
          :marcado="marcado === g.grade.chave"
        />
        <span class="flex-1 min-w-0">
          <span
            class="block font-medium"
            :class="marcado === g.grade.chave ? 'text-primary' : 'text-highlighted'"
          >{{ g.titulo }}</span>
          <span class="block text-sm font-normal text-muted">{{ g.legenda }}</span>
        </span>
        <UIcon
          :name="marcado === g.grade.chave ? 'i-lucide-check' : 'i-lucide-chevron-right'"
          class="size-5 shrink-0"
          :class="marcado === g.grade.chave ? 'text-primary' : 'text-dimmed'"
        />
      </UButton>
    </section>

    <section class="space-y-1">
      <h3 class="text-base font-semibold text-highlighted mb-2">
        Tamanhos Tradicionais de Porta Retrato
      </h3>
      <UButton
        v-for="t in tamanhos"
        :key="t.chave"
        color="neutral"
        variant="ghost"
        block
        :disabled="!t.cabe"
        class="justify-start gap-3 p-3 text-left"
        :class="marcado === t.chave ? 'bg-primary/10' : ''"
        @click="$emit('escolher', t.chave)"
      >
        <span class="flex-1 min-w-0">
          <span
            class="block font-medium"
            :class="marcado === t.chave ? 'text-primary' : 'text-highlighted'"
          >{{ t.titulo }}</span>
          <span class="block text-sm font-normal text-muted">{{ t.legenda }}</span>
          <span
            v-if="t.borrada"
            class="block text-sm font-normal text-warning"
          >Foto pequena para este tamanho: vai sair borrada</span>
        </span>
        <UIcon
          :name="marcado === t.chave ? 'i-lucide-check' : 'i-lucide-chevron-right'"
          class="size-5 shrink-0"
          :class="marcado === t.chave ? 'text-primary' : 'text-dimmed'"
        />
      </UButton>
      <UButton
        color="neutral"
        variant="ghost"
        block
        class="justify-start gap-3 p-3 text-left"
        :class="personalizado ? 'bg-primary/10' : ''"
        @click="$emit('personalizado')"
      >
        <span class="flex-1 min-w-0">
          <span
            class="block font-medium"
            :class="personalizado ? 'text-primary' : 'text-highlighted'"
          >Tamanho personalizado</span>
          <span class="block text-sm font-normal text-muted">{{ personalizado ?? 'Você digita a largura e a altura' }}</span>
        </span>
        <UIcon
          :name="personalizado ? 'i-lucide-check' : 'i-lucide-chevron-right'"
          class="size-5 shrink-0"
          :class="personalizado ? 'text-primary' : 'text-dimmed'"
        />
      </UButton>
    </section>
  </div>
</template>
