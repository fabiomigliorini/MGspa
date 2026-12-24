<script setup lang="ts">
// "Fotos para imprimir": as fotos escolhidas de uma vez montadas em folhas. A montagem (o
// componente MontagemFotos) devolve o PDF das folhas no pronto; o + de dentro dela põe mais fotos
// nesta montagem, não numa nova.
const props = defineProps<{
  item: ItemPedido
}>()

const { setor, voltar, adicionar, montagemPronta, atualizarMontagem } = usePedidoCopias()
const { escolherFotos } = useSeletorArquivos(arquivos => void adicionar(arquivos, props.item))

const TITULOS: Record<Tamanho, string> = {
  A4: 'Tamanho tradicional',
  A3: 'O dobro do tamanho'
}

// uma folha por tamanho que tem papel que aceita foto, com o menor preço dos papéis de foto dele
const folhas = computed(() =>
  tamanhosDoSetor(setor.value).flatMap((tamanho) => {
    const precos = setor.value.papeis
      .filter(p => p.tamanho === tamanho && p.foto)
      .map(menorPreco)
      .filter((v): v is number => v !== null)
    if (!precos.length) return []
    return [{
      tamanho,
      titulo: TITULOS[tamanho],
      detalhe: [MEDIDAS[tamanho], `a partir de ${formataMoeda(Math.min(...precos))} a folha`]
    }]
  })
)

const folha = computed({
  get: () => props.item.folha,
  set: (f: Tamanho) => atualizarMontagem(props.item, { folha: f })
})

const estado = computed({
  get: () => props.item.estado,
  set: estado => atualizarMontagem(props.item, { estado })
})

const fotos = computed(() => props.item.fotos.map(f => ({ chave: f.chave, arquivo: f.arquivo })))
</script>

<template>
  <div class="space-y-4">
    <p class="text-sm text-center text-muted">
      Fotos para imprimir ({{ item.fotos.length }})
    </p>
    <MontagemFotos
      v-model:folha="folha"
      v-model:estado="estado"
      :folhas="folhas"
      :fotos="fotos"
      :tamanho-maximo="setor.tamanhomaximo"
      @pronto="montagemPronta(item, $event)"
      @cancelar="voltar"
      @adicionar="escolherFotos"
    />
  </div>
</template>
