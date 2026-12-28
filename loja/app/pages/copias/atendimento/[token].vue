<script setup lang="ts">
// A página que o cliente acompanha depois de mandar o pedido, ou pelo QR do papel da senha e o
// link do WhatsApp: a senha, o lugar na fila, o andamento e o pedido. Quem tem o link vê o
// atendimento, em qualquer situação, para sempre.
definePageMeta({ secao: { nome: 'Cópias', para: '/copias' }, instalar: true })
useSeoMeta({ title: 'Seu atendimento · MG Papelaria' })

const route = useRoute()
const token = String(route.params.token)

const { atendimento, respondeu, naoEncontrado, semConexao, enviando, enviar } = useAtendimento(token)
const { previas, baixar } = usePreviasAtendimento(token)
const confirmar = useConfirmar()
const toast = useToast()

// o balcão pode ter montado o pedido com a página aberta: o arquivo novo baixa na consulta seguinte
watch(atendimento, (a) => {
  if (a) baixar(a.arquivos)
})

const esperando = computed(() => !!atendimento.value && ESPERANDO.includes(atendimento.value.situacao))
const temPedido = computed(() => {
  const a = atendimento.value
  return !!a && (a.arquivos.length > 0 || !!a.observacoes || a.whatsapp)
})

// cada toque apaga o erro do anterior
const erroChegada = ref<string | null>(null)
async function chegar() {
  if (enviando.value) return
  erroChegada.value = null
  erroChegada.value = await enviar('chegada')
}

async function cancelar() {
  const a = atendimento.value
  if (!a || enviando.value) return
  const pergunta = a.senha
    ? { titulo: 'Cancelar senha', mensagem: `Cancelar a senha ${a.senha}? Ela sai da fila.` }
    : { titulo: 'Cancelar pedido', mensagem: 'Cancelar este pedido? Ele ainda não está na fila.' }
  if (!await confirmar({ ...pergunta, cancelar: 'Voltar', confirmar: 'Cancelar', cor: 'error' })) return
  const erro = await enviar('cancelamento')
  if (erro) toast.add({ title: erro, color: 'error', duration: 6000 })
}
</script>

<template>
  <UContainer class="max-w-xl py-4 sm:py-6">
    <UEmpty
      v-if="naoEncontrado"
      icon="i-lucide-search-x"
      title="Atendimento não encontrado"
      description="Confira se o link foi copiado inteiro ou se o QR foi lido inteiro."
      variant="naked"
      size="lg"
    />

    <div
      v-else-if="atendimento"
      class="space-y-4"
    >
      <header class="text-center">
        <h1 class="text-xl font-semibold text-highlighted">
          {{ atendimento.setor }}<template v-if="atendimento.unidade">
            · {{ atendimento.unidade }}
          </template>
        </h1>
        <p class="text-sm text-muted">
          Atendimento {{ formataCodigo(atendimento.codatendimento) }} · desde {{ formataTimestamp(atendimento.criacao) }}
        </p>
      </header>

      <CopiasAtendimentoChegar
        v-if="precisaChegar(atendimento)"
        :atendimento="atendimento"
        :enviando="enviando === 'chegada'"
        :erro="erroChegada"
        @chegar="chegar"
      />
      <CopiasAtendimentoVez
        v-else-if="atendimento.vez"
        :atendimento="atendimento"
        :vez="atendimento.vez"
      />
      <UEmpty
        v-else-if="atendimento.situacao === 'cancelado'"
        icon="i-lucide-ban"
        :title="atendimento.senha ? `Senha ${atendimento.senha} cancelada` : 'Pedido cancelado'"
        :description="`Cancelado em ${formataTimestamp(atendimento.cancelada)}.`"
        variant="outline"
        size="xl"
      />

      <CopiasAtendimentoAdiantar
        v-if="atendimento.mandararquivos"
        :atendimento="atendimento"
        :token="token"
      />

      <CopiasAtendimentoAndamento
        v-if="atendimento.linha"
        :linha="atendimento.linha"
      />

      <CopiasAtendimentoPedido
        v-if="temPedido"
        :atendimento="atendimento"
        :previas="previas"
      />

      <div class="flex flex-col items-center gap-1 pt-2">
        <UButton
          v-if="esperando"
          label="Cancelar"
          icon="i-lucide-ban"
          color="neutral"
          variant="link"
          :disabled="!!enviando"
          @click="cancelar"
        />
        <div class="flex flex-wrap justify-center gap-x-4">
          <!-- com o "Adiantar meu pedido" na tela, o caminho é ele, que fica neste atendimento -->
          <UButton
            v-if="!atendimento.mandararquivos"
            label="Fazer outro pedido"
            icon="i-lucide-plus"
            variant="link"
            :to="`/copias/setor/${atendimento.slug ?? atendimento.codsetor}`"
          />
          <UButton
            label="Meus pedidos"
            icon="i-lucide-list"
            variant="link"
            to="/copias"
          />
        </div>
        <p
          v-if="semConexao"
          class="text-sm text-center text-error"
        >
          Sem conexão agora. Tentando de novo…
        </p>
      </div>
    </div>

    <UEmpty
      v-else-if="respondeu"
      icon="i-lucide-wifi-off"
      title="Sem conexão"
      description="Recarregue a página."
      variant="naked"
      size="lg"
    />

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
