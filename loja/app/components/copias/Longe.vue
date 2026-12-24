<script setup lang="ts">
// O cliente abriu o link longe do setor: confere se é lá que vai buscar. O pedido fica aqui;
// o mapa abre numa aba nova.
const props = defineProps<{
  setor: SetorCopias
  metros: number
}>()

defineEmits<{ confirmar: [] }>()

const mapa = computed(() => linkDoMapa(props.setor))
</script>

<template>
  <UEmpty
    icon="i-lucide-map-pin"
    :title="`Você está a ${formataDistancia(metros)} de ${setor.setor}`"
    description="O pedido fica pronto para retirar lá. É lá que você vai buscar?"
    variant="outline"
    size="lg"
    :actions="[
      { label: 'Sim, vou buscar lá', size: 'lg', onClick: () => $emit('confirmar') },
      ...(mapa ? [{ label: 'Ver no mapa', icon: 'i-lucide-map', color: 'neutral' as const, variant: 'ghost' as const, to: mapa, target: '_blank' }] : [])
    ]"
  />
</template>
