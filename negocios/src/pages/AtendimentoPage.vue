<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { extrairErro } from '@components/extrairErro'
import {
  formataCnpjCpf,
  formataCodigo,
  formataReal,
  formataTelefone,
  formataTimestamp,
} from '@components/formatters'
import { paraDate } from '@components/utils/datas'
import MgEmptyState from '@components/MgEmptyState.vue'
import AtendimentoTrabalho from 'components/atendimento/AtendimentoTrabalho.vue'
import DialogClienteBalcao from 'components/atendimento/DialogClienteBalcao.vue'
import LinhaDoTempo from 'components/atendimento/LinhaDoTempo.vue'
import { useAcoesFila } from 'src/composables/useAcoesFila'
import { db } from 'boot/db'
import { atendimentoStore, situacao as situacaoDe } from 'stores/atendimento'
import { negocioStore } from 'stores/negocio'
import { produtoStore } from 'stores/produto'

// O atendimento de cópias (TASK-323/324): a fila e o detalhe são a mesma tela. Os painéis são os
// da fila do setor do PDV (à esquerda o que está nas mãos da loja e as Últimas encerradas; à
// direita quem espera e os números do dia); no meio, um atendimento por vez: a senha (com o
// pedido dela) ou o pedido que ainda não chegou, com o resumo, a linha do tempo, o cliente e um
// card por trabalho (a prévia, o que fazer e a conta do preço). O endereço é o do atendimento
// (/atendimento/senha/…); a /fila abre o meu mais antigo ou a próxima da Fila.
// A linha do tempo (TASK-331), numa coluna estreita à esquerda, junta a situação, o histórico e os
// botões: os eventos um a um, do mais antigo ao mais novo, com o vai e volta, e embaixo as etapas
// que faltam. A etapa que falta avança (Chamar ou Adiantar, Gerar ou Abrir negócio, Marcar pronto,
// Entregar); o botão do último ponto mexe na situação de agora (Voltar para a fila, com o Não veio
// e o Devolver; Assumir; Desfazer pronto; Reabrir). Avançar é direto; voltar pede confirmação. O
// que não vale agora diz o motivo. O Cancelar fica avulso, no cabeçalho, com o Desfazer
// cancelamento. Ao lado, o cliente e os trabalhos, dois por linha; na senha de retirada, o Veio
// buscar: o serviço pronto que ela vem buscar.
// O pedido da senha se monta e se altera no balcão (TASK-330): o Alterar pedido, no card do
// cliente ao lado do lápis (o Montar pedido, na senha sem arquivos), abre o passo a passo do app
// Atendimento numa aba nova; o nome, o CPF/CNPJ e as observações mudam no card do cliente.

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sAtendimento = atendimentoStore()
const sNegocio = negocioStore()
const sProduto = produtoStore()
const acoes = useAcoesFila()

const INTERVALO = 5000 // a fila se atualiza sozinha enquanto a tela está aberta

// ---- o que está no meio ----
const tipo = computed(() => route.params.tipo || null)
const codigo = computed(() => (route.params.codigo ? parseInt(route.params.codigo) : null))

// o atendimento na fila do PDV, para a barra: { grupo, item } ou null
const naFila = computed(() => {
  if (!codigo.value) return null
  return tipo.value === 'pedido'
    ? sAtendimento.naFila(null, codigo.value)
    : sAtendimento.naFila(codigo.value, null)
})
const grupo = computed(() => naFila.value?.grupo || null)
const item = computed(() => naFila.value?.item || null)

// a tela é montada a cada endereço: o detalhe do anterior não aparece no meio do novo
sAtendimento.detalhe = null
const detalhe = computed(() => sAtendimento.detalhe)
const situacao = computed(() => situacaoDe(detalhe.value?.situacao))
const senha = computed(() => detalhe.value?.senha || null)
const pedido = computed(() => detalhe.value?.pedido || null)

// a espera até ser chamado, em minutos (do papel ou da volta pelo "Não veio")
const espera = computed(() => {
  if (!senha.value?.chamada) return null
  const desde = paraDate(senha.value.retorno || senha.value.emissao)
  const chamada = paraDate(senha.value.chamada)
  return Math.max(0, Math.floor((chamada - desde) / 60000))
})

// no cabeçalho, de quem é o atendimento chamado
const quemAtende = computed(() => {
  if (grupo.value === 'eu') return 'Você atende'
  if (grupo.value === 'outros') return `Com ${item.value.usuariochamada || 'outro atendente'}`
  return null
})

// ---- a barra: o motivo de cada botão desabilitado (null = pode) ----

const encerrado = computed(() => ['atendido', 'cancelado'].includes(detalhe.value?.situacao))

// a fila do PDV é de um setor: o atendimento de outro só se vê. O que ainda está aberto e não
// aparece na fila (a fila ainda não voltou do servidor) espera a próxima atualização.
const outroSetor = computed(() => {
  if (!sAtendimento.fila) return 'Sem a fila deste PDV'
  if (detalhe.value && detalhe.value.codsetor !== sAtendimento.fila.codsetor) {
    return 'Atendimento de outro setor'
  }
  if (!item.value && !encerrado.value) return 'Atualizando a fila…'
  return null
})

