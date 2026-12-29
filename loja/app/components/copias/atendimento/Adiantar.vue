<script setup lang="ts">
// A senha do papel ainda sem arquivos: o cliente manda o pedido daqui, enquanto espera, e o
// pedido fica nesta senha, com o tempo que ele já esperou.
const props = defineProps<{
  atendimento: Atendimento
  token: string
}>()

// só a normal que ainda espera troca de fila: o servidor passa para a rápida no envio quando o
// pedido cabe, com o mesmo número do papel. A já chamada está sendo atendida e fica como está.
const texto = computed(() => {
  const a = props.atendimento
  return 'Adiante seu pedido daqui mesmo, enquanto espera.' + (a.fila === 'normal' && a.situacao === 'fila'
    ? ' Pedido pequeno vai para a fila rápida e quem adianta paga menos.'
    : ' Quem adianta paga menos.')
})
</script>

<template>
  <UEmpty
    icon="i-lucide-file-up"
    title="Ganhe tempo e desconto"
    :description="texto"
    variant="outline"
    size="xl"
    :avatar="{ ui: { icon: 'text-success' } }"
    :ui="{ title: 'text-success', body: 'w-full' }"
  >
    <template #body>
      <UButton
        label="Adiantar meu pedido"
        icon="i-lucide-upload"
        color="success"
        size="xl"
        block
        :to="{ path: `/copias/setor/${atendimento.slug ?? atendimento.codsetor}`, query: { senha: token } }"
      />
    </template>
  </UEmpty>
</template>
