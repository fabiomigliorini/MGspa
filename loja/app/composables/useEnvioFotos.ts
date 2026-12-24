// As fotos da montagem sobem enquanto o cliente monta, uma de cada vez, numa fila delas (não
// seguram os PDFs): é o que deixa o balcão reabrir a montagem. A foto com erro não segura o
// pedido: a montagem vai sem o estado e o balcão mexe só nas opções dela.
import type { FotoMontagem } from './usePedidoCopias'

export function useEnvioFotos(setor: Ref<SetorCopias>) {
  const config = useRuntimeConfig()
  const fila: FotoMontagem[] = []
  const controles = new Map<string, AbortController>()
  let rodando = false

  function enviar(foto: FotoMontagem) {
    cancelar(foto)
    foto.envio = { ...novoEnvio(), progresso: 0 }
    fila.push(foto)
    void rodar()
  }

  function cancelar(foto: FotoMontagem) {
    controles.get(foto.chave)?.abort()
    if (foto.envio.progresso !== null) foto.envio.progresso = null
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

  async function subir(foto: FotoMontagem) {
    const envio = foto.envio
    if (envio.progresso === null || envio.token) return
    const controle = new AbortController()
    controles.set(foto.chave, controle)
    try {
      const arquivo = await reduzirFoto(foto.arquivo, setor.value.tamanhomaximo)
      if (controle.signal.aborted) return
      const { data } = await enviarArquivo<{ data: { token: string } }>(
        `${config.public.apiUrl}v1/atendimento/publico/setor/${setor.value.codsetor}/foto`,
        arquivo,
        arquivo.name,
        { campo: 'foto', sinal: controle.signal, aoProgredir: (f) => { envio.progresso = f } }
      )
      envio.token = data.token
      envio.enviado = Date.now()
    } catch (erro) {
      if (!foiCancelado(erro)) envio.erro = mensagemErro(erro, 'A foto não subiu.')
    } finally {
      if (controles.get(foto.chave) === controle) controles.delete(foto.chave)
      envio.progresso = null
    }
  }

  return { enviar, cancelar }
}
