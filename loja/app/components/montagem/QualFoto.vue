<script setup lang="ts">
// "Qual foto vai aqui?": todas as fotos da montagem para pôr na vaga vazia, cada uma com quantas
// vezes já vai para o papel (ou "fora", se não está em folha nenhuma). O Adicionar pede foto
// nova à página: a primeira que chegar vai nesta vaga.
const props = defineProps<{
  fotos: FotoLida[]
  paginas: PaginaFotos[]
}>()

const aberto = defineModel<boolean>('open', { required: true })

const emit = defineEmits<{
  escolher: [FotoLida]
  adicionar: []
}>()

const vezes = computed(() => {
  const conta = new Map<string, number>()
  for (const p of props.paginas) {
    for (const it of p.itens) conta.set(it.foto.chave, (conta.get(it.foto.chave) ?? 0) + 1)
  }
  return conta
})
</script>

<template>
  <UModal
    v-model:open="aberto"
    title="Qual foto vai aqui?"
    :ui="{ footer: 'justify-end' }"
  >
    <template #body>
      <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
        <button
          v-for="f in fotos"
          :key="f.chave"
          type="button"
          class="relative aspect-square overflow-hidden rounded-md bg-muted"
          :aria-label="f.nome"
          @click="emit('escolher', f)"
        >
          <img
            :src="f.urlPrevia"
            alt=""
            class="size-full object-cover"
          >
          <UBadge
            v-if="vezes.get(f.chave)"
            :label="`${vezes.get(f.chave)}×`"
            color="neutral"
            variant="solid"
            size="sm"
            class="absolute right-1 bottom-1"
          />
          <UBadge
            v-else
            label="fora"
            color="warning"
            variant="solid"
            size="sm"
            class="absolute right-1 bottom-1"
          />
        </button>
        <UButton
          color="neutral"
          variant="outline"
          icon="i-lucide-plus"
          label="Adicionar"
          class="aspect-square flex-col justify-center border-dashed"
          :ui="{ leadingIcon: 'size-8 text-dimmed' }"
          @click="emit('adicionar')"
        />
      </div>
    </template>
    <template #footer>
      <UButton
        label="Cancelar"
        color="neutral"
        variant="ghost"
        tabindex="-1"
        @click="aberto = false"
      />
    </template>
  </UModal>
</template>