const motivoReabrir = computed(() => {
  if (outroSetor.value) return outroSetor.value
  return senha.value ? null : 'Sem senha para reabrir'
})

// o pedido adiantado: o cliente ainda não chegou na loja
const adiantado = computed(
  () => !!item.value?.pedido?.foradaloja && !item.value.pedido.whatsapp && grupo.value === 'eu',
)

// o motivo comum de quem não está nas minhas mãos
const naoEMeu = computed(() => {
  if (outroSetor.value) return outroSetor.value
  if (grupo.value === 'fila') return 'Atenda primeiro'
  if (grupo.value === 'foradaloja') return 'O cliente ainda não chegou: adiante primeiro'
  if (grupo.value === 'outros') {
    return `Quem atende é ${item.value.usuariochamada || 'outro atendente'}: assuma antes`
  }
  if (detalhe.value?.situacao === 'atendido') return 'Já entregue: reabra antes'
  if (detalhe.value?.situacao === 'cancelado') return 'Cancelada: desfaça o cancelamento antes'
  return null
})

const motivoCancelar = computed(() => {
  if (outroSetor.value) return outroSetor.value
  if (detalhe.value?.situacao === 'atendido') return 'Já entregue: reabra antes'
  return null
})

const motivoAtender = computed(() => {
  if (outroSetor.value) return outroSetor.value
  if (grupo.value === 'eu') return 'Você já atende'
  if (grupo.value === 'prontos') return 'Já está pronta'
  if (detalhe.value?.situacao === 'atendido') return 'Já entregue'
  if (detalhe.value?.situacao === 'cancelado') return 'Cancelada'
  return null
})

const motivoNaoVeio = computed(() => {
  if (grupo.value === 'eu') return adiantado.value ? 'O cliente ainda não chegou na loja' : null
  if (grupo.value === 'prontos') return 'Já está pronta: desfaça o pronto antes'
  return naoEMeu.value
})

const motivoDevolver = computed(() => {
  if (grupo.value === 'eu') return null
  if (grupo.value === 'prontos') return 'Já está pronta: desfaça o pronto antes'
  if (grupo.value === 'fila') return 'Já está na fila'
  return naoEMeu.value
})

// a senha de retirada não tem negócio: a cobrança é do serviço pronto que ela veio buscar
const retirada = computed(() => item.value?.fila === 'retirada')
const pronto = computed(() => (item.value?.origem ? `pronto ${item.value.origem}` : 'pronto'))

const motivoNegocio = computed(() => {
  if (grupo.value === 'eu' || grupo.value === 'prontos') {
    if (retirada.value) return `A senha de retirada não tem negócio: gere no ${pronto.value}`
    if (item.value.codnegocio) return `Já gerou o negócio ${formataCodigo(item.value.codnegocio)}`
    return null
  }
  return naoEMeu.value
})

const motivoPronto = computed(() => {
  if (grupo.value === 'eu') {
    return item.value.fila === 'retirada'
      ? 'A retirada não fica pronta: dê Entregue ao entregar'
      : null
  }
  return naoEMeu.value
})

// entregar exige pelo menos um negócio fechado e nenhum aberto (o cancelado não conta). A
// retirada passa sem negócio; a que veio buscar um pronto entrega os dois juntos, e aí vale o
// negócio dele.
const motivoAtendida = computed(() => {
  if (grupo.value !== 'eu' && grupo.value !== 'prontos') return naoEMeu.value
  const s = item.value
  if (retirada.value) {
    if (!s.origem || s.negociofechadoorigem) return null
    return s.codnegocioabertoorigem
      ? `Feche ou cancele o negócio ${formataCodigo(s.codnegocioabertoorigem)} do ${pronto.value}`
      : `Gere o negócio do ${pronto.value} e feche antes`
  }
  if (s.negociofechado) return null
  return s.codnegocioaberto
    ? `Feche ou cancele o negócio ${formataCodigo(s.codnegocioaberto)}`
    : 'Gere o negócio e feche antes de entregar'
})

// ---- o pedido no balcão (TASK-330) ----
// por que não monta nem altera o pedido: o do servidor (negócio, pronta, atendida, cancelada) ou o
// do PDV (outro setor)
const motivoPedido = computed(() => {
  if (!senha.value) return 'Sem senha: o pedido de quem não chegou muda só pelo celular dele'
  return outroSetor.value || senha.value.motivopedido || null
})

// a aba abre já no clique (o navegador bloqueia a que abre depois de esperar o servidor) e recebe
// o endereço quando a chave da senha chega
const abrindoPedido = ref(false)
const abrirPedido = async () => {
  if (motivoPedido.value || abrindoPedido.value) return
  const aba = window.open('', '_blank')
  abrindoPedido.value = true
  try {
    const url = await sAtendimento.enderecoDoPedido(senha.value.codatendimentosenha)
    if (aba) {
      aba.opener = null
      aba.location.href = url
    } else {
      window.open(url, '_blank', 'noopener')
    }
  } catch (e) {
    aba?.close()
    acoes.avisarErro(e, 'Não consegui abrir o pedido.')
  } finally {
    abrindoPedido.value = false
  }
}

