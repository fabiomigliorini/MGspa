<script setup lang="ts">
// O pedido de uma senha aberto pelo PDV de cópias ("Alterar pedido" / "Montar pedido"), numa aba
// nova: o mesmo passo a passo, com o pedido como está. A chave vem depois do # (não vai ao
// servidor no endereço), fica na aba para o F5 e sai do endereço. Quem abre é o login do PDV.
definePageMeta({ secao: { nome: 'Cópias', para: '/copias' } })
useSeoMeta({ title: 'Pedido do atendimento · MG Papelaria' })

const route = useRoute()
const router = useRouter()
const codatendimento = String(route.params.codatendimento)
const guardada = `copias:balcao:${codatendimento}`

const doEndereco = new URLSearchParams(route.hash.slice(1)).get('chave')
if (doEndereco) {
  sessionStorage.setItem(guardada, doEndereco)
  void router.replace({ path: route.path, query: route.query, hash: '' })
}
const chave = doEndereco ?? sessionStorage.getItem(guardada)
const login = useCookie('access_token').value ?? null

const { data, error } = useApi<{ data: PedidoBalcao }>(`v1/atendimento/balcao/${codatendimento}`, {
  headers: { 'Authorization': `Bearer ${login}`, 'X-Atendimento-Chave': chave ?? '' },
  immediate: !!chave && !!login && /^\d+$/.test(codatendimento)
})

// por que o pedido não abre; nulo, abre
const naoAbriu = computed(() => {
  if (!chave || !/^\d+$/.test(codatendimento)) return 'Abra o pedido pelo PDV de cópias, no Alterar pedido da senha.'
  if (!login) return 'Entre no PDV com o seu usuário e abra o pedido de novo por lá.'
  const codigo = error.value?.statusCode
  if (codigo === 401) return 'O seu login venceu: entre de novo no PDV e abra o pedido por lá.'
  if (codigo === 403) return mensagemErro(error.value, 'Abra o pedido pelo PDV de cópias.')
  if (codigo === 404) return 'Abra o pedido pelo PDV de cópias.'
  return data.value?.data.motivo ?? null
})

const balcao = computed<Balcao | null>(() => data.value?.data
  ? { ...data.value.data, login: login!, chave: chave! }
  : null)
</script>

<template>
  <UContainer class="max-w-xl py-4 sm:py-6">
    <UEmpty
      v-if="naoAbriu"
      icon="i-lucide-ban"
      title="Não deu para abrir o pedido"
      :description="naoAbriu"
      variant="naked"
      size="lg"
    />
    <UEmpty
      v-else-if="error"
      icon="i-lucide-wifi-off"
      title="Sem conexão"
      description="Recarregue a página."
      variant="naked"
      size="lg"
    />
    <div
      v-else-if="!balcao"
      class="flex justify-center py-16"
    >
      <UIcon
        name="i-lucide-loader-circle"
        class="size-8 animate-spin text-muted"
      />
    </div>
    <CopiasPedido
      v-else
      :setor="balcao.setor"
      :balcao="balcao"
    />
  </UContainer>
</template>
