<script setup lang="ts">
// Um arquivo no "Confira o pedido": a prévia, o que vai sair, o valor e o que falta. Sem o nome
// do arquivo: a prévia mostra o que é.
const props = defineProps<{
  item: ItemPedido
  numero: number
}>()

const pedido = usePedidoCopias()
const { papelDo, completo, contaDo, desatualizada, alterar, tirar, enviarArquivo, enviarFotos } = pedido
const confirmar = useConfirmar()

const montagem = computed(() => props.item.tipo === 'montagem')
// o que passa do limite do setor não sobe tentando de novo: só tirando e dividindo o arquivo
const grandeDemais = computed(() => (props.item.arquivo?.size ?? 0) > pedido.setor.value.tamanhomaximo)

const titulo = computed(() => {
  const i = props.item
  if (i.antiga) {
    const folhas = i.paginas ? ` · ${plural(i.paginas, 'folha', 'folhas')}` : ''
    return i.fotosAntigas ? `Fotos (${i.fotosAntigas})${folhas}` : `Foto${folhas}`
  }
  if (montagem.value) {
    return i.arquivo && i.paginas
      ? `Fotos (${i.fotos.length}) · ${plural(i.paginas, 'folha', 'folhas')}`
      : `Fotos (${i.fotos.length})`
  }
  return i.paginas ? `Arquivo ${props.numero} · ${plural(i.paginas, 'página', 'páginas')}` : `Arquivo ${props.numero}`
})

const descricao = computed(() => {
  const i = props.item
  const o = i.opcoes
  const papel = papelDo(i)
  if (!i.configurado || !papel || !completo(i)) return ''
  return [
    papel.descricao,
    papel.temcor && (o.paginascor ? `colorido só nas páginas ${o.paginascor}` : o.cor ? 'colorido' : 'preto e branco'),
    o.frenteverso && 'frente e verso',
    o.copias === 1 ? '1 cópia' : `${o.copias} cópias`,
    o.encadernacao && (o.encadernacaoanterior
      ? 'encadernação junto com o arquivo anterior'
      : papel.tamanho === 'A3' ? 'encadernação na borda menor' : 'encadernação'),
    o.plastificacao && 'plastificação'
  ].filter(Boolean).join(' · ')
})

const conta = computed(() => contaDo(props.item))

const avisos = computed(() => {
  const i = props.item
  const lista: string[] = []
  if (montagem.value && !i.arquivo) lista.push('Falta montar as folhas: toque em Alterar.')
  else if (!i.configurado) lista.push('Falta escolher como vai sair: toque em Alterar.')
  if (desatualizada(i)) lista.push('As fotos mudaram: toque em Alterar e conclua a montagem de novo.')
  if (i.envio.erro) lista.push(i.envio.erro)
  else if (conta.value?.erro) lista.push(conta.value.erro)
  return lista
})

// as fotos da montagem que não subiram: o pedido vai, só o balcão não reabre as folhas
const fotosComErro = computed(() => props.item.fotos.filter(f => f.envio.erro).length)
const fotosSubindo = computed(() => props.item.fotos.some(f => f.envio.progresso !== null))
const alturaPrevia = useAlturaPrevia(true)

const avisoFotos = computed(() => {
  const fotos = props.item.fotos
  if (fotosComErro.value) {
    const quantas = fotosComErro.value === 1 ? 'Uma foto não subiu' : `${fotosComErro.value} fotos não subiram`
    return { texto: `${quantas}: o pedido vai, mas sem elas o balcão não consegue mexer nas folhas. Toque em Tentar de novo.`, erro: true }
  }
  if (fotosSubindo.value) {
    return { texto: `Enviando as fotos (${fotos.filter(f => f.envio.token).length} de ${fotos.length})…`, erro: false }
  }
  return null
})

// 100% enviado e o servidor ainda processando: a barra fica indeterminada
const progresso = computed(() => {
  const p = props.item.envio.progresso
  return p === null ? undefined : p >= 1 ? null : Math.round(p * 100)
})

async function tirarDoPedido() {
  const i = props.item
  if (montagem.value) {
    const n = i.antiga ? (i.fotosAntigas ?? 1) : i.fotos.length
    if (!await confirmar({
      titulo: 'Tirar as fotos do pedido?',
      mensagem: n === 1
        ? 'A foto para imprimir e as folhas montadas saem do pedido.'
        : `As ${n} fotos para imprimir e as folhas montadas saem do pedido.`
    })) return
  }
  tirar(i)
}
</script>

<template>
  <UCard :ui="{ body: 'space-y-3' }">
    <CopiasPrevia
      v-if="item.arquivo"
      :arquivo="item.arquivo"
      :altura="alturaPrevia"
    />

    <div class="flex items-start gap-2">
      <div class="flex-1 min-w-0">
        <p class="font-semibold text-highlighted">
          {{ titulo }}
        </p>
        <p
          v-if="descricao"
          class="text-sm text-muted"
        >
          {{ descricao }}
        </p>
      </div>
      <span
        v-if="conta"
        class="font-semibold text-highlighted"
      >{{ formataMoeda(conta.valor) }}</span>
    </div>

    <p
      v-for="aviso in avisos"
      :key="aviso"
      class="text-sm text-error"
    >
      {{ aviso }}
    </p>

    <p
      v-if="avisoFotos"
      class="text-sm"
      :class="avisoFotos.erro ? 'text-error' : 'text-muted'"
    >
      {{ avisoFotos.texto }}
    </p>

    <UProgress
      v-if="progresso !== undefined"
      :model-value="progresso"
      size="sm"
    />

    <div class="flex justify-end gap-1">
      <UTooltip
        v-if="item.envio.erro && !grandeDemais"
        text="Tentar de novo"
      >
        <UButton
          icon="i-lucide-refresh-cw"
          color="neutral"
          variant="ghost"
          aria-label="Tentar de novo"
          @click="enviarArquivo(item)"
        />
      </UTooltip>
      <UTooltip
        v-else-if="fotosComErro"
        text="Tentar de novo as fotos"
      >
        <UButton
          icon="i-lucide-refresh-cw"
          color="neutral"
          variant="ghost"
          aria-label="Tentar de novo as fotos"
          @click="enviarFotos(item)"
        />
      </UTooltip>
      <UTooltip
        v-if="!item.envio.erro"
        text="Alterar"
      >
        <UButton
          icon="i-lucide-sliders-horizontal"
          color="neutral"
          variant="ghost"
          aria-label="Alterar"
          @click="alterar(item)"
        />
      </UTooltip>
      <UTooltip text="Tirar do pedido">
        <UButton
          icon="i-lucide-x"
          color="neutral"
          variant="ghost"
          aria-label="Tirar do pedido"
          @click="tirarDoPedido"
        />
      </UTooltip>
    </div>
  </UCard>
</template>
