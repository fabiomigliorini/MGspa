<script setup lang="ts">
// Um quadro grande de tocar: o desenho, o nome e a explicação embaixo.
defineProps<{
  icone: string
  titulo: string
  descricao: string
}>()

defineEmits<{ click: [] }>()
</script>

<template>
  <UButton
    color="neutral"
    variant="outline"
    class="flex-col justify-start gap-2 p-5 text-center"
    @click="$emit('click')"
  >
    <UIcon
      :name="icone"
      class="size-12 text-primary"
    />
    <span class="text-base font-semibold text-highlighted">{{ titulo }}</span>
    <span class="text-sm font-normal text-muted">{{ descricao }}</span>
  </UButton>
</template>
