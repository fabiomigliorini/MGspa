<script setup lang="ts">
// Assinar documento pelo celular: o link (ou o QR code) que a empresa mandou abre o documento
// inteiro (o texto ou, no espelho do ponto, o PDF) e quem assina. Quem abriu assina com o desenho
// e a selfie; quando todos assinam, a empresa assina por último com o certificado digital e o PDF
// fica aqui.
definePageMeta({ secao: { nome: 'Documentos' } })
useSeoMeta({ title: 'Assinar documento · MG Papelaria' })

const route = useRoute()
const token = String(route.params.token)

const { documento, naoEncontrado, error, refresh, pedirSelfie, assinar, urlPdf, urlOriginal } = useDocumento(token)

const voce = computed(() => documento.value?.assinaturas.find(a => a.voce))
const podeAssinar = computed(() => documento.value?.situacao === 'pendente' && !documento.value.assinado)
const hashCurto = computed(() => {
  const h = documento.value?.hash ?? ''
  return h ? `${h.slice(0, 4)}…${h.slice(-4)}` : ''
})

// o selo de cada um que assina: assinou, falta (pessoa), aguarda (a empresa, por último)
function selo(a: AssinaturaDocumento) {
  if (a.assinado) return { label: 'Assinou', color: 'success' as const }
  if (documento.value?.situacao === 'cancelado') return { label: 'Cancelado', color: 'neutral' as const }
  if (a.tipo === 'pessoa') return { label: 'Falta', color: 'warning' as const }
  return { label: 'Aguarda', color: 'neutral' as const }
}
</script>

<template>
  <UContainer class="max-w-xl py-4 sm:py-6">
    <UEmpty
      v-if="naoEncontrado"
      icon="i-lucide-search-x"
      title="Documento não encontrado"
      description="Confira se o link foi copiado inteiro ou se o QR foi lido inteiro."
      variant="naked"
      size="lg"
    />

    <UEmpty
      v-else-if="error"
      icon="i-lucide-wifi-off"
      title="Não consegui abrir o documento"
      variant="naked"
      size="lg"
      :actions="[{ label: 'Tentar de novo', variant: 'link', onClick: () => refresh() }]"
    />

    <div
      v-else-if="documento"
      class="space-y-4"
    >
      <header class="text-center">
        <h1 class="text-xl font-semibold text-highlighted">
          {{ documento.titulo }}
        </h1>
        <p class="text-sm text-muted">
          {{ documento.empresa }} · enviado em {{ formataData(documento.emitido) }}
        </p>
      </header>

      <UEmpty
        v-if="documento.situacao === 'pendente' && documento.assinado"
        icon="i-lucide-circle-check"
        title="Você assinou"
        :description="`Em ${formataTimestamp(documento.assinado)}. Quando todos assinarem, o PDF fica nesta página.`"
        variant="outline"
        size="xl"
        :avatar="{ ui: { icon: 'text-success' } }"
        :ui="{ title: 'text-success' }"
      />

      <UEmpty
        v-else-if="documento.situacao === 'concluido'"
        icon="i-lucide-badge-check"
        title="Assinado por todos"
        variant="outline"
        size="xl"
        :avatar="{ ui: { icon: 'text-primary' } }"
        :ui="{ body: 'w-full' }"
      >
        <template #body>
          <UButton
            label="Baixar o PDF"
            icon="i-lucide-download"
            size="xl"
            block
            :to="urlPdf"
            external
          />
        </template>
      </UEmpty>

      <UEmpty
        v-else-if="documento.situacao === 'cancelado'"
        icon="i-lucide-ban"
        title="Documento cancelado"
        :description="`Cancelado em ${formataTimestamp(documento.cancelado)} por ${documento.empresa}.`"
        variant="outline"
        size="xl"
      >
        <template
          v-if="documento.motivocancelamento"
          #body
        >
          <p class="text-sm whitespace-pre-line text-highlighted">
            Motivo: {{ documento.motivocancelamento }}
          </p>
        </template>
      </UEmpty>

      <UCard :ui="{ header: 'py-3 sm:py-3', body: 'p-0 sm:p-0' }">
        <template #header>
          <h2 class="text-sm text-muted">
            Quem assina
          </h2>
        </template>
        <ul class="divide-y divide-default">
          <li
            v-for="(a, i) in documento.assinaturas"
            :key="i"
            class="flex items-center gap-3 px-4 py-3 sm:px-6"
          >
            <UIcon
              :name="a.tipo === 'pessoa' ? 'i-lucide-user' : 'i-lucide-building-2'"
              class="size-5 shrink-0 text-muted"
            />
            <div class="flex-1 min-w-0">
              <p class="text-highlighted">
                {{ a.nome }}
              </p>
              <p
                v-if="a.voce"
                class="text-sm text-muted"
              >
                Você
              </p>
              <p
                v-if="a.tipo === 'filial'"
                class="text-sm text-muted"
              >
                Certificado digital · assina depois de todos
              </p>
            </div>
            <UBadge
              v-bind="selo(a)"
              variant="subtle"
            />
          </li>
        </ul>
      </UCard>

      <UCard :ui="{ header: 'py-3 sm:py-3' }">
        <template #header>
          <h2 class="text-sm text-muted">
            Documento
          </h2>
        </template>
        <DocumentoPdf
          v-if="documento.original"
          :url="urlOriginal"
        />
        <!-- o HTML do modelo, montado pelo servidor: o reset do Tailwind tira a numeração das
          listas e o tamanho das imagens, que voltam aqui -->
        <!-- eslint-disable vue/no-v-html -->
        <div
          v-else
          class="text-sm text-highlighted [&_ol]:list-decimal [&_ol]:ps-6 [&_ul]:list-disc [&_ul]:ps-6 [&_img]:inline [&_img]:max-w-full"
          v-html="documento.texto"
        />
        <!-- eslint-enable vue/no-v-html -->
      </UCard>

      <DocumentoAssinar
        v-if="podeAssinar"
        :nome="voce?.nome ?? ''"
        :titulo="documento.titulo"
        :pedir-selfie="pedirSelfie"
        :assinar="assinar"
      />

      <p class="text-xs text-center text-dimmed">
        Documento {{ documento.codigo }}<template v-if="hashCurto">
          · SHA-256 {{ hashCurto }}
        </template>
      </p>
    </div>

    <div
      v-else
      class="flex justify-center py-16"
    >
      <UIcon
        name="i-lucide-loader-circle"
        class="size-8 animate-spin text-muted"
      />
    </div>
  </UContainer>
</template>
