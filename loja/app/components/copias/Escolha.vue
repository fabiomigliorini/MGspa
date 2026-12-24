<script setup lang="ts">
// Uma fileira de quadros para escolher uma opção do arquivo: o marcado fica destacado; o
// indisponível fica apagado, não reage ao toque e diz o motivo no lugar do preço (nunca some).
export interface OpcaoEscolha {
  value: string
  label: string
  icon?: string
  // as linhas embaixo do nome: o preço, ou o motivo de estar indisponível
  linhas?: string[]
  disabled?: boolean
  // marcada e não cabe mais: o motivo em vermelho
  erro?: boolean
}

defineProps<{
  titulo?: string
  opcoes: OpcaoEscolha[]
  erro?: string | null
  dica?: string | null
}>()

const modelo = defineModel<string | undefined>()
</script>

<template>
  <div class="space-y-1">
    <URadioGroup
      v-model="modelo"
      :legend="titulo"
      :items="opcoes"
      variant="card"
      orientation="horizontal"
      indicator="hidden"
      :ui="{
        legend: 'text-base font-semibold text-highlighted mb-2',
        fieldset: opcoes.length === 3 ? 'grid grid-cols-3 gap-2' : 'grid grid-cols-2 gap-2',
        item: 'p-3 justify-center has-data-[state=checked]:bg-primary/10 has-data-[state=checked]:border-primary',
        icon: 'size-8 text-primary',
        label: 'text-sm',
        description: 'text-xs'
      }"
    >
      <template #description="{ item }">
        <span
          v-for="(linha, i) in (item as OpcaoEscolha).linhas"
          :key="i"
          class="block"
          :class="(item as OpcaoEscolha).erro ? 'text-error' : ''"
        >{{ linha }}</span>
      </template>
    </URadioGroup>
    <p
      v-if="erro"
      class="text-sm text-error"
    >
      {{ erro }}
    </p>
    <p
      v-else-if="dica"
      class="text-sm text-muted"
    >
      {{ dica }}
    </p>
  </div>
</template>
