<script setup lang="ts">
// A entrada das cópias: os atendimentos que este celular abriu e ainda não acabaram, e os setores
// com fila para escolher onde fazer o pedido, do mais perto para o mais longe. O QR da senha e o
// do totem levam direto à página certa.
interface Setor {
  codsetor: number
  setor: string
  slug: string | null
  unidade: string
  latitude: number | null
  longitude: number | null
}

definePageMeta({ secao: { nome: 'Cópias', para: '/copias' }, instalar: true })
useSeoMeta({ title: 'Cópias · MG Papelaria' })

const { emAberto } = usePedidos()

// a API manda na ordem do nome
const { data, status } = useApi<{ data: Setor[] }>('v1/atendimento/publico/setor')

// com a localização, do mais perto para o mais longe; sem ela, fica na ordem do nome
const local = ref<Localizacao | null>(null)
const setores = computed(() => {
  const lista = (data.value?.data ?? []).map(s => ({
    ...s,
    metros: local.value && s.latitude !== null && s.longitude !== null
      ? distancia(local.value.latitude, local.value.longitude, s.latitude, s.longitude)
      : null
  }))
  if (!local.value) return lista
  return lista.sort((a, b) => (a.metros ?? Infinity) - (b.metros ?? Infinity))
})

onMounted(async () => {
  try {
    // para pôr em ordem, a posição do último minuto serve
    local.value = await pegarLocalizacao(10000, 60000)
  } catch {
    // sem localização: fica na ordem do nome
  }
})
</script>

<template>
  <UContainer class="max-w-xl py-4 sm:py-6 space-y-4">
    <UCard
      v-if="emAberto.length"
      :ui="{ header: 'py-3 sm:py-3', body: 'p-0 sm:p-0' }"
    >
      <template #header>
        <h2 class="text-sm text-muted">
          Seus pedidos
        </h2>
      </template>

      <ul class="divide-y divide-default">
        <li
          v-for="p in emAberto"
          :key="p.token"
        >
          <NuxtLink
            :to="`/copias/atendimento/${p.token}`"
            class="flex items-center gap-3 px-4 py-3 hover:bg-elevated/50"
          >
            <UAvatar
              icon="i-lucide-file-text"
              size="lg"
              :ui="{ root: 'bg-primary', icon: 'text-inverted' }"
            />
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

    <UCard :ui="{ header: 'py-3 sm:py-3', body: 'p-0 sm:p-0' }">
      <template #header>
        <h2 class="text-sm text-muted">
          Onde você vai buscar as cópias?
        </h2>
      </template>

      <div
        v-if="status === 'pending'"
        class="flex justify-center p-6"
      >
        <UIcon
          name="i-lucide-loader-circle"
          class="size-8 animate-spin text-primary"
        />
      </div>

      <UEmpty
        v-else-if="status === 'error'"
        icon="i-lucide-wifi-off"
        title="Sem conexão"
        description="Recarregue a página."
        variant="naked"
      />

      <!-- só quando nenhum setor está marcado com fila no cadastro -->
      <UEmpty
        v-else-if="!setores.length"
        icon="i-lucide-printer"
        title="Nenhum setor de cópias recebendo pedidos pelo celular"
        description="Faça o pedido no balcão."
        variant="naked"
      />

      <ul
        v-else
        class="divide-y divide-default"
      >
        <li
          v-for="s in setores"
          :key="s.codsetor"
        >
          <!-- o nome do setor no endereço; o setor sem nome no cadastro vai pelo número -->
          <NuxtLink
            :to="`/copias/setor/${s.slug ?? s.codsetor}`"
            class="flex items-center gap-3 px-4 py-4 hover:bg-elevated/50"
          >
            <UAvatar
              icon="i-lucide-printer"
              size="lg"
              :ui="{ root: 'bg-primary', icon: 'text-inverted' }"
            />
            <div class="flex-1 min-w-0">
              <p class="font-medium text-highlighted">
                {{ s.setor }}
              </p>
              <p class="text-sm text-muted">
                {{ s.unidade }}
              </p>
            </div>
            <span
              v-if="s.metros !== null"
              class="text-sm text-toned"
            >
              {{ formataDistancia(s.metros) }}
            </span>
            <UIcon
              name="i-lucide-chevron-right"
              class="size-5 text-dimmed"
            />
          </NuxtLink>
        </li>
      </ul>
    </UCard>

    <p class="text-sm text-muted text-center">
      Já tem senha? Leia com a câmera do celular o QR do papel ou da tela do totem para acompanhar
      a sua vez.
    </p>
  </UContainer>
</template>
