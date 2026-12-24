<script setup lang="ts">
// A selfie de quem assina: a câmera da frente (espelhada, como um espelho), os gestos sorteados
// e o passo de agora. A conferência é do useDesafioRosto.
const props = defineProps<{
  codigo: string
  gestos: string[]
}>()

const emit = defineEmits<{ confirmou: [], vencido: [] }>()

const video = useTemplateRef<HTMLVideoElement>('video')

const { estado, indice, dica, mensagem, semVolta, gestoAtual, feito, recomecar } = useDesafioRosto({
  video,
  codigo: () => props.codigo,
  gestos: () => props.gestos,
  foto: true,
  aoConfirmar: () => emit('confirmou'),
  aoVencer: () => emit('vencido')
})

const passo = (g: string) => PASSOS[g as Gesto]

const instrucao = computed(() => {
  switch (estado.value) {
    case 'carregando':
      return { icone: 'i-lucide-hourglass', texto: 'Preparando a câmera…' }
    case 'frente':
      return { icone: 'i-lucide-scan-face', texto: 'Olhe de frente para a câmera' }
    case 'gesto': {
      const p = gestoAtual.value ? passo(gestoAtual.value) : undefined
      return { icone: p?.icone ?? 'i-lucide-circle-help', texto: p?.texto ?? gestoAtual.value ?? '' }
    }
    case 'final':
      return { icone: 'i-lucide-scan-face', texto: 'Olhe de frente para a câmera de novo' }
    case 'conferindo':
      return { icone: 'i-lucide-hourglass', texto: 'Conferindo…' }
    case 'confirmado':
      return { icone: 'i-lucide-circle-check', texto: 'Confirmado' }
    default:
      return { icone: 'i-lucide-circle-alert', texto: mensagem.value }
  }
})

const corInstrucao = computed(() => {
  if (estado.value === 'confirmado') return 'text-success'
  if (estado.value === 'erro') return 'text-error'
  return 'text-primary'
})
</script>

<template>
  <div class="flex flex-col items-center gap-4">
    <div class="relative size-70 max-w-full overflow-hidden rounded-lg bg-inverted">
      <video
        ref="video"
        autoplay
        playsinline
        muted
        class="absolute inset-0 size-full object-cover -scale-x-100"
      />
      <div
        v-if="estado === 'carregando'"
        class="absolute inset-0 flex items-center justify-center"
      >
        <UIcon
          name="i-lucide-loader-circle"
          class="size-12 animate-spin text-inverted"
        />
      </div>
    </div>

    <div class="flex flex-wrap justify-center gap-2">
      <UBadge
        v-for="(g, i) in gestos"
        :key="i"
        :icon="feito(i) ? 'i-lucide-check' : passo(g)?.icone"
        :label="passo(g)?.curto ?? g"
        :color="feito(i) ? 'success' : estado === 'gesto' && i === indice ? 'primary' : 'neutral'"
        :variant="feito(i) || (estado === 'gesto' && i === indice) ? 'solid' : 'subtle'"
        size="lg"
      />
    </div>

    <div class="flex items-center gap-3">
      <UIcon
        :name="instrucao.icone"
        class="size-8 shrink-0"
        :class="corInstrucao"
      />
      <div>
        <p class="text-lg font-semibold text-highlighted">
          {{ instrucao.texto }}
        </p>
        <p
          v-if="dica"
          class="text-sm text-muted"
        >
          {{ dica }}
        </p>
      </div>
    </div>

    <UButton
      v-if="estado === 'erro' && !semVolta"
      label="Tentar de novo"
      variant="link"
      @click="recomecar"
    />
  </div>
</template>
