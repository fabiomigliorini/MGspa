// O upload de um arquivo para a API, com o progresso para a barra. É XMLHttpRequest porque o
// fetch não conta o envio. O arquivo grande no 4G demora: 5 minutos de prazo.

export interface OpcoesEnvio {
  campo: string
  aoProgredir?: (fracao: number) => void
  sinal?: AbortSignal
  prazo?: number
}

export class ErroEnvio extends Error {
  constructor(message: string, public status = 0, public data: unknown = null) {
    super(message)
  }
}

export function enviarArquivo<T>(url: string, arquivo: Blob, nome: string, opcoes: OpcoesEnvio): Promise<T> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('POST', url)
    xhr.setRequestHeader('Accept', 'application/json')
    xhr.timeout = opcoes.prazo ?? 300000
    xhr.responseType = 'json'
    xhr.upload.onprogress = (e) => {
      if (e.lengthComputable) opcoes.aoProgredir?.(e.loaded / e.total)
    }
    xhr.onload = () => {
      if (xhr.status >= 200 && xhr.status < 300) resolve(xhr.response as T)
      else reject(new ErroEnvio('recusado', xhr.status, xhr.response))
    }
    xhr.onerror = () => reject(new ErroEnvio('sem conexão'))
    xhr.ontimeout = () => reject(new ErroEnvio('tempo esgotado'))
    xhr.onabort = () => reject(new DOMException('cancelado', 'AbortError'))
    opcoes.sinal?.addEventListener('abort', () => xhr.abort(), { once: true })
    if (opcoes.sinal?.aborted) {
      reject(new DOMException('cancelado', 'AbortError'))
      return
    }
    const dados = new FormData()
    dados.append(opcoes.campo, arquivo, nome)
    xhr.send(dados)
  })
}

export function foiCancelado(erro: unknown): boolean {
  return erro instanceof DOMException && erro.name === 'AbortError'
}
