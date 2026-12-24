// O "Só algumas": o PDF com só as páginas escolhidas, gerado no celular. É ele que vai para o
// pedido: o PDF chega no balcão já cortado.

export class PdfProtegido extends Error {}

export async function cortarPdf(arquivo: File, paginas: number[], selecao: string): Promise<File> {
  const { PDFDocument } = await import('pdf-lib')
  const original = await PDFDocument.load(await arquivo.arrayBuffer(), { ignoreEncryption: true })
  // abre ignorando a proteção só para saber se tem: o protegido não se separa
  if (original.isEncrypted) throw new PdfProtegido()
  const novo = await PDFDocument.create()
  const copiadas = await novo.copyPages(original, paginas.map(p => p - 1))
  copiadas.forEach(p => novo.addPage(p))
  const bytes = await novo.save()
  const base = arquivo.name.replace(/\.pdf$/i, '')
  return new File([bytes as BlobPart], `${base} (p. ${selecao}).pdf`, { type: 'application/pdf' })
}
