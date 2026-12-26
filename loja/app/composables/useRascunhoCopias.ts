// O pedido em andamento guardado no celular: recarregar a página continua de onde parou. As
// escolhas vão para o localStorage; os arquivos, para o IndexedDB (arquivosGuardados). Mais de
// 24 horas parado, o rascunho cai: o cliente começa de novo. No balcão, o rascunho é da senha e
// só vale enquanto o pedido no servidor é o mesmo de quando abriu.
import type { DadosCliente, Envio, Etapa, ItemPedido, SenhaPapel } from './usePedidoCopias'

const VALIDADE = 24 * 3600 * 1000
// o servidor apaga em 24 h o arquivo que não virou pedido: o mais velho que 20 h sobe de novo
const VALIDADE_TOKEN = 20 * 3600 * 1000

interface EnvioGuardado {
  token: string | null
  enviado: number | null
}

interface ItemGuardado {
  chave: string
  tipo: ItemPedido['tipo']
  cortado: boolean
  selecao: string | null
  paginas: number | null
  paginasOriginal: number | null
  opcoes: ItemPedido['opcoes']
  iniciado: boolean
  configurado: boolean
  envio: EnvioGuardado
  envioOriginal: EnvioGuardado
  folha: Tamanho
  fotos: { chave: string, envio: EnvioGuardado }[]
  estado: ItemPedido['estado']
  montada: string | null
  antiga?: boolean
  fotosAntigas?: number | null
}

interface Rascunho {
  itens: ItemGuardado[]
  preferencial: boolean | null
  naLoja: boolean | null
  setorConfirmado: boolean
  dados: DadosCliente
  etapa: Etapa
  atual: string | null
  historico: { etapa: Etapa, atual: string | null }[]
  versao: string | null
  salvo: number
}

interface Contexto {
  rascunho: Ref<string>
  itens: Ref<ItemPedido[]>
  etapa: Ref<Etapa>
  atual: Ref<string | null>
  historico: Ref<{ etapa: Etapa, atual: string | null }[]>
  preferencial: Ref<boolean | null>
  naLoja: Ref<boolean | null>
  setorConfirmado: Ref<boolean>
  dados: Ref<DadosCliente>
  senha: Ref<SenhaPapel | null>
  // balcão: a versão do pedido no servidor; nulo no pedido do cliente
  versao: string | null
  preparar: (item: ItemPedido) => Promise<void>
  proximo: () => { etapa: Etapa, atual: string | null }
}

function guardarEnvio(envio: Envio): EnvioGuardado {
  return { token: envio.token, enviado: envio.enviado }
}

// o token velho não vale: o arquivo sobe de novo
function voltarEnvio(guardado: EnvioGuardado | undefined): Envio {
  const vale = !!guardado?.token && !!guardado.enviado && Date.now() - guardado.enviado < VALIDADE_TOKEN
  return {
    ...novoEnvio(),
    token: vale ? guardado!.token : null,
    enviado: vale ? guardado!.enviado : null
  }
}

