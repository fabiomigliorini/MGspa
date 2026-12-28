<script setup lang="ts">
// O documento que é um PDF (o espelho do ponto), na página de assinar: as páginas desenhadas na
// largura da tela, porque o navegador do celular não mostra PDF dentro da página. O botão abre o
// PDF inteiro, para ampliar.
const props = defineProps<{ url: string }>()

const { $api } = useNuxtApp()

// a largura do desenho, em pixels: sobra resolução para ampliar com os dedos
const LARGURA = 1800

const paginas = ref<string[]>([])
const situacao = ref<'abrindo' | 'aberto' | 'erro'>('abrindo')

async function abrir() {
  situacao.value = 'abrindo'
  try {
    const arquivo = await $api<Blob>(props.url, { responseType: 'blob' })
    const { doc, fechar } = await abrirPdf(arquivo)
    try {
      const lidas: string[] = []
      for (let n = 1; n <= doc.numPages; n++) {
        const canvas = await desenharPagina(doc, n, largura => LARGURA / largura)
        lidas.push(canvas.toDataURL('image/png'))
      }
      paginas.value = lidas
    } finally {
      fechar()
    }
    situacao.value = 'aberto'
  } catch {
    situacao.value = 'erro'
  }
}

onMounted(abrir)
</script>

<template>
  <div class="space-y-3">
    <div
      v-if="situacao === 'abrindo'"
      class="flex justify-center py-16"
    >
      <UIcon
        name="i-lucide-loader-circle"
        class="size-8 animate-spin text-muted"
      />
    </div>
    <UEmpty
      v-else-if="situacao === 'erro'"
      icon="i-lucide-wifi-off"
      title="Não consegui abrir o PDF"
      variant="naked"
      :actions="[{ label: 'Tentar de novo', variant: 'link', onClick: () => abrir() }]"
    />
    <img
      v-for="(pagina, i) in paginas"
      :key="i"
      :src="pagina"
      :alt="`Página ${i + 1} do documento`"
      class="w-full"
    >
    <UButton
      label="Abrir o PDF"
      icon="i-lucide-file-text"
      variant="outline"
      size="xl"
      block
      :to="url"
      target="_blank"
      external
    />
  </div>
</template>
