// confirmar({ titulo, mensagem }) → true quando o cliente confirma
import { CopiasConfirmar } from '#components'

type Pergunta = InstanceType<typeof CopiasConfirmar>['$props']

export function useConfirmar() {
  const modal = useOverlay().create(CopiasConfirmar)
  return async (pergunta: Pick<Pergunta, 'titulo' | 'mensagem' | 'cancelar' | 'confirmar' | 'cor'>): Promise<boolean> =>
    !!(await modal.open(pergunta).result)
}
