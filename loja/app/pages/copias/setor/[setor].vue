<script setup lang="ts">
// O pedido de cópias pelo celular: o link do setor (/copias/setor/centro), o QR do totem (com o
// código de presença) e o "Adiantar meu pedido" da senha do papel (?senha=).
definePageMeta({ secao: { nome: 'Cópias', para: '/copias' } })
useSeoMeta({ title: 'Imprimir pelo celular · MG Papelaria' })

const route = useRoute()
const router = useRouter()
const presencas = usePresencas()

const codigoQr = typeof route.query.presenca === 'string' ? route.query.presenca : undefined
const tokenSenha = typeof route.query.senha === 'string' ? route.query.senha : null

const { data, error, status } = useApi<{ data: SetorCopias }>(
  `v1/atendimento/publico/setor/${route.params.setor}`,
  { query: { presenca: codigoQr } }
)

// sem a senha, o servidor recusa no envio e diz o motivo: a falha aqui não para nada
const { data: dadosSenha, status: statusSenha } = useApi<{ data: SenhaPapel }>(
  `v1/atendimento/publico/atendimento/${tokenSenha}`,
  { immediate: !!tokenSenha }
)

const setor = computed(() => data.value?.data ?? null)
const senha = computed<SenhaPapel | null>(() => tokenSenha && dadosSenha.value?.data
  ? { ...dadosSenha.value.data, token: tokenSenha }
  : null)

const carregando = computed(() => status.value === 'pending' || status.value === 'idle'
  || (!!tokenSenha && statusSenha.value === 'pending'))

// o código do QR vale um minuto: não fica no endereço (nem no histórico). Se o setor não
// carregou, fica: recarregar ainda prova a presença
watch(setor, (s) => {
  if (!s) return
  if (s.presenca) presencas.guardar(s.codsetor, s.presenca)
  if (codigoQr) {
    const { presenca: _, ...query } = route.query
    void router.replace({ query })
  }
}, { immediate: true })
</script>

<template>
  <UContainer class="max-w-xl py-4 sm:py-6">
    <UEmpty
      v-if="error?.statusCode === 404"
      icon="i-lucide-search-x"
      title="Setor não encontrado"
      description="Confira o link ou leia de novo o QR do totem."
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
      v-else-if="carregando || !setor"
      class="flex justify-center py-16"
    >
      <UIcon
        name="i-lucide-loader-circle"
        class="size-8 animate-spin text-muted"
      />
    </div>
    <CopiasPedido
      v-else
      :setor="setor"
      :senha="senha"
      :abriu-pelo-qr="!!codigoQr"
    />
  </UContainer>
</template>
