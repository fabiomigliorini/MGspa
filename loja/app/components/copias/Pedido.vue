<script setup lang="ts">
// O passo a passo do pedido: cria o pedido (criarPedidoCopias) que as etapas usam, confere se o
// cliente está longe do setor e mostra o aviso do topo. No balcão, abre o pedido da senha.
const props = withDefaults(defineProps<{
  setor: SetorCopias
  senha?: SenhaPapel | null
  abriuPeloQr?: boolean
  balcao?: Balcao | null
}>(), { senha: null, abriuPeloQr: false, balcao: null })

const pedido = criarPedidoCopias(toRef(props, 'setor'), toRef(props, 'senha'), props.balcao)
const { etapa, atual, itens, abrindo, baixando, erroAbertura, salvo, setorConfirmado, recomecar } = pedido

// A montagem fica viva (escondida) depois de aberta: voltar para ela volta às folhas como
// estavam. Abrir outra recomeça o componente pelo estado guardado da outra.
const montagemAberta = ref<string | null>(null)
watchEffect(() => {
  if (etapa.value === 'montagem') montagemAberta.value = atual.value
})
const itemMontagem = computed(() => itens.value.find(i => i.chave === montagemAberta.value && i.tipo === 'montagem'))
const presencas = usePresencas()

// a prova pode vencer no meio do caminho: o aviso é refeito a cada troca de etapa
const presenca = computed(() => {
  void etapa.value
  return presencas.valida(props.setor.codsetor)
})

// Longe do setor: só no link público, sem senha, sem a prova do QR e sem ter confirmado. A
// posição de meio minuto atrás serve; sem permissão ou sem GPS, segue sem conferir.
const metros = ref<number | null>(null)
const longe = computed(() =>
  !props.balcao && !props.senha && !presenca.value && !setorConfirmado.value
  && metros.value !== null && metros.value > props.setor.raio
)

function confirmarSetor() {
  setorConfirmado.value = true
}

onMounted(async () => {
  await pedido.abrir(props.abriuPeloQr)
  const { latitude, longitude } = props.setor
  if (props.balcao || props.senha || presenca.value || setorConfirmado.value || latitude === null || longitude === null) return
  try {
    const local = await pegarLocalizacao(10000, 30000)
    metros.value = distancia(local.latitude, local.longitude, latitude, longitude)
  } catch {
    // segue sem conferir
  }
})
</script>

<template>
  <UEmpty
    v-if="salvo"
    icon="i-lucide-circle-check"
    title="Pedido salvo"
    description="Pode fechar esta aba: o PDV já mostra o pedido como ficou."
    variant="naked"
    size="lg"
    :avatar="{ ui: { icon: 'text-success' } }"
  />

  <UEmpty
    v-else-if="erroAbertura"
    icon="i-lucide-ban"
    title="Não deu para abrir o pedido"
    :description="erroAbertura"
    variant="naked"
    size="lg"
  />

  <div
    v-else-if="abrindo && etapa === 'arquivos' && !itens.length"
    class="flex flex-col items-center gap-3 py-16 text-muted"
  >
    <UIcon
      name="i-lucide-loader-circle"
      class="size-8 animate-spin"
    />
    <template v-if="baixando">
      Abrindo o pedido ({{ baixando.atual }} de {{ baixando.total }})…
    </template>
  </div>

  <CopiasLonge
    v-else-if="longe"
    :setor="setor"
    :metros="metros!"
    @confirmar="confirmarSetor"
  />

  <div
    v-else
    class="space-y-4"
  >
    <p
      v-if="balcao"
      class="flex items-center justify-center gap-1.5 text-sm text-center text-toned"
    >
      <UIcon
        name="i-lucide-store"
        class="size-4 shrink-0"
      />
      Pedido da senha {{ balcao.atendimento.senha }}<template v-if="balcao.atendimento.nome">
        · {{ balcao.atendimento.nome }}
      </template>
    </p>
    <p
      v-else-if="senha?.senha"
      class="flex items-center justify-center gap-1.5 text-sm text-center text-toned"
    >
      <UIcon
        name="i-lucide-circle-check"
        class="size-4 shrink-0 text-success"
      />
      O pedido fica na sua senha {{ senha.senha }}, sem perder o tempo que você já esperou.
    </p>
    <p
      v-else-if="presenca"
      class="flex items-center justify-center gap-1.5 text-sm text-center text-toned"
    >
      <UIcon
        name="i-lucide-circle-check"
        class="size-4 shrink-0 text-success"
      />
      Você já está na loja: o seu lugar na fila conta desde as {{ formataHora(presenca.expira - 3600) }}.
    </p>

    <CopiasEtapaArquivos v-if="etapa === 'arquivos'" />
    <CopiasEtapaPaginas
      v-else-if="etapa === 'paginas'"
      :key="`paginas-${atual}`"
    />
    <CopiasEtapaComo
      v-else-if="etapa === 'como'"
      :key="`como-${atual}`"
    />
    <CopiasEtapaResumo v-else-if="etapa === 'resumo'" />
    <CopiasEtapaMontagem
      v-if="itemMontagem"
      v-show="etapa === 'montagem'"
      :key="itemMontagem.chave"
      :item="itemMontagem"
    />

    <div
      v-if="etapa !== 'arquivos'"
      class="flex justify-center"
    >
      <UButton
        label="Começar de novo"
        color="neutral"
        variant="link"
        @click="recomecar"
      />
    </div>
  </div>
</template>
