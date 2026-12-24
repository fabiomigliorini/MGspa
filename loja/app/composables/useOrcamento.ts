// A conta do pedido é sempre do servidor (POST .../orcamento): a tela só mostra. É refeita
// 300 ms depois da última mudança; a resposta de uma conta velha que chega depois não cobre a
// nova. Só entram os arquivos que já subiram e têm todas as opções escolhidas.
import type { ItemPedido } from './usePedidoCopias'

export interface ItemConta {
  tipo: 'impressao' | 'encadernacao' | 'plastificacao'
  cor?: 'pb' | 'cor' | 'unico'
  quantidade: number
  preco: number
  total: number
}

export interface ContaArquivo {
  itens: ItemConta[]
  valor: number
  erro: string | null
}

export interface Orcamento {
  arquivos: ContaArquivo[]
  valor: number
  fila: 'rapido' | 'normal' | 'preferencial'
  erro: string | null
}

// onde e como pedir a conta: o cliente pede ao setor, o balcão ao atendimento
export type PedidoDeConta = (arquivos: Record<string, unknown>[]) => {
  url: string
  body: Record<string, unknown>
  headers?: Record<string, string>
}

export function useOrcamento(
  ordem: Ref<ItemPedido[]>,
  paraServidor: (item: ItemPedido) => Record<string, unknown>,
  completo: (item: ItemPedido) => boolean,
  pedirConta: PedidoDeConta
) {
  const { $api } = useNuxtApp()
  const toast = useToast()

  const orcamento = ref<Orcamento | null>(null)
  // as chaves dos arquivos da conta, na ordem em que foram mandados
  const contados = ref<string[]>([])
  const calculando = ref(false)
  let vez = 0

  const pedido = computed(() => {
    const prontos = ordem.value.filter(i => i.envio.token && completo(i))
    if (!prontos.length) return null
    return {
      chaves: prontos.map(i => i.chave),
      ...pedirConta(prontos.map(paraServidor))
    }
  })
  const assinatura = computed(() => JSON.stringify(pedido.value))

  async function calcular() {
    const atual = pedido.value
    const minha = ++vez
    if (!atual) {
      orcamento.value = null
      contados.value = []
      calculando.value = false
      return
    }
    try {
      const { data } = await $api<{ data: Orcamento }>(atual.url, {
        method: 'POST',
        body: atual.body,
        headers: atual.headers
      })
      if (minha !== vez) return
      orcamento.value = data
      contados.value = atual.chaves
    } catch (erro) {
      if (minha !== vez) return
      orcamento.value = null
      contados.value = []
      toast.add({ title: mensagemErro(erro, 'Não consegui calcular o preço.'), color: 'error', duration: 6000 })
    } finally {
      if (minha === vez) calculando.value = false
    }
  }

  const calcularDepois = useDebounceFn(calcular, 300)
  watch(assinatura, () => {
    calculando.value = !!pedido.value
    void calcularDepois()
  }, { immediate: true })

  // a conta de cada arquivo só vale quando o servidor devolveu todos os que foram mandados
  function contaDo(item: ItemPedido): ContaArquivo | null {
    const i = contados.value.indexOf(item.chave)
    if (i < 0 || orcamento.value?.arquivos.length !== contados.value.length) return null
    return orcamento.value.arquivos[i] ?? null
  }

  // a conta cobre o pedido inteiro, na mesma ordem
  const cobreTudo = computed(() =>
    !!orcamento.value
    && !calculando.value
    && contados.value.length === ordem.value.length
    && ordem.value.every((item, i) => contados.value[i] === item.chave)
  )

  return { orcamento, calculando, contaDo, cobreTudo }
}