// de onde veio o pedido: o celular, o WhatsApp ou o balcão (pelo PDV)
const iconeOrigem = computed(() => {
  if (pedido.value?.whatsapp) return 'mdi-whatsapp'
  return pedido.value?.balcao ? 'storefront' : 'smartphone'
})

// o card do cliente: muda enquanto a senha não foi cancelada, mesmo depois do negócio
const dialogCliente = ref(false)
const motivoCliente = computed(() => {
  if (!senha.value) return 'Sem senha: os dados são os que o cliente mandou pelo celular'
  if (senha.value.fila === 'retirada') return 'Altere o cliente na senha do serviço'
  if (senha.value.cancelada) return 'Senha cancelada'
  if (detalhe.value.codsetor !== sAtendimento.fila?.codsetor) return 'Atendimento de outro setor'
  return null
})

// ---- a linha do tempo (TASK-331) ----
// o que cada etapa que falta faz agora: { acao, fazer } ou { motivo }. Quem decide se pode é a
// mesma regra dos motivos acima; o servidor confere de novo.
const cancelado = computed(() => detalhe.value?.situacao === 'cancelado')

const faltaAtendimento = () => {
  if (outroSetor.value) return { motivo: outroSetor.value }
  if (grupo.value === 'fila') return { acao: 'Chamar', fazer: () => acoes.chamar(item.value) }
  if (grupo.value === 'foradaloja') return { acao: 'Adiantar', fazer: adiantar }
  return { motivo: motivoAtender.value }
}

const faltaPago = (p) => {
  // o negócio aberto se fecha nele; sem negócio valendo, gera
  const aberto = (p.negocios || []).find((n) => n.situacao === 'aberto')
  if (aberto) {
    return {
      acao: `Abrir negócio ${formataCodigo(aberto.codnegocio)}`,
      fazer: () => router.push(`/negocio/${aberto.codnegocio}`),
    }
  }
  if (motivoNegocio.value) return { motivo: motivoNegocio.value }
  return { acao: 'Gerar negócio', fazer: () => gerarNegocio(item.value) }
}

const faltaPronto = () => {
  if (motivoPronto.value) return { motivo: motivoPronto.value }
  return { acao: 'Marcar pronto', fazer: () => acoes.aprontar(item.value) }
}

const faltaEntregue = () => {
  if (motivoAtendida.value) return { motivo: motivoAtendida.value }
  return { acao: 'Entregar', fazer: () => acoes.atender(item.value) }
}

// o pedido fora da loja: o cliente pega a senha quando chega, não tem toque
const FALTAS = {
  fila: () => ({}),
  atendimento: faltaAtendimento,
  pago: faltaPago,
  pronto: faltaPronto,
  entregue: faltaEntregue,
}

// o botão do último ponto: o que muda a situação de agora; null quando não tem
const agora = () => {
  const s = detalhe.value?.situacao
  if (s === 'atendido') {
    return { label: 'Reabrir', icone: 'restore', motivo: motivoReabrir.value, fazer: reabrir }
  }
  if (s === 'pronto') {
    return {
      label: 'Desfazer pronto',
      icone: 'undo',
      motivo: grupo.value === 'prontos' ? null : naoEMeu.value || 'Atualizando a fila…',
      fazer: desfazerPronto,
    }
  }
  if (s === 'chamado') {
    if (grupo.value === 'outros') {
      return { label: 'Assumir', icone: 'front_hand', fazer: () => acoes.assumir(item.value) }
    }
    return {
      label: 'Voltar para a fila',
      icone: 'undo',
      motivo: grupo.value === 'eu' ? null : motivoDevolver.value || 'Atualizando a fila…',
      fazer: abrirVolta,
    }
  }
  return null
}

const pontos = computed(() => {
  const linha = detalhe.value?.linha || []
  const ultima = linha.findLastIndex((p) => p.tipo === 'situacao')
  return linha.map((p, i) => {
    if (p.tipo === 'falta') {
      const toque = cancelado.value ? {} : FALTAS[p.etapa]?.(p) || {}
      return { ...p, acao: null, motivo: null, fazer: null, ...toque }
    }
    if (i === ultima) return { ...p, agora: agora() }
    return p
  })
})

const tocar = (o) => {
  if (sAtendimento.salvando || gerando.value || !o.fazer) return
  o.fazer()
}

// Na fila: a senha chamada volta, de um dos dois jeitos, cada um dizendo o que faz
const dialogVolta = ref(false)
const volta = ref(null)
const abrirVolta = () => {
  volta.value = motivoNaoVeio.value ? 'devolver' : 'naoveio'
  dialogVolta.value = true
}
const voltar = async () => {
  const s = item.value
  dialogVolta.value = false
  if (volta.value === 'naoveio') await acoes.devolver(s)
  else await acoes.desfazerChamada(s)
}

// o pedido de quem ainda não chegou: o Adiantar pede confirmação
const adiantar = () => {
  const p = item.value.pedido
  $q.dialog({
    title: 'Adiantar',
    message: `Adiantar o pedido de ${p.nome || 'cliente sem nome'}? O cliente ainda não chegou: a senha nasce em atendimento com você.`,
    cancel: true,
  }).onOk(() => acoes.adiantar(p))
}

