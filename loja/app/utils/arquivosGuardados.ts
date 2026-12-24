// Os arquivos do pedido em andamento guardados no celular (IndexedDB): o localStorage só guarda
// texto, e pouco, e uma foto passa dele. Chave "{rascunho}:{item}". Sem IndexedDB (o navegador
// não deixa) o pedido segue, só não volta ao recarregar: por isso toda falha aqui é silenciosa.
const BANCO = 'copias-rascunho'
const LOJA = 'arquivos'

let abrindo: Promise<IDBDatabase> | null = null

function banco(): Promise<IDBDatabase> {
  abrindo ??= new Promise((resolve, reject) => {
    const pedido = indexedDB.open(BANCO, 1)
    pedido.onupgradeneeded = () => pedido.result.createObjectStore(LOJA)
    pedido.onsuccess = () => resolve(pedido.result)
    pedido.onerror = () => reject(pedido.error)
  })
  return abrindo
}

async function operar<T>(modo: IDBTransactionMode, faz: (loja: IDBObjectStore) => IDBRequest<T>): Promise<T | null> {
  try {
    const db = await banco()
    return await new Promise((resolve, reject) => {
      const pedido = faz(db.transaction(LOJA, modo).objectStore(LOJA))
      pedido.onsuccess = () => resolve(pedido.result)
      pedido.onerror = () => reject(pedido.error)
    })
  } catch {
    return null
  }
}

interface Guardado {
  nome: string
  tipo: string
  blob: Blob
}

export async function guardarArquivo(chave: string, arquivo: File): Promise<void> {
  await operar('readwrite', l => l.put({ nome: arquivo.name, tipo: arquivo.type, blob: arquivo } satisfies Guardado, chave))
}

export async function lerArquivo(chave: string): Promise<File | null> {
  const guardado = await operar<Guardado | undefined>('readonly', l => l.get(chave))
  return guardado?.blob ? new File([guardado.blob], guardado.nome, { type: guardado.tipo }) : null
}

export async function apagarArquivo(chave: string): Promise<void> {
  await operar('readwrite', l => l.delete(chave))
}

// tudo de um rascunho: "{rascunho}:" até "{rascunho}:￿"
export async function apagarRascunhoArquivos(rascunho: string): Promise<void> {
  await operar('readwrite', l => l.delete(IDBKeyRange.bound(`${rascunho}:`, `${rascunho}:￿`)))
}
