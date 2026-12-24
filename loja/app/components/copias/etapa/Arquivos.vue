<script setup lang="ts">
// O começo: o setor do pedido, os pedidos deste celular nele e o que vai imprimir. Escolhidos,
// os arquivos já seguem para as etapas deles, sem lista.
const { setor, balcao, itens, abrindo, adicionar } = usePedidoCopias()
const { emAberto } = usePedidos()
const { escolherFotos, escolherPdfs } = useSeletorArquivos(arquivos => void adicionar(arquivos))

const pedidosDoSetor = computed(() => emAberto.value.filter(p => p.codsetor === setor.value.codsetor))
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-xl font-semibold text-center text-highlighted">
      {{ setor.setor }}
    </h1>

    <UCard
      v-if="!balcao && pedidosDoSetor.length && !itens.length"
      :ui="{ header: 'py-3 sm:py-3', body: 'p-0 sm:p-0' }"
    >
      <template #header>
        <h2 class="text-sm text-muted">
          Seus pedidos em {{ setor.setor }}
        </h2>
      </template>
      <ul class="divide-y divide-default">
        <li
          v-for="p in pedidosDoSetor"
          :key="p.token"
        >
          <NuxtLink
            :to="`/copias/atendimento/${p.token}`"
            class="flex items-center gap-3 px-4 py-3 hover:bg-elevated/50"
          >
            <div class="flex-1 min-w-0">
              <p class="font-medium text-highlighted">
                Atendimento {{ formataCodigo(p.codatendimento) }}
              </p>
              <p class="text-sm text-muted">
                Desde {{ formataTimestamp(p.criacao) }}
              </p>
            </div>
            <UIcon
              name="i-lucide-chevron-right"
              class="size-5 text-dimmed"
            />
          </NuxtLink>
        </li>
      </ul>
    </UCard>

    <div
      v-if="abrindo"
      class="flex flex-col items-center gap-3 py-12 text-muted"
    >
      <UIcon
        name="i-lucide-loader-circle"
        class="size-8 animate-spin"
      />
      Abrindo os arquivos…
    </div>

    <template v-else>
      <h2 class="text-lg font-semibold text-center text-highlighted">
        O que vai imprimir?
      </h2>
      <div class="grid gap-3 sm:grid-cols-2">
        <CopiasQuadro
          icone="i-copias-fotos"
          titulo="Fotos"
          descricao="Da galeria, várias de uma vez, montadas em folhas de fotos"
          @click="escolherFotos"
        />
        <CopiasQuadro
          icone="i-lucide-file-text"
          titulo="PDFs"
          descricao="Vários de uma vez. Word, PowerPoint ou Excel: salve como PDF antes (no computador: Arquivo › Salvar como › PDF; no celular: Compartilhar › Imprimir › salvar em PDF)."
          @click="escolherPdfs"
        />
      </div>
    </template>
  </div>
</template>
