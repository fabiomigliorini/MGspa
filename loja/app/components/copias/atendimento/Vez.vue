<script setup lang="ts">
// A senha que o cliente acompanha e a vez dela. A senha é o que mais aparece na página: é o que
// ele confere no painel e diz no balcão.
const props = defineProps<{
  atendimento: Atendimento
  vez: VezAtendimento
}>()

const emissao = computed(() => dataEHora(props.vez.emissao))

// a senha normal que passou para a rápida: a do papel não vale mais
const mudou = computed(() =>
  !!props.atendimento.senhapapel && ESPERANDO.includes(props.atendimento.situacao)
)
</script>

<template>
  <div class="space-y-4">
    <UCard :ui="{ body: 'flex flex-col items-center gap-1 text-center' }">
      <p class="text-sm text-muted">
        Sua senha
      </p>
      <p class="text-7xl font-bold leading-none tracking-tight text-highlighted">
        {{ vez.senha }}
      </p>
      <p
        class="font-semibold"
        :class="COR_DA_FILA[vez.fila]"
      >
        {{ vez.descricao }}
      </p>
      <p
        v-if="vez.emissao"
        class="text-sm text-muted"
      >
        Emitida em {{ emissao.data }} às {{ emissao.hora }}
      </p>
      <UAlert
        v-if="mudou"
        icon="i-lucide-info"
        color="warning"
        variant="subtle"
        :description="`Sua senha mudou: era ${atendimento.senhapapel} no papel, agora é ${vez.senha}, na fila rápida.`"
        class="mt-3 text-left"
      />
    </UCard>

    <UCard
      v-if="vez.situacao === 'aguardando'"
      :ui="{ body: 'flex flex-col items-center gap-1 text-center' }"
    >
      <template v-if="vez.frente === 0">
        <UIcon
          name="i-lucide-footprints"
          class="size-12 text-primary"
        />
        <p class="text-2xl font-semibold text-primary">
          Você é o próximo!
        </p>
        <p class="text-muted">
          Fique perto do balcão de cópias.
        </p>
      </template>
      <template v-else>
        <p class="text-muted">
          Na sua frente agora
        </p>
        <!-- entre duas consultas a posição pode vir vazia: fica sem o número -->
        <template v-if="vez.frente !== null">
          <p class="text-6xl font-bold leading-none text-toned">
            {{ vez.frente }}
          </p>
          <p class="text-muted">
            {{ vez.frente === 1 ? 'pessoa' : 'pessoas' }}
          </p>
        </template>
      </template>
      <p class="mt-3 text-xs text-dimmed">
        A ordem segue o tempo de espera de cada fila e pode mudar. Esta página se atualiza sozinha.
      </p>
    </UCard>

    <!-- o único card cheio da página: tem que chamar atenção de longe. Fica assim enquanto o
      atendente faz o serviço -->
    <UCard
      v-else-if="vez.situacao === 'chamada'"
      class="bg-success text-inverted ring-0"
      :ui="{ body: 'flex flex-col items-center gap-2 text-center' }"
    >
      <UIcon
        name="i-lucide-megaphone"
        class="size-16"
      />
      <p class="text-4xl font-bold">
        Sua vez!
      </p>
      <p>
        Vá até o balcão de cópias.<template v-if="vez.chamada">
          Chamada às {{ dataEHora(vez.chamada).hora }}.
        </template>
      </p>
    </UCard>

    <UEmpty
      v-else-if="vez.situacao === 'atendida'"
      icon="i-lucide-circle-check"
      title="Serviço entregue"
      description="Obrigado pela preferência!"
      variant="outline"
      size="xl"
      :avatar="{ ui: { icon: 'text-success' } }"
    />
  </div>
</template>
