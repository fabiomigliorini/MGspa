// O aparelho tem câmera que o navegador deixa usar? (TASK-82)
// Sem getUserMedia (navegador antigo ou página sem https) ou sem nenhuma câmera, false: quem
// chama vai direto para a escolha de arquivo. Antes da permissão o navegador lista a câmera
// sem o nome, mas lista; o Safari pode não listar, e aí o arquivo do iPhone já oferece a câmera.
export async function temCamera() {
  const md = typeof navigator !== 'undefined' ? navigator.mediaDevices : null
  if (!md?.getUserMedia || !md.enumerateDevices) return false
  try {
    const dispositivos = await md.enumerateDevices()
    return dispositivos.some((d) => d.kind === 'videoinput')
  } catch {
    return false
  }
}
