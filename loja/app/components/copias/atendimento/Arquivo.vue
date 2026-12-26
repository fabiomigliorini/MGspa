<script setup lang="ts">
// Um arquivo do pedido: a prévia em cima, o que vai sair e o valor embaixo. Sem o nome do
// arquivo: a prévia mostra o que é.
const props = defineProps<{
  arquivo: ArquivoAtendimento
  numero: number
  // undefined: ainda baixando; null: sem prévia
  previa: File | null | undefined
}>()

const altura = useAlturaPrevia(true)

const titulo = computed(() => {
  const a = props.arquivo
  return a.fotos
    ? `Fotos (${a.fotos}) · ${plural(a.paginas, 'folha', 'folhas')}`
    : `Arquivo ${props.numero} · ${plural(a.paginas, 'página', 'páginas')}`
})
</script>

<template>
  <UCard :ui="{ header: 'p-3 sm:p-3 bg-elevated', body: 'flex items-start gap-2' }">
    <!-- sem prévia (apagado ou não baixou), a faixa some inteira -->
    <template
      v-if="previa !== null"
      #header
    >
      <div
        v-if="previa === undefined"
        class="flex items-center justify-center"
        :style="{ height: `${altura}px` }"
      >
        <UIcon
          name="i-lucide-loader-circle"
          class="size-8 animate-spin text-muted"
        />
      </div>
      <CopiasPrevia
        v-else
        :arquivo="previa"
        :altura="altura"
      />
    </template>

    <div class="flex-1 min-w-0">
      <p class="font-medium text-highlighted">
        {{ titulo }}
      </p>
      <p class="text-sm text-muted">
        {{ arquivo.opcoes }}
      </p>
    </div>
    <span
      v-if="arquivo.valor !== null"
      class="font-semibold text-highlighted"
    >{{ formataMoeda(arquivo.valor) }}</span>
  </UCard>
</template>
