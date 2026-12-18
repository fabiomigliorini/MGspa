import { useQuasar } from 'quasar'
import { useRouter } from 'vue-router'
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
  const router = useRouter()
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
      await sAtendimento.chamar(s.codatendimentosenha)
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
      () => sAtendimento.devolver(s.codatendimentosenha),
      `Senha ${s.senha} voltou para a fila.`,
      'Não consegui devolver a senha para a fila.',
    )

  // no pedido adiantado (o cliente ainda fora da loja), desfaz o Adiantar: a senha deixa de
  // existir e a tela passa para o endereço do pedido
  const desfazerChamada = async (s) => {
    const adiantado = s.pedido?.foradaloja && !s.pedido.whatsapp
    const ok = await executar(
      () => sAtendimento.desfazerChamada(s.codatendimentosenha),
      adiantado
        ? `Pedido de ${s.pedido.nome} voltou para fora da loja.`
        : `Senha ${s.senha} voltou para a fila, no mesmo lugar.`,
      'Não consegui devolver a senha para a fila.',
    )
    if (ok && adiantado) router.replace(`/atendimento/pedido/${s.pedido.codatendimentopedido}`)
    return ok
  }

  const desfazerPronto = (s) =>
    executar(
      () => sAtendimento.desfazerPronto(s.codatendimentosenha),
      `Senha ${s.senha} voltou para o seu Eu atendo.`,
      'Não consegui desfazer o pronto.',
    )

  const assumir = (s) =>
    executar(
      () => sAtendimento.assumir(s.codatendimentosenha),
      `Senha ${s.senha} agora é sua.`,
      'Não consegui assumir a senha.',
    )

  const aprontar = (s) =>
    executar(
      () => sAtendimento.aprontar(s.codatendimentosenha),
      `Senha ${s.senha} pronta: espera o cliente buscar.`,
      'Não consegui marcar a senha como pronta.',
    )

  const atender = (s) =>
    executar(
      () => sAtendimento.atender(s.codatendimentosenha),
      `Senha ${s.senha} entregue.`,
      'Não consegui dar a senha por entregue.',
    )

  // a senha com pedido cancela o pedido junto (o servidor faz)
  const cancelarSenha = (s) =>
    new Promise((resolve) => {
      const quem = s.pedido ? ` e o pedido de ${s.pedido.nome}` : ''
      $q.dialog({
        title: 'Cancelar senha',
        message: `Cancelar a senha ${s.senha}${quem}? Ela sai da fila.`,
        cancel: true,
      })
        .onOk(async () =>
          resolve(
            await executar(
              () => sAtendimento.cancelarSenha(s.codatendimentosenha),
              `Senha ${s.senha} cancelada.`,
              'Não consegui cancelar a senha.',
            ),
          ),
        )
        .onCancel(() => resolve(false))
    })

  const cancelarPedido = (pedido) =>
    new Promise((resolve) => {
      $q.dialog({
        title: 'Cancelar pedido',
        message: `Cancelar o pedido de ${pedido.nome}?`,
        cancel: true,
      })
        .onOk(async () =>
          resolve(
            await executar(
              () => sAtendimento.cancelarPedido(pedido.codatendimentopedido),
              `Pedido de ${pedido.nome} cancelado.`,
              'Não consegui cancelar o pedido.',
            ),
          ),
        )
        .onCancel(() => resolve(false))
    })

  // o pedido de quem ainda não chegou: o atendente adianta o serviço e ele vai para Eu atendo,
  // já como senha: a tela passa para o endereço dela. Sem confirmação: o botão fica no pedido, e
  // o clique duplo é a escolha de quem clicou.
  const adiantar = async (pedido) => {
    const ok = await executar(
      () => sAtendimento.adiantar(pedido.codatendimentopedido),
      `Pedido de ${pedido.nome} adiantado: está em Eu atendo.`,
      'Não consegui adiantar o pedido.',
    )
    const senha = ok && sAtendimento.naFila(null, pedido.codatendimentopedido)?.item
    if (senha?.codatendimentosenha)
      router.replace(`/atendimento/senha/${senha.codatendimentosenha}`)
    return ok
  }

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
    cancelarSenha,
    cancelarPedido,
    adiantar,
  }
}
