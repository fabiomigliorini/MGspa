<script setup lang="ts">
// O que o cliente pediu, como o servidor guardou: os arquivos, o total estimado do envio e a
// observação. Nada se recalcula aqui: quem confere o valor é o atendente, no balcão.
const props = defineProps<{
  atendimento: Atendimento
  previas: Map<number, File | null>
}>()

const temArquivo = computed(() => props.atendimento.arquivos.length > 0)
const preferencial = computed(() => props.atendimento.fila === 'preferencial')

// não há previsão calculada: trabalho grande às vezes não sai nem no dia seguinte, então número
// nenhum seria promessa. Pronto, entregue ou cancelado, o prazo já não importa.
const esperando = computed(() => ESPERANDO.includes(props.atendimento.situacao))
</script>

<template>
  <div class="space-y-3">
    <h2 class="text-lg font-semibold text-highlighted">
      Seu pedido
    </h2>

    <UCard v-if="atendimento.whatsapp && !temArquivo">
      <p class="text-muted">
        Os arquivos foram pelo WhatsApp.
      </p>
    </UCard>

    <CopiasAtendimentoArquivo
      v-for="(arquivo, i) in atendimento.arquivos"
      :key="arquivo.codatendimentoarquivo"
      :arquivo="arquivo"
      :numero="i + 1"
      :previa="previas.get(arquivo.codatendimentoarquivo)"
    />

    <UCard
      v-if="temArquivo || preferencial"
      :ui="{ body: 'space-y-2' }"
    >
      <div
        v-if="preferencial"
        class="flex items-center justify-between gap-2"
      >
        <span class="text-highlighted">Atendimento preferencial</span>
        <UIcon
          name="i-lucide-accessibility"
          class="size-5 text-muted"
        />
      </div>
      <div
        v-if="temArquivo"
        class="flex items-center justify-between gap-2"
      >
        <span class="font-semibold text-highlighted">Total estimado</span>
        <span class="text-lg font-semibold text-highlighted">{{ formataMoeda(atendimento.valor) }}</span>
      </div>
    </UCard>

    <UCard
      v-if="atendimento.observacoes"
      :ui="{ body: 'flex items-start gap-3' }"
    >
      <UIcon
        name="i-lucide-message-square"
        class="size-5 shrink-0 mt-0.5 text-muted"
      />
      <div class="flex-1 min-w-0">
        <p class="whitespace-pre-line text-highlighted">
          {{ atendimento.observacoes }}
        </p>
        <p class="text-sm text-muted">
          Observação para o atendente
        </p>
      </div>
    </UCard>

    <p
      v-if="temArquivo"
      class="text-sm text-center text-muted"
    >
      O atendente confere o valor no balcão.
    </p>

    <UAlert
      v-if="esperando"
      icon="i-lucide-clock"
      color="neutral"
      variant="subtle"
      description="O prazo de entrega é definido pela equipe. Pedidos enviados perto do horário de fechamento podem ficar para o próximo turno, e trabalhos grandes podem não ficar prontos nem no dia seguinte."
    />
  </div>
</template>
