// Os dois botões de escolher do celular: fotos da galeria e PDFs, vários de uma vez. O tipo real
// de cada arquivo é que decide o destino (usePedidoCopias.adicionar).
export function useSeletorArquivos(aoEscolher: (arquivos: File[]) => void) {
  function seletor(accept: string) {
    const { open, onChange } = useFileDialog({ accept, multiple: true, reset: true })
    onChange((lista) => {
      if (lista?.length) aoEscolher([...lista])
    })
    return () => open()
  }

  return {
    escolherFotos: seletor('image/jpeg,image/png,image/webp'),
    escolherPdfs: seletor('application/pdf')
  }
}