const desfazerPronto = () => {
  $q.dialog({
    title: 'Desfazer pronto',
    message: `Desfazer o pronto da senha ${item.value.senha}? Ela volta para o seu Eu atendo.`,
    cancel: true,
  }).onOk(() => acoes.desfazerPronto(item.value))
}

// ---- a senha de retirada: o Veio buscar (TASK-331) ----
const origem = computed(() => detalhe.value?.origem || null)
// os prontos do setor que esta retirada pode buscar: os que não têm outra retirada esperando
const prontosParaBuscar = computed(() =>
  (sAtendimento.fila?.prontos || []).filter(
    (p) => p.fila !== 'retirada' && (!p.retirada || p.retirada === senha.value?.senha),
  ),
)
const motivoOrigem = computed(() => {
  if (outroSetor.value) return outroSetor.value
  if (cancelado.value) return 'Cancelada: desfaça o cancelamento antes'
  if (detalhe.value?.situacao === 'atendido') return 'Já entregue'
  if (!prontosParaBuscar.value.length) return 'Nenhum serviço pronto no setor'
  return null
})
const dialogOrigem = ref(false)
const escolhida = ref(null)
const abrirOrigem = () => {
  escolhida.value = origem.value?.codatendimentosenha || null
  dialogOrigem.value = true
}
const ligarOrigem = async () => {
  const p = prontosParaBuscar.value.find((x) => x.codatendimentosenha === escolhida.value)
  if (!p) return
  dialogOrigem.value = false
  const ok = await acoes.executar(
    () => sAtendimento.ligarOrigem(senha.value.codatendimentosenha, p.codatendimentosenha),
    `A senha ${senha.value.senha} veio buscar a ${p.senha}.`,
    'Não consegui ligar a retirada ao serviço.',
  )
  if (ok) carregarDetalhe()
}

// ---- carregar ----
const carregarDetalhe = async () => {
  if (!codigo.value) return
  try {
    await sAtendimento.carregarDetalhe(tipo.value, codigo.value)
  } catch (e) {
    $q.notify({ color: 'red-5', message: extrairErro(e, 'Não consegui carregar o atendimento.') })
  }
}

// a fila do PDV: na /fila o erro aparece; no detalhe aberto da listagem (o PDV pode não ser de
// um setor com fila) fica quieto, e a tela mostra só o detalhe
const carregarFila = async () => {
  try {
    await sAtendimento.carregarFila()
  } catch (e) {
    if (!codigo.value) acoes.avisarErro(e, 'Não consegui carregar a fila.')
  }
}

// a tela que saiu no meio de uma consulta (o Gerar negócio navega) não agenda a próxima
let timer = null
let desmontado = false
const atualizar = async () => {
  if (document.visibilityState === 'visible' && !sAtendimento.salvando) {
    try {
      await sAtendimento.carregarFila()
    } catch {
      // a próxima volta tenta de novo
    }
  }
  if (!desmontado) timer = setTimeout(atualizar, INTERVALO)
}

// mudou de grupo (chamou, assumiu, ficou pronto, o colega mexeu): o detalhe acompanha
watch(grupo, (novo, antigo) => {
  if (novo !== antigo && sAtendimento.fila) carregarDetalhe()
})

// o pedido mudou fora daqui (a aba do Alterar pedido salvou, o cliente mandou os arquivos): a fila
// traz a alteração, e o detalhe acompanha
watch(
  () => item.value?.pedido?.alteracao,
  (nova) => {
    if (nova && detalhe.value && detalhe.value.pedido?.alteracao !== nova) carregarDetalhe()
  },
)
// o negócio da senha mudou (fechou, cancelou, outro foi gerado) ou a retirada ganhou o serviço: a
// fila traz a mudança, e a linha do tempo acompanha
watch(
  () =>
    item.value &&
    [
      item.value.codnegocio,
      item.value.codnegocioaberto,
      item.value.negociofechado,
      item.value.codatendimentosenhaorigem,
      item.value.negociofechadoorigem,
      item.value.retirada,
    ].join('|'),
  (nova, antiga) => {
    if (nova && antiga && nova !== antiga && detalhe.value) carregarDetalhe()
  },
)

// voltou para o PDV (da aba do pedido): o detalhe vem como ficou
const aoVoltar = () => {
  if (codigo.value && !sAtendimento.salvando) carregarDetalhe()
}

// a /fila vai para o meu mais antigo ou para a próxima, assim que a fila chega
watch(
  () => sAtendimento.padrao,
  (padrao) => {
    if (!codigo.value && padrao) router.replace(`/atendimento/senha/${padrao}`)
  },
  { immediate: true },
)

// ---- os botões do detalhe: o que já saiu da fila ----
const executar = async (fazer, ok, erro) => {
  if (sAtendimento.salvando) return
  try {
    await fazer()
    $q.notify({ color: 'green-5', message: ok })
    await carregarFila()
  } catch (e) {
    $q.notify({ color: 'red-5', message: extrairErro(e, erro), timeout: 6000 })
  }
}

