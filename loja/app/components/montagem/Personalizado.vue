<script setup lang="ts">
// O tamanho personalizado: largura e altura em cm, uma casa. Com as duas medidas válidas, diz se
// cabe na folha e quantas cabem; com a foto, avisa se ela sai borrada nesse tamanho.
const props = defineProps<{
  folha: Tamanho
  // o layout marcado: se é um personalizado, os campos começam com a medida dele
  inicial: string | null
  foto?: FotoMedida | null
}>()

const emit = defineEmits<{
  escolher: [LayoutMontagem]
  voltar: []
}>()

function medidaInicial(): [number | null, number | null] {
  const m = props.inicial
  if (!m || ehGrade(m) || TAMANHOS_FOTO.includes(m as LayoutMontagem) || !medidaDoLayout(m)) return [null, null]
  const [l, a] = m.split('x').map(Number)
  return [l!, a!]
}

const [l0, a0] = medidaInicial()
const largura = ref<number | null>(l0)
const altura = ref<number | null>(a0)
const tentou = ref(false)

// uma casa decimal, como o campo mostra
function arredonda(v: number | null): number | null {
  return v === null || !Number.isFinite(v) ? null : Math.round(v * 10) / 10
}

function erro(v: number | null): string | undefined {
  const n = arredonda(v)
  if ((n === null && !tentou.value) || (n !== null && n >= MEDIDA_MINIMA)) return undefined
  return `No mínimo ${MEDIDA_MINIMA} cm`
}

function cm(mm: number): string {
  return String(mm / 10).replace('.', ',')
}

const area = computed(() => areaUtil(props.folha))
const maximo = computed(() => `${cm(area.value.l)} × ${cm(area.value.a)} cm`)

// a chave do tamanho, quando as duas medidas valem
const chave = computed(() => {
  const l = arredonda(largura.value)
  const a = arredonda(altura.value)
  return l !== null && a !== null && l >= MEDIDA_MINIMA && a >= MEDIDA_MINIMA ? chaveDoTamanho(l, a) : null
})

const resultado = computed(() => {
  if (!chave.value) return null
  const t = medidaDoLayout(chave.value)!
  if (!cabeNaFolha(t, props.folha)) return { cabe: false, quantas: 0, borrada: false }
  return {
    cabe: true,
    quantas: quantasCabem(t, props.folha),
    borrada: !!props.foto && dpiNoTamanho(props.foto, t) < DPI_MINIMO
  }
})

const formato = { style: 'unit', unit: 'centimeter', maximumFractionDigits: 1 } as const

// a medida que não cabe não faz nada: o aviso vermelho já está à vista
function continuar() {
  tentou.value = true
  if (chave.value && resultado.value?.cabe) emit('escolher', chave.value)
}
</script>

<template>
  <form
    class="space-y-4"
    @submit.prevent="continuar"
  >
    <div>
      <h2 class="text-lg font-semibold text-highlighted">
        Qual o tamanho da foto?
      </h2>
      <p class="text-sm text-muted">
        Até {{ maximo }} na folha {{ folha }}. A foto é recortada no formato.
      </p>
    </div>

    <div class="grid grid-cols-2 gap-3">
      <UFormField
        label="Largura"
        :error="erro(largura)"
      >
        <UInputNumber
          v-model="largura"
          :min="0"
          :step="0.1"
          :format-options="formato"
          :increment="false"
          :decrement="false"
          autofocus
          size="xl"
          class="w-full"
        />
      </UFormField>
      <UFormField
        label="Altura"
        :error="erro(altura)"
      >
        <UInputNumber
          v-model="altura"
          :min="0"
          :step="0.1"
          :format-options="formato"
          :increment="false"
          :decrement="false"
          size="xl"
          class="w-full"
        />
      </UFormField>
    </div>

    <template v-if="resultado">
      <p
        v-if="!resultado.cabe"
        class="text-sm text-error"
      >
        Não cabe no {{ folha }}: no máximo {{ maximo }}.
      </p>
      <template v-else>
        <p class="text-sm text-highlighted">
          Cabem {{ resultado.quantas }} por folha {{ folha }}.
        </p>
        <p
          v-if="resultado.borrada"
          class="text-sm text-warning"
        >
          Foto pequena para este tamanho: vai sair borrada
        </p>
      </template>
    </template>

    <div class="flex items-center gap-2 pt-2">
      <UButton
        label="Voltar"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        size="lg"
        @click="emit('voltar')"
      />
      <UButton
        type="submit"
        label="Continuar"
        size="xl"
        block
        class="flex-1"
      />
    </div>
  </form>
</template>
