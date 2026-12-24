<script setup lang="ts">
// A pergunta antes do que não tem volta (começar de novo, tirar as fotos do pedido). Aberta
// pelo useConfirmar: responde true no confirmar, false no cancelar ou ao fechar.
withDefaults(defineProps<{
  titulo: string
  mensagem: string
  cancelar?: string
  confirmar?: string
  cor?: 'primary' | 'error'
}>(), {
  cancelar: 'Cancelar',
  confirmar: 'OK',
  cor: 'primary'
})

const emit = defineEmits<{ close: [boolean] }>()
</script>

<template>
  <UModal
    :title="titulo"
    :description="mensagem"
    :close="false"
    :ui="{ footer: 'justify-end' }"
  >
    <template #footer>
      <UButton
        :label="cancelar"
        color="neutral"
        variant="ghost"
        @click="emit('close', false)"
      />
      <UButton
        :label="confirmar"
        :color="cor"
        @click="emit('close', true)"
      />
    </template>
  </UModal>
</template>