const reabrir = () => {
  $q.dialog({
    title: 'Reabrir',
    message: `Reabrir a senha ${senha.value.senha}? Ela volta para o seu "Eu atendo" na fila.`,
    cancel: true,
  }).onOk(() =>
    executar(
      () => sAtendimento.reabrir(senha.value.codatendimentosenha),
      `Senha ${senha.value.senha} reaberta.`,
      'Não consegui reabrir a senha.',
    ),
  )
}

const descancelar = () => {
  const nome = senha.value ? `da senha ${senha.value.senha}` : `do pedido de ${pedido.value.nome}`
  $q.dialog({
    title: 'Desfazer cancelamento',
    message: `Desfazer o cancelamento ${nome}? Volta para onde estava.`,
    cancel: true,
  }).onOk(() =>
    executar(
      () =>
        senha.value
          ? sAtendimento.descancelarSenha(senha.value.codatendimentosenha)
          : sAtendimento.descancelarPedido(pedido.value.codatendimentopedido),
      'Cancelamento desfeito.',
      'Não consegui desfazer o cancelamento.',
    ),
  )
}

// ---- Gerar negócio ----
// o pedido pelo celular: os produtos (o preço do catálogo do PDV, como no leitor) e o cliente
// pelo CPF/CNPJ. Cliente que não está no cadastro do PDV fica para o atendente informar.
// O itemAdicionar manda o negócio ao servidor em segundo plano; um item atrás do outro, sem
// esperar, põe dois PUT do mesmo negócio em voo e o segundo bate na chave do primeiro. Por isso
// cada item espera o envio (o PUT igual ao de segundo plano é o mesmo, pelo dedup do axios).
const preencherNegocio = async (dados, uuid) => {
  const faltando = []
  for (const item of dados.itens) {
    const ret = await sProduto.buscarBarras(item.barras)
    if (ret.length !== 1) {
      faltando.push(item.produto)
      continue
    }
    await sNegocio.itemAdicionar(
      ret[0].codprodutobarra,
      ret[0].barras,
      ret[0].codproduto,
      ret[0].produto,
      ret[0].codimagem,
      item.quantidade,
      ret[0].preco,
    )
    await sNegocio.sincronizar(uuid)
  }
  if (faltando.length) {
    acoes.avisarErro(null, 'Não achei no PDV: ' + faltando.join(', ') + '. Lance à mão.')
  }
  if (dados.codpessoa && (await db.pessoa.get(dados.codpessoa))) {
    await sNegocio.informarPessoa(dados.codpessoa, null)
  } else if (dados.cnpj) {
    $q.notify({
      color: 'orange-8',
      message:
        `${dados.nome || 'O cliente'} pediu nota com o ${formataCnpjCpf(dados.cnpj, dados.fisica)}, ` +
        'que não está no cadastro do PDV: informe o cliente no negócio.',
      timeout: 0,
      actions: [{ icon: 'close', color: 'white' }],
    })
  }
}

// abre no PDV o negócio vazio (ou um novo) e amarra à senha: o negócio precisa ir ao servidor
// antes, para ter o código. O card do negócio (painel da direita) já sai com a senha.
const gerando = ref(null)
const gerarNegocio = async (s) => {
  if (gerando.value) return
  gerando.value = s.codatendimentosenha
  try {
    // o pedido com acabamento que não cabe (ex.: encadernação acima do kit) recusa antes
    let dados = null
    if (s.pedido) {
      dados = await sAtendimento.negocioDoPedido(s.pedido.codatendimentopedido)
      if (dados.erro) {
        acoes.avisarErro(null, dados.erro)
        return
      }
    }
    const neg = await sNegocio.carregarPrimeiroVazioOuCriar(false)
    if (!neg) return
    if (dados) {
      await preencherNegocio(dados, neg.uuid)
    }
    if (!sNegocio.negocio.codnegocio) {
      await sNegocio.sincronizar(neg.uuid)
    }
    const codnegocio = sNegocio.negocio.codnegocio
    if (!codnegocio) {
      acoes.avisarErro(null, 'Sem conexão com o servidor: o negócio não ficou ligado à senha.')
      return
    }
    const cards = await sAtendimento.ligarNegocio(s.codatendimentosenha, codnegocio)
    if (sNegocio.negocio?.uuid === neg.uuid) sNegocio.negocio.AtendimentoS = cards
    await db.negocio.update(neg.uuid, { AtendimentoS: cards })
    router.push('/offline/' + neg.uuid)
  } catch (e) {
    acoes.avisarErro(e, 'Não consegui gerar o negócio da senha.')
  } finally {
    gerando.value = null
  }
}

onMounted(async () => {
  window.addEventListener('focus', aoVoltar)
  await Promise.all([carregarFila(), carregarDetalhe()])
  if (!desmontado) timer = setTimeout(atualizar, INTERVALO)
})

onUnmounted(() => {
  desmontado = true
  clearTimeout(timer)
  window.removeEventListener('focus', aoVoltar)
})
</script>

