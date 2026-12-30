<script setup lang="ts">
// A selfie de quem assina: a câmera da frente (espelhada, como um espelho), os gestos sorteados
// e o passo de agora. A conferência é do useDesafioRosto.
const props = defineProps<{
  codigo: string
  gestos: string[]
}>()

const emit = defineEmits<{ confirmou: [], vencido: [] }>()

const video = useTemplateRef<HTMLVideoElement>('video')

const { estado, passoAtual, dica, mensagem, semVolta, feito, agora, recomecar } = useDesafioRosto({
  video,
  codigo: () => props.codigo,
  gestos: () => props.gestos,
  aoConfirmar: () => emit('confirmou'),
  aoVencer: () => emit('vencido')
})

const passo = (g: string) => GESTOS[g as Gesto]

const instrucao = computed(() => {
  switch (estado.value) {
    case 'carregando':
      return { icone: 'i-lucide-hourglass', texto: 'Preparando a câmera…' }
    case 'confirmado':
      return { icone: 'i-lucide-circle-check', texto: 'Confirmado' }
    case 'erro':
      return { icone: 'i-lucide-circle-alert', texto: mensagem.value }
  }
  if (passoAtual.value === 'frente') return { icone: 'i-lucide-scan-face', texto: 'Olhe de frente para a câmera' }
  if (passoAtual.value === 'final') return { icone: 'i-lucide-scan-face', texto: 'Olhe de frente para a câmera de novo' }
  const p = passo(passoAtual.value)
  return { icone: p?.icone ?? 'i-lucide-circle-help', texto: p?.texto ?? passoAtual.value }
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
        :color="feito(i) ? 'success' : agora(i) ? 'primary' : 'neutral'"
        :variant="feito(i) || agora(i) ? 'solid' : 'subtle'"
        size="lg"
      />
    </div>

    <div class="flex items-center gap-3">
      <UIcon
        :name="estado === 'enviando' ? 'i-lucide-loader-circle' : instrucao.icone"
        class="size-8 shrink-0"
        :class="[corInstrucao, estado === 'enviando' ? 'animate-spin' : '']"
      />
      <div>
        <p class="text-lg font-semibold text-highlighted">
          {{ instrucao.texto }}
        </p>
        <p
          v-if="dica && estado !== 'erro'"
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