export function useRascunhoCopias(c: Contexto) {
  const toast = useToast()
  const chave = computed(() => `copias:rascunho:${c.rascunho.value}`)
  // só grava depois de conferir se havia rascunho: senão apagaria o que ia voltar
  let conferido = false

  const retrato = computed<Rascunho>(() => ({
    itens: c.itens.value.map(i => ({
      chave: i.chave,
      tipo: i.tipo,
      cortado: i.tipo === 'documento' && i.arquivo !== i.original,
      selecao: i.selecao,
      paginas: i.paginas,
      paginasOriginal: i.paginasOriginal,
      opcoes: { ...i.opcoes },
      iniciado: i.iniciado,
      configurado: i.configurado,
      envio: guardarEnvio(i.envio),
      envioOriginal: guardarEnvio(i.envioOriginal),
      folha: i.folha,
      fotos: i.fotos.map(f => ({ chave: f.chave, envio: guardarEnvio(f.envio) })),
      estado: i.estado,
      montada: i.montada,
      antiga: i.antiga,
      fotosAntigas: i.fotosAntigas
    })),
    preferencial: c.preferencial.value,
    naLoja: c.naLoja.value,
    setorConfirmado: c.setorConfirmado.value,
    dados: { ...c.dados.value },
    etapa: c.etapa.value,
    atual: c.atual.value,
    historico: c.historico.value.map(h => ({ ...h })),
    versao: c.versao,
    salvo: 0
  }))

  function salvar() {
    if (!conferido) return
    try {
      if (!c.itens.value.length) localStorage.removeItem(chave.value)
      else localStorage.setItem(chave.value, JSON.stringify({ ...retrato.value, salvo: Date.now() }))
    } catch {
      // sem espaço no celular: o pedido segue, só não volta ao recarregar
    }
  }

  const salvarDepois = useDebounceFn(salvar, 400)
  watch(() => JSON.stringify(retrato.value), () => void salvarDepois())
  // ao sair da página, a mudança que ainda esperava a vez é gravada
  useEventListener('pagehide', salvar)
  onBeforeUnmount(salvar)

  // depois de enviar ou de começar de novo: o rascunho e os arquivos saem do celular. Enviado,
  // a gravação para: sair da página não grava de novo o pedido que já foi
  function descartarRascunho(parar = false) {
    if (parar) conferido = false
    localStorage.removeItem(chave.value)
    void apagarRascunhoArquivos(c.rascunho.value)
  }

  function ler(): Rascunho | null {
    try {
      const lido = JSON.parse(localStorage.getItem(chave.value) ?? 'null') as Rascunho | null
      if (!lido || !Array.isArray(lido.itens)) return null
      // o pedido mudou no servidor depois do rascunho: ele não vale mais
      if (!(Date.now() - lido.salvo < VALIDADE) || (lido.versao ?? null) !== c.versao) {
        localStorage.removeItem(chave.value)
        return null
      }
      return lido
    } catch {
      return null
    }
  }

  // as fotos que não voltaram numa montagem que voltou: contam como os arquivos perdidos
  let fotosPerdidas = 0

  async function voltarItem(g: ItemGuardado): Promise<ItemPedido | null> {
    const base = `${c.rascunho.value}:${g.chave}`
    const item = novoItem(g.tipo, null, g.folha)
    Object.assign(item, {
      chave: g.chave,
      opcoes: { ...item.opcoes, ...g.opcoes },
      iniciado: g.iniciado,
      configurado: g.configurado,
      estado: g.estado,
      montada: g.montada,
      antiga: !!g.antiga,
      fotosAntigas: g.fotosAntigas ?? null
    })

    if (g.tipo === 'documento') {
      const original = await lerArquivo(base)
      if (!original) return null
      const corte = g.cortado ? await lerArquivo(`${base}:cortado`) : null
      item.original = original
      item.paginasOriginal = g.paginasOriginal
      if (corte) {
        item.arquivo = corte
        item.selecao = g.selecao
        item.paginas = g.paginas
        item.envio = voltarEnvio(g.envio)
        item.envioOriginal = voltarEnvio(g.envioOriginal)
      } else {
        // o cortado não voltou: fica o PDF inteiro, sem seleção
        item.arquivo = original
        item.paginas = g.paginasOriginal
        item.envio = voltarEnvio(g.cortado ? g.envioOriginal : g.envio)
      }
      return item
    }

    // as folhas antigas do balcão não têm fotos: voltam só com o PDF
    if (item.antiga) {
      const folhas = await lerArquivo(base)
      if (!folhas) return null
      item.arquivo = folhas
      item.paginas = g.paginas
      item.envio = voltarEnvio(g.envio)
      return item
    }

    // a montagem volta com as fotos que voltaram; sem o PDF, abre de novo pelo estado guardado
    let faltaram = 0
    for (const f of g.fotos ?? []) {
      const arquivo = await lerArquivo(`${c.rascunho.value}:${f.chave}`)
      if (arquivo) item.fotos.push({ chave: f.chave, arquivo, envio: voltarEnvio(f.envio) })
      else faltaram++
    }
    if (!item.fotos.length) return null
    fotosPerdidas += faltaram
    const pdf = g.montada ? await lerArquivo(base) : null
    if (pdf) {
      item.arquivo = pdf
      item.paginas = g.paginas
      item.envio = voltarEnvio(g.envio)
    } else {
      item.montada = null
      item.configurado = false
    }
    return item
  }

  // devolve se o pedido voltou
  async function restaurarRascunho(): Promise<boolean> {
    try {
      const lido = ler()
      if (!lido) return false
      const voltaram: ItemPedido[] = []
      let perdidos = 0
      fotosPerdidas = 0
      for (const g of lido.itens) {
        const item = await voltarItem(g)
        if (item) voltaram.push(item)
        else perdidos++
      }
      perdidos += fotosPerdidas
      if (!voltaram.length) {
        descartarRascunho()
        return false
      }

      c.itens.value = voltaram
      const itens = c.itens.value
      c.naLoja.value = lido.naLoja ?? c.naLoja.value
      // a fila da senha (do papel ou do balcão) não vem do rascunho
      if (!c.senha.value && c.versao === null) c.preferencial.value = lido.preferencial ?? c.preferencial.value
      c.dados.value = { ...c.dados.value, ...lido.dados }
      c.setorConfirmado.value = !!lido.setorConfirmado
      await Promise.all(itens.map(c.preparar))

      // volta à etapa e ao arquivo onde parou, se eles ainda existem
      const existe = (chave: string | null) => chave === null || itens.some(i => i.chave === chave)
      const etapaDeArquivo = lido.etapa !== 'arquivos' && lido.etapa !== 'resumo'
      const vale = !perdidos
        && lido.etapa !== 'arquivos'
        && existe(lido.atual)
        && (!etapaDeArquivo || !!lido.atual)
      if (vale) {
        c.etapa.value = lido.etapa
        c.atual.value = lido.atual
        c.historico.value = (lido.historico ?? []).filter(h => existe(h.atual))
      } else {
        const p = c.proximo()
        c.etapa.value = p.etapa
        c.atual.value = p.atual
        c.historico.value = []
      }

      toast.add(perdidos
        ? {
            title: perdidos === 1
              ? 'Voltamos ao pedido que você estava fazendo, mas um arquivo não voltou: adicione de novo.'
              : `Voltamos ao pedido que você estava fazendo, mas ${perdidos} arquivos não voltaram: adicione de novo.`,
            color: 'neutral',
            duration: 8000
          }
        : { title: 'Voltamos ao pedido que você estava fazendo.', color: 'neutral', duration: 4000 })
      return true
    } catch {
      // o rascunho que não volta não impede o pedido novo
      return false
    } finally {
      conferido = true
    }
  }

  return { descartarRascunho, restaurarRascunho }
}
