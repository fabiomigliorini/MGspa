// O rascunho do pedido pelo celular (TASK-324): os arquivos do pedido em andamento ficam no
// próprio celular, no IndexedDB (o localStorage só guarda texto, e pouco: uma foto passa dele).
// As opções, a ordem e a montagem ficam na store, pelo pinia persisted state; aqui só os
// arquivos, pela chave de cada um, que começa pelo setor ("12:pdf-3"). Sem IndexedDB (navegador
// que não deixa), o pedido segue sem rascunho: recarregar a página começa do zero.
const BANCO = 'atendimento-rascunho'
const LOJA = 'arquivos'

let aberto = null
const abrir = () => {
  if (!aberto) {
    aberto = new Promise((resolver, rejeitar) => {
      const pedido = indexedDB.open(BANCO, 1)
      pedido.onupgradeneeded = () => pedido.result.createObjectStore(LOJA)
      pedido.onsuccess = () => resolver(pedido.result)
      pedido.onerror = () => rejeitar(pedido.error)
    })
    aberto.catch(() => {
      aberto = null
    })
  }
  return aberto
}

const executar = async (modo, fazer) => {
  const db = await abrir()
  return new Promise((resolver, rejeitar) => {
    const tx = db.transaction(LOJA, modo)
    const pedido = fazer(tx.objectStore(LOJA))
    tx.oncomplete = () => resolver(pedido?.result)
    tx.onerror = () => rejeitar(tx.error)
    tx.onabort = () => rejeitar(tx.error)
  })
}

const chaveDe = (codsetor, chave) => `${codsetor}:${chave}`

// o arquivo vai com o nome e o tipo: volta como File
export const guardarArquivo = (codsetor, chave, arquivo) =>
  executar('readwrite', (loja) =>
    loja.put({ nome: arquivo.name, tipo: arquivo.type, blob: arquivo }, chaveDe(codsetor, chave)),
  ).catch(() => {})

export const lerArquivo = async (codsetor, chave) => {
  try {
    const r = await executar('readonly', (loja) => loja.get(chaveDe(codsetor, chave)))
    return r ? new File([r.blob], r.nome, { type: r.tipo }) : null
  } catch {
    return null
  }
}

export const apagarArquivo = (codsetor, chave) =>
  executar('readwrite', (loja) => loja.delete(chaveDe(codsetor, chave))).catch(() => {})

// todos os arquivos do rascunho do setor
export const apagarArquivosDoSetor = (codsetor) =>
  executar('readwrite', (loja) =>
    loja.delete(IDBKeyRange.bound(`${codsetor}:`, `${codsetor}:￿`)),
  ).catch(() => {})
