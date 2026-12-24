<script setup lang="ts">
// A escolha do layout (de todas as fotos ou de uma folha) e do tamanho de uma foto: as opções e,
// no lugar delas, o tamanho personalizado. O Voltar do personalizado volta às opções; o das
// opções é de quem usa. rolar: trocou o que aparece, quem usa leva ao topo.
const props = defineProps<{
  titulo: string
  subtitulo: string
  folha: Tamanho
  marcado: string | null
  soTamanhos?: boolean
  foto?: FotoMedida | null
  voltarDesabilitado?: boolean
}>()

const emit = defineEmits<{
  escolher: [LayoutMontagem]
  voltar: []
  rolar: []
}>()

const personalizado = ref(false)

function abrirPersonalizado() {
  personalizado.value = true
  emit('rolar')
}

// o voltar do aparelho passa por aqui também
function voltar() {
  if (personalizado.value) {
    personalizado.value = false
    emit('rolar')
  } else if (!props.voltarDesabilitado) {
    emit('voltar')
  }
}

defineExpose({ voltar })
</script>

<template>
  <MontagemPersonalizado
    v-if="personalizado"
    :folha="folha"
    :inicial="marcado"
    :foto="foto"
    @escolher="emit('escolher', $event)"
    @voltar="voltar"
  />
  <div
    v-else
    class="space-y-5"
  >
    <slot name="acima" />
    <div>
      <h2 class="text-lg font-semibold text-highlighted">
        {{ titulo }}
      </h2>
      <p class="text-sm text-muted">
        {{ subtitulo }}
      </p>
    </div>
    <slot name="abaixo" />
    <MontagemOpcoes
      :folha="folha"
      :marcado="marcado"
      :so-tamanhos="soTamanhos"
      :foto="foto"
      @escolher="emit('escolher', $event)"
      @personalizado="abrirPersonalizado"
    />
    <div class="pt-2">
      <UButton
        label="Voltar"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        size="lg"
        :disabled="voltarDesabilitado"
        @click="voltar"
      />
    </div>
  </div>
</template>