<template>
  <q-page>
    <div v-if="detalhe" class="q-pa-md" style="max-width: 1086px; margin: auto">
      <!-- cabeçalho -->
      <div class="row items-center q-mb-md">
        <div class="col-12 col-sm row items-center no-wrap">
          <q-avatar :icon="situacao.icone" :color="situacao.cor" text-color="white" />
          <div class="col q-ml-md overflow-hidden">
            <div v-if="senha" class="text-h5 ellipsis">Senha {{ senha.senha }}</div>
            <div v-else class="text-h5 ellipsis">
              Pedido {{ formataCodigo(pedido.codatendimentopedido) }}
            </div>
            <div class="text-caption text-grey-7 ellipsis">
              <q-badge :color="situacao.cor" :label="detalhe.situacaodescricao" />
              <template v-if="quemAtende"> · {{ quemAtende }}</template>
              · {{ detalhe.setor }}
              <template v-if="pedido?.nome"> · {{ pedido.nome }}</template>
            </div>
          </div>
        </div>
        <!-- o Cancelar fica avulso: o resto muda pela linha do tempo -->
        <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
          <div v-if="cancelado">
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="restore"
              :disable="!!outroSetor || sAtendimento.salvando"
              @click="descancelar"
            />
            <q-tooltip>{{ outroSetor || 'Desfazer cancelamento' }}</q-tooltip>
          </div>
          <div v-else>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="block"
              :disable="!!motivoCancelar || sAtendimento.salvando"
              @click="
                grupo === 'foradaloja'
                  ? acoes.cancelarPedido(item.pedido)
                  : acoes.cancelarSenha(item)
              "
            />
            <q-tooltip>
              {{
                motivoCancelar || (grupo === 'foradaloja' ? 'Cancelar pedido' : 'Cancelar senha')
              }}
            </q-tooltip>
          </div>
        </div>
      </div>

      <!-- resumo -->
      <div class="row q-col-gutter-md q-mb-md">
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Situação</div>
            <div class="text-h6" :class="`text-${situacao.cor}`">
              {{ detalhe.situacaodescricao }}
            </div>
            <div class="text-caption text-grey-7">{{ senha?.descricao || 'Sem senha' }}</div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Espera até chamar</div>
            <div class="text-h6">{{ espera === null ? '—' : `${espera} min` }}</div>
            <div class="text-caption text-grey-7">
              <template v-if="senha">Senha às {{ formataTimestamp(senha.emissao, 2) }}</template>
              <template v-else>Pedido em {{ formataTimestamp(pedido.criacao, 2) }}</template>
            </div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Valor estimado</div>
            <div class="text-h6 text-primary text-weight-bold">
              {{ pedido ? formataReal(pedido.valor) : '—' }}
            </div>
            <div class="text-caption text-grey-7">
              {{ pedido && !pedido.balcao ? 'pelo celular' : 'no balcão' }}
            </div>
          </q-card>
        </div>
        <div class="col-xs-6 col-sm-3">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Páginas</div>
            <div class="text-h6">{{ pedido ? pedido.paginas : '—' }}</div>
            <div class="text-caption text-grey-7">
              <template v-if="pedido">
                {{ pedido.arquivos.length }}
                {{ pedido.arquivos.length == 1 ? 'arquivo' : 'arquivos' }}
              </template>
              <template v-else>sem arquivos</template>
            </div>
          </q-card>
        </div>
      </div>

      <div class="row q-col-gutter-md">
        <!-- a linha do tempo: a situação, o histórico e o que dá para fazer agora (TASK-331) -->
        <div class="col-12 col-md-4">
          <LinhaDoTempo
            :pontos="pontos"
            :desabilitado="sAtendimento.salvando || !!gerando"
            @tocar="tocar"
          />
        </div>

        <!-- ao lado: o cliente e os trabalhos -->
        <div class="col-12 col-md-8">
          <!-- a senha de retirada: o serviço pronto que o cliente veio buscar -->
          <q-card v-if="senha?.fila === 'retirada'" flat bordered class="q-mb-md">
            <q-item-label header class="row items-center no-wrap">
              Veio buscar
              <q-space />
              <div>
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  :color="origem ? 'grey-7' : 'primary'"
                  :icon="origem ? 'edit' : 'link'"
                  :disable="!!motivoOrigem || sAtendimento.salvando"
                  @click="abrirOrigem"
                />
                <q-tooltip>{{ motivoOrigem || 'Informar o serviço que veio buscar' }}</q-tooltip>
              </div>
            </q-item-label>
            <q-item>
              <q-item-section avatar>
                <q-icon name="shopping_bag" color="grey-6" />
              </q-item-section>
              <q-item-section v-if="origem">
                <q-item-label>
                  <router-link :to="`/atendimento/senha/${origem.codatendimentosenha}`">
                    Senha {{ origem.senha }}
                  </router-link>
                </q-item-label>
                <q-item-label caption>
                  <template v-if="origem.pronto"
                    >Pronto às {{ formataTimestamp(origem.pronto, 0) }}</template
                  >
                  <template v-for="n in origem.negocios" :key="n.codnegocio">
                    · negócio {{ formataCodigo(n.codnegocio) }} {{ n.situacao }}
                  </template>
                </q-item-label>
              </q-item-section>
              <q-item-section v-else>
                <q-item-label>Não informado</q-item-label>
                <q-item-label caption>
                  A senha nasceu solta no totem: informe o serviço pronto que o cliente veio buscar.
                </q-item-label>
              </q-item-section>
            </q-item>
          </q-card>

          <!-- o cliente -->
          <q-card v-if="pedido?.nome || pedido?.celular" flat bordered class="q-mb-md">
            <q-item-label header class="row items-center no-wrap">
              Cliente
              <q-space />
              <div class="row items-center no-wrap">
                <div v-if="senha">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    :disable="!!motivoCliente || sAtendimento.salvando"
                    @click="dialogCliente = true"
                  />
                  <q-tooltip>{{ motivoCliente || 'Alterar o cliente' }}</q-tooltip>
                </div>
                <div v-if="senha && pedido?.arquivos.length">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit_document"
                    :loading="abrindoPedido"
                    :disable="!!motivoPedido"
                    @click="abrirPedido"
                  />
                  <q-tooltip>{{ motivoPedido || 'Alterar pedido' }}</q-tooltip>
                </div>
              </div>
            </q-item-label>
            <q-item>
              <q-item-section avatar>
                <q-icon :name="iconeOrigem" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label class="text-subtitle1">{{ pedido.nome || 'Sem nome' }}</q-item-label>
                <q-item-label v-if="pedido.celular" caption>
                  {{ formataTelefone(pedido.celular) }}
                </q-item-label>
              </q-item-section>
            </q-item>
            <q-item v-if="pedido.cnpj">
              <q-item-section avatar>
                <q-icon name="receipt_long" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ formataCnpjCpf(pedido.cnpj, pedido.fisica) }}</q-item-label>
                <q-item-label caption>Nota para</q-item-label>
              </q-item-section>
            </q-item>
            <q-item v-if="pedido.observacoes">
              <q-item-section avatar>
                <q-icon name="chat" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label style="white-space: pre-line">{{ pedido.observacoes }}</q-item-label>
                <q-item-label caption>Observação do cliente</q-item-label>
              </q-item-section>
            </q-item>
            <q-item v-if="pedido.observacoesatendimento">
              <q-item-section avatar>
                <q-icon name="sticky_note_2" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label style="white-space: pre-line">{{
                  pedido.observacoesatendimento
                }}</q-item-label>
                <q-item-label caption>Observação do atendimento (só a loja vê)</q-item-label>
              </q-item-section>
            </q-item>
            <q-card-section class="q-pt-none q-gutter-xs">
              <q-badge v-if="pedido.whatsapp" color="green-7" label="WhatsApp" />
              <q-badge v-if="pedido.foradaloja" color="orange-8" label="Fora da loja" />
              <q-badge v-if="pedido.preferencial" color="deep-purple" label="Preferencial" />
            </q-card-section>
          </q-card>
          <!-- a retirada solta não tem cliente: quem ele é aparece no Veio buscar -->
          <q-card v-else-if="senha?.fila !== 'retirada'" flat bordered class="q-mb-md">
            <q-item-label header class="row items-center no-wrap">
              Cliente
              <q-space />
              <div class="row items-center no-wrap">
                <div v-if="senha">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    :disable="!!motivoCliente || sAtendimento.salvando"
                    @click="dialogCliente = true"
                  />
                  <q-tooltip>{{ motivoCliente || 'Alterar o cliente' }}</q-tooltip>
                </div>
                <div v-if="senha && pedido?.arquivos.length">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit_document"
                    :loading="abrindoPedido"
                    :disable="!!motivoPedido"
                    @click="abrirPedido"
                  />
                  <q-tooltip>{{ motivoPedido || 'Alterar pedido' }}</q-tooltip>
                </div>
              </div>
            </q-item-label>
            <q-item>
              <q-item-section avatar>
                <q-icon name="storefront" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>No balcão</q-item-label>
                <q-item-label caption>Sem o nome do cliente</q-item-label>
              </q-item-section>
            </q-item>
            <q-item v-if="pedido?.cnpj">
              <q-item-section avatar>
                <q-icon name="receipt_long" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ formataCnpjCpf(pedido.cnpj, pedido.fisica) }}</q-item-label>
                <q-item-label caption>Nota para</q-item-label>
              </q-item-section>
            </q-item>
            <q-item v-if="pedido?.observacoes">
              <q-item-section avatar>
                <q-icon name="chat" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label style="white-space: pre-line">{{ pedido.observacoes }}</q-item-label>
                <q-item-label caption>Observação do cliente</q-item-label>
              </q-item-section>
            </q-item>
            <q-item v-if="pedido?.observacoesatendimento">
              <q-item-section avatar>
                <q-icon name="sticky_note_2" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label style="white-space: pre-line">{{
                  pedido.observacoesatendimento
                }}</q-item-label>
                <q-item-label caption>Observação do atendimento (só a loja vê)</q-item-label>
              </q-item-section>
            </q-item>
          </q-card>

          <!-- um card por trabalho, dois por linha: a prévia, quantas cópias, o que fazer e a conta -->
          <div v-if="pedido?.arquivos.length" class="row q-col-gutter-md q-mb-md">
            <div
              v-for="(a, i) in pedido.arquivos"
              :key="a.codatendimentopedidoarquivo"
              class="col-12 col-sm-6"
            >
              <AtendimentoTrabalho
                :arquivo="a"
                :numero="i + 1"
                :total="pedido.arquivos.length"
                class="full-height"
              />
            </div>
          </div>
          <!-- a senha sem arquivos (o papel do totem, o WhatsApp): o pedido se monta do zero -->
          <MgEmptyState
            v-if="senha && senha.fila !== 'retirada' && !pedido?.arquivos.length"
            icon="note_add"
            class="q-mb-md"
          >
            <template v-if="pedido?.whatsapp">Os arquivos estão no WhatsApp do cliente.</template>
            <template v-else>Nenhum arquivo nesta senha.</template>
            <div class="q-mt-sm">
              <q-btn
                flat
                color="primary"
                icon="add"
                label="Montar pedido"
                :loading="abrindoPedido"
                :disable="!!motivoPedido"
                @click="abrirPedido"
              />
              <q-tooltip v-if="motivoPedido">{{ motivoPedido }}</q-tooltip>
            </div>
          </MgEmptyState>
        </div>
      </div>

      <DialogClienteBalcao
        v-model="dialogCliente"
        :codatendimentosenha="senha?.codatendimentosenha ?? null"
        :cliente="pedido"
      />
    </div>

    <div v-else-if="sAtendimento.carregandoDetalhe" class="row justify-center q-pa-xl">
      <q-spinner color="primary" size="40px" />
    </div>

    <div
      v-else-if="!codigo && sAtendimento.fila"
      class="q-pa-md"
      style="max-width: 1086px; margin: auto"
    >
      <MgEmptyState icon="confirmation_number">Ninguém esperando na fila.</MgEmptyState>
    </div>

    <!-- Na fila: a senha chamada volta de um dos dois jeitos -->
    <q-dialog v-model="dialogVolta">
      <q-card flat style="width: 600px; max-width: 90vw">
        <q-item-label header class="text-h6"
          >Voltar a senha {{ item?.senha }} para a fila</q-item-label
        >
        <q-list>
          <q-item tag="label" :disable="!!motivoNaoVeio" v-ripple>
            <q-item-section avatar>
              <q-radio v-model="volta" val="naoveio" :disable="!!motivoNaoVeio" />
            </q-item-section>
            <q-item-section>
              <q-item-label>Não veio</q-item-label>
              <q-item-label caption>
                <template v-if="motivoNaoVeio">{{ motivoNaoVeio }}.</template>
                <template v-else>
                  Chamou e o cliente não apareceu: ele pega a fila de novo, e a espera recomeça
                  agora.
                </template>
              </q-item-label>
            </q-item-section>
          </q-item>
          <q-item tag="label" v-ripple>
            <q-item-section avatar>
              <q-radio v-model="volta" val="devolver" />
            </q-item-section>
            <q-item-section v-if="adiantado">
              <q-item-label>Voltar para fora da loja</q-item-label>
              <q-item-label caption>
                O cliente ainda não chegou: o pedido volta para fora da loja e a senha do Adiantar
                deixa de existir.
              </q-item-label>
            </q-item-section>
            <q-item-section v-else>
              <q-item-label>Devolver no mesmo lugar</q-item-label>
              <q-item-label caption>
                Chamou por engano: a senha volta para o topo, com a espera que já tinha.
              </q-item-label>
            </q-item-section>
          </q-item>
        </q-list>
        <q-card-actions align="right">
          <q-btn flat color="grey-8" label="Cancelar" tabindex="-1" v-close-popup />
          <q-btn flat color="primary" label="Voltar à fila" :disable="!volta" @click="voltar" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- a retirada: o serviço pronto que o cliente veio buscar -->
    <q-dialog v-model="dialogOrigem">
      <q-card flat style="width: 600px; max-width: 90vw">
        <q-item-label header class="text-h6">
          O que a senha {{ senha?.senha }} veio buscar?
        </q-item-label>
        <q-list>
          <q-item v-for="p in prontosParaBuscar" :key="p.codatendimentosenha" tag="label" v-ripple>
            <q-item-section avatar>
              <q-radio v-model="escolhida" :val="p.codatendimentosenha" />
            </q-item-section>
            <q-item-section>
              <q-item-label>
                Senha {{ p.senha }}<template v-if="p.pedido?.nome"> · {{ p.pedido.nome }}</template>
              </q-item-label>
              <q-item-label caption>
                Pronto às {{ formataTimestamp(p.pronto, 0) }}
                <template v-if="p.pedido?.celular"
                  >· {{ formataTelefone(p.pedido.celular) }}</template
                >
              </q-item-label>
            </q-item-section>
            <q-item-section v-if="p.pedido && !p.pedido.whatsapp" side>
              {{ formataReal(p.pedido.valor) }}
            </q-item-section>
          </q-item>
        </q-list>
        <q-card-actions align="right">
          <q-btn flat color="grey-8" label="Cancelar" tabindex="-1" v-close-popup />
          <q-btn flat color="primary" label="Ligar" :disable="!escolhida" @click="ligarOrigem" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>
