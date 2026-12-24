// A fila de upload dos arquivos do pedido: um de cada vez, porque o 4G não aguenta vários.
// Subir de novo um arquivo cancela o envio anterior dele. O que passa do limite do setor nem
// sobe: gastaria o 4G e o servidor recusaria sem resposta legível.
import type { ItemPedido, Envio } from './usePedidoCopias'

type Qual = 'envio' | 'envioOriginal'

interface RespostaArquivo {
  data: { token: string, nome: string, tipo: 'pdf' | 'imagem', paginas: number, tamanho: number }
}

export function novoEnvio(): Envio {
  return { token: null, enviado: null, progresso: null, erro: null }
}

export function useEnvioArquivos(setor: Ref<SetorCopias>) {
  const config = useRuntimeConfig()
  const fila: { item: ItemPedido, qual: Qual, envio: Envio }[] = []
  const controles = new Map<Envio, AbortController>()
  let rodando = false

  // o arquivo do pedido (o cortado, o PDF da montagem) ou, depois dele, o PDF inteiro do
  // Só algumas, que só serve para o balcão reabrir a escolha
  function enviar(item: ItemPedido, qual: Qual = 'envio') {
    cancelar(item, qual)
    item[qual] = { ...novoEnvio(), progresso: 0 }
    fila.push({ item, qual, envio: item[qual] })
    void rodar()
  }

  function cancelar(item: ItemPedido, qual?: Qual) {
    for (const q of qual ? [qual] : (['envio', 'envioOriginal'] as Qual[])) {
      controles.get(item[q])?.abort()
      if (item[q].progresso !== null) item[q].progresso = null
    }
  }

  async function rodar() {
    if (rodando) return
    rodando = true
    try {
      while (fila.length) await subir(fila.shift()!)
    } finally {
      rodando = false
    }
  }

  async function subir({ item, qual, envio }: { item: ItemPedido, qual: Qual, envio: Envio }) {
    // trocado ou cancelado enquanto esperava a vez
    if (item[qual] !== envio || envio.progresso === null) return
    const arquivo = qual === 'envio' ? item.arquivo : item.original
    if (!arquivo) {
      envio.progresso = null
      return
    }
    if (arquivo.size > setor.value.tamanhomaximo) {
      // sem o PDF inteiro o pedido vai do mesmo jeito: só não reabre as páginas no balcão
      if (qual === 'envio') {
        envio.erro = `O arquivo passa de ${Math.round(setor.value.tamanhomaximo / 1048576)} MB. Divida em partes menores.`
      }
      envio.progresso = null
      return
    }
    const controle = new AbortController()
    controles.set(envio, controle)
    try {
      const { data } = await enviarArquivo<RespostaArquivo>(
        `${config.public.apiUrl}v1/atendimento/publico/setor/${setor.value.codsetor}/arquivo`,
        arquivo,
        arquivo.name,
        { campo: 'arquivo', sinal: controle.signal, aoProgredir: (f) => { envio.progresso = f } }
      )
      envio.token = data.token
      envio.enviado = Date.now()
      // a contagem do servidor é a que vale; o arquivo inteiro é o PDF como veio
      if (qual === 'envioOriginal' || item.arquivo === item.original) item.paginasOriginal = data.paginas
      if (qual === 'envio') item.paginas = data.paginas
    } catch (erro) {
      if (foiCancelado(erro)) return
      if (qual === 'envio') envio.erro = mensagemErro(erro, 'O arquivo não subiu. Tente de novo.')
    } finally {
      controles.delete(envio)
      envio.progresso = null
    }
  }

  return { enviar, cancelar }
}
