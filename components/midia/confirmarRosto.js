import { Dialog } from 'quasar'
import { api } from 'src/services/api'
import MgConfirmacaoRosto from '@components/midia/MgConfirmacaoRosto.vue'

// Confirmar com selfie antes de uma operação delicada (TASK-320). A API diz se precisa: quem
// não tem rosto marcado (ou não assinou o termo em vigor) e quem confirmou há menos de 10
// minutos neste login passam direto. Precisando, abre a janela da selfie.
// Devolve true quando pode seguir e false quando a pessoa cancelou; erro da API sobe para
// quem chamou avisar.
//   if (!(await confirmarRosto('escala-ciente'))) return
export async function confirmarRosto(operacao) {
  const { data } = await api.post('v1/rosto/confirmacao', { operacao })
  if (!data.necessaria) return true
  return new Promise((resolve) => {
    Dialog.create({
      component: MgConfirmacaoRosto,
      componentProps: { operacao, pedido: data },
    })
      .onOk(() => resolve(true))
      .onCancel(() => resolve(false))
  })
}
