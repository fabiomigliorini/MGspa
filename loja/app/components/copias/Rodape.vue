<script setup lang="ts">
// Os botões do fim da etapa: Voltar à esquerda e a ação da etapa ocupando o resto. Rolam com a
// página: ficam no fim, não presos na tela.
defineProps<{
  rotulo: string
  carregando?: boolean
  desabilitado?: boolean
}>()

defineEmits<{ continuar: [] }>()

const { podeVoltar, voltar } = usePedidoCopias()
</script>

<template>
  <div class="flex items-center gap-2 pt-2">
    <UButton
      v-if="podeVoltar"
      label="Voltar"
      icon="i-lucide-arrow-left"
      color="neutral"
      variant="ghost"
      size="lg"
      @click="voltar"
    />
    <UButton
      :label="rotulo"
      :loading="carregando"
      :disabled="desabilitado"
      size="xl"
      block
      class="flex-1"
      @click="$emit('continuar')"
    />
  </div>
</template>
