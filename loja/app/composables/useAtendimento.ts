// O atendimento da página do cliente: consulta ao abrir, de novo a cada 10 s enquanto ainda muda
// e na volta à aba; vibra quando a senha é chamada. A última consulta que deu certo fica na tela
// mesmo quando a seguinte falha. Sem tempo real: tudo é a consulta.
type Acao = 'chegada' | 'cancelamento'

const INTERVALO = 10000

// sem resposta do servidor (sem rede, tempo esgotado) e no 404, que vem em inglês do Laravel
const ERRO_PADRAO: Record<Acao, string> = {
  chegada: 'Não consegui pôr o pedido na fila. Tente de novo.',
  cancelamento: 'Não consegui cancelar.'
}

export function useAtendimento(token: string) {
  const { $api } = useNuxtApp()
  const { atualizarPedido, esquecerPedido } = usePedidos()
  const visibilidade = useDocumentVisibility()

  const url = `v1/atendimento/publico/atendimento/${token}`

  const atendimento = shallowRef<Atendimento | null>(null)
  // a primeira consulta já voltou, deu certo ou não
  const respondeu = ref(false)
  const naoEncontrado = ref(false)
  const semConexao = ref(false)
  const enviando = ref<Acao | null>(null)

  // a consulta que saiu antes de uma ação voltar não desfaz o que a ação trouxe
  let versao = 0
  let consulta: Promise<void> | null = null
  let ativo = true

  function mostrar(novo: Atendimento) {
    atendimento.value = novo
    naoEncontrado.value = false
    semConexao.value = false
    atualizarPedido({
      token,
      codsetor: novo.codsetor,
      codatendimento: novo.codatendimento,
      criacao: novo.criacao,
      situacao: novo.situacao
    })
  }

  // a volta à aba e o relógio juntos viram uma consulta só
  function consultar(): Promise<void> {
    consulta ??= (async () => {
      const desde = versao
      try {
        const { data } = await $api<{ data: Atendimento }>(url)
        if (desde === versao) mostrar(data)
      } catch (erro) {
        if (desde !== versao) return
        // o token que não existe mais (o papel de antes da TASK-343) sai da lista do celular
        if (statusDoErro(erro) === 404) {
          naoEncontrado.value = true
          esquecerPedido(token)
        } else {
          semConexao.value = true
        }
      } finally {
        consulta = null
        respondeu.value = true
      }
    })()
    return consulta
  }

  // Cada ciclo começa 10 s depois do fim do anterior. Entregue ou cancelado não muda mais sozinho;
  // sem atendimento (a primeira consulta falhou), só a volta à aba ou o recarregar tentam de novo.
  const { resume } = useTimeoutPoll(async () => {
    const situacao = atendimento.value?.situacao
    if (situacao && ATUALIZANDO.includes(situacao) && visibilidade.value === 'visible') {
      await consultar()
    }
  }, INTERVALO, { immediate: false })

  watch(visibilidade, (agora) => {
    if (agora === 'visible') void consultar()
  })

  // Para o cliente olhar a tela. Só na mudança que a página viu: quem abre já chamado não vibra.
  // O celular sem vibração (o iPhone) não faz nada.
  const { vibrate } = useVibrate({ pattern: [300, 150, 300] })
  watch(() => atendimento.value?.vez?.situacao, (agora, antes) => {
    if (antes === 'aguardando' && agora === 'chamada') vibrate()
  })

  // "Já estou na loja" e "Cancelar": a resposta é o atendimento de depois. O toque enquanto a
  // anterior não volta não manda de novo. Volta o texto do erro, para quem chamou mostrar.
  async function enviar(acao: Acao): Promise<string | null> {
    if (enviando.value) return null
    enviando.value = acao
    try {
      const { data } = await $api<{ data: Atendimento }>(`${url}/${acao}`, { method: 'POST' })
      versao++
      mostrar(data)
      return null
    } catch (erro) {
      return statusDoErro(erro) === 404 ? ERRO_PADRAO[acao] : mensagemErro(erro, ERRO_PADRAO[acao])
    } finally {
      enviando.value = null
    }
  }

  onScopeDispose(() => {
    ativo = false
  })

  // o primeiro ciclo conta do fim da primeira consulta; quem saiu antes dela voltar não começa
  void consultar().then(() => {
    if (ativo) resume()
  })

  return { atendimento, respondeu, naoEncontrado, semConexao, enviando, enviar }
}

function statusDoErro(erro: unknown): number | undefined {
  return (erro as { statusCode?: number } | null)?.statusCode
}
