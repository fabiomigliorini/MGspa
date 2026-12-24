<script setup lang="ts">
// O cliente ainda não chegou e o próximo passo é dele: o pedido do celular, o pronto que ainda não
// tirou a senha de retirada e o adiantado, que o atendente já está fazendo. O endereço e o mapa
// porque ele ainda vai até lá.
const props = defineProps<{
  atendimento: Atendimento
  enviando: boolean
  erro: string | null
}>()

defineEmits<{ chegar: [] }>()

const caso = computed(() => {
  switch (props.atendimento.situacao) {
    case 'pronto':
      return {
        icone: 'i-lucide-package',
        cor: 'text-success',
        titulo: 'Seu pedido está pronto!',
        texto: 'Quando chegar na loja, toque em "Já estou na loja" para pegar a senha de retirada.'
      }
    case 'chamado':
      return {
        icone: 'i-lucide-printer',
        cor: 'text-primary',
        titulo: 'Já estamos preparando o seu pedido',
        texto: 'Quando chegar na loja, toque em "Já estou na loja".'
      }
    default:
      return {
        icone: 'i-lucide-store',
        cor: 'text-primary',
        titulo: 'Pedido recebido',
        texto: 'Quando chegar na loja, toque em "Já estou na loja" para entrar na fila.'
      }
  }
})

const endereco = computed(() => (props.atendimento.endereco ? formataEndereco(props.atendimento) : ''))
const mapa = computed(() => linkDoMapa(props.atendimento))
</script>

<template>
  <UEmpty
    :icon="caso.icone"
    :title="caso.titulo"
    :description="caso.texto"
    variant="outline"
    size="xl"
    :avatar="{ ui: { icon: caso.cor } }"
    :ui="{ title: atendimento.situacao === 'pronto' ? 'text-success' : undefined, body: 'w-full' }"
  >
    <template #body>
      <div class="w-full space-y-2">
        <UButton
          label="Já estou na loja"
          icon="i-lucide-map-pin-check"
          size="xl"
          block
          :loading="enviando"
          @click="$emit('chegar')"
        />
        <p
          v-if="erro"
          class="text-sm text-center text-error"
        >
          {{ erro }}
        </p>
      </div>

      <div
        v-if="endereco"
        class="flex flex-col items-center gap-1"
      >
        <p class="flex items-start justify-center gap-1.5 text-sm text-center text-muted">
          <UIcon
            name="i-lucide-map-pin"
            class="size-4 shrink-0 mt-0.5"
          />
          {{ endereco }}
        </p>
        <UButton
          v-if="mapa"
          label="Ver no mapa"
          icon="i-lucide-map"
          variant="link"
          :to="mapa"
          target="_blank"
        />
      </div>
    </template>
  </UEmpty>
</template>
