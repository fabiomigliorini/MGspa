import { useQuasar } from 'quasar'
import { extrairErro } from '@components/extrairErro'
import { atendimentoStore } from 'stores/atendimento'

// Os botões da fila de cópias (TASK-323), os mesmos na barra da tela e no clique duplo do painel
// lateral: cada um faz uma coisa, avisa o que fez e mostra o motivo quando o servidor recusa.
// Nenhum pula para outro atendimento: o mesmo segue no meio, com o desfazer na linha do tempo (a
// entregue e a cancelada vão para as Últimas do painel). Cada operação tem como ser consertada:
// Atender e Assumir pelo Devolver à fila, Adiantar pelo Devolver à fila (volta para fora da loja),
// Pronto pelo Desfazer pronto, Entregue pelo Reabrir e Cancelar pelo Desfazer cancelamento.
export function useAcoesFila() {
  const $q = useQuasar()
  const sAtendimento = atendimentoStore()

  const avisarErro = (e, padrao) => {
    $q.notify({ color: 'red-5', message: extrairErro(e, padrao), timeout: 6000 })
  }

  const executar = async (fazer, ok, erro) => {
    if (sAtendimento.salvando) return false
    try {
      await fazer()
      if (ok) $q.notify({ color: 'green-5', message: ok })
      return true
    } catch (e) {
      avisarErro(e, erro)
      return false
    }
  }

  const chamar = async (s) => {
    if (sAtendimento.salvando) return false
    try {
      await sAtendimento.chamar(s.codatendimento)
      $q.notify({
        color: 'green-5',
        icon: 'campaign',
        message: `Chame a senha ${s.senha}.`,
        timeout: 8000,
      })
      return true
    } catch (e) {
      avisarErro(e, 'Não consegui chamar a senha.')
      return false
    }
  }

  const devolver = (s) =>
    executar(
      () => sAtendimento.devolver(s.codatendimento),
      `Senha ${s.senha} voltou para a fila.`,
      'Não consegui devolver a senha para a fila.',
    )

  // no pedido adiantado (o cliente ainda fora da loja), desfaz o Adiantar: a senha deixa de
  // existir e o atendimento volta para fora da loja, na mesma tela
  const desfazerChamada = (s) => {
    const adiantado = s.pedido?.foradaloja && !s.pedido.whatsapp
    return executar(
      () => sAtendimento.desfazerChamada(s.codatendimento),
      adiantado
        ? `Pedido${s.pedido.nome ? ` de ${s.pedido.nome}` : ''} voltou para fora da loja.`
        : `Senha ${s.senha} voltou para a fila, no mesmo lugar.`,
      'Não consegui devolver a senha para a fila.',
    )
  }

  const desfazerPronto = (s) =>
    executar(
      () => sAtendimento.desfazerPronto(s.codatendimento),
      `Senha ${s.senha} voltou para o seu Eu atendo.`,
      'Não consegui desfazer o pronto.',
    )

  const assumir = (s) =>
    executar(
      () => sAtendimento.assumir(s.codatendimento),
      `Senha ${s.senha} agora é sua.`,
      'Não consegui assumir a senha.',
    )

  const aprontar = (s) =>
    executar(
      () => sAtendimento.aprontar(s.codatendimento),
      `Senha ${s.senha} pronta: espera o cliente buscar.`,
      'Não consegui marcar a senha como pronta.',
    )

  const atender = (s) =>
    executar(
      () => sAtendimento.atender(s.codatendimento),
      `Senha ${s.senha} entregue.`,
      'Não consegui dar a senha por entregue.',
    )

  // a senha da fila e o pedido de quem ainda está fora da loja (sem senha): o mesmo atendimento
  const cancelar = (s) =>
    new Promise((resolve) => {
      const nome = s.pedido?.nome
      const titulo = s.senha ? 'Cancelar senha' : 'Cancelar pedido'
      const pergunta = s.senha
        ? `Cancelar a senha ${s.senha}${nome ? ` de ${nome}` : ''}? Ela sai da fila.`
        : `Cancelar o pedido${nome ? ` de ${nome}` : ''}?`
      const feito = s.senha
        ? `Senha ${s.senha} cancelada.`
        : `Pedido${nome ? ` de ${nome}` : ''} cancelado.`
      $q.dialog({ title: titulo, message: pergunta, cancel: true })
        .onOk(async () =>
          resolve(
            await executar(
              () => sAtendimento.cancelar(s.codatendimento),
              feito,
              'Não consegui cancelar.',
            ),
          ),
        )
        .onCancel(() => resolve(false))
    })

  // o pedido de quem ainda não chegou: o atendente adianta o serviço e ele vai para Eu atendo,
  // já com senha, na mesma tela. Sem confirmação: o botão fica no pedido, e o clique duplo é a
  // escolha de quem clicou.
  const adiantar = (s) =>
    executar(
      () => sAtendimento.adiantar(s.codatendimento),
      `Pedido${s.pedido?.nome ? ` de ${s.pedido.nome}` : ''} adiantado: está em Eu atendo.`,
      'Não consegui adiantar o pedido.',
    )

  return {
    avisarErro,
    executar,
    chamar,
    devolver,
    desfazerChamada,
    desfazerPronto,
    assumir,
    aprontar,
    atender,
    cancelar,
    adiantar,
  }
}
