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
import { useAcoesFila } from 'src/composables/useAcoesFila'
import { db } from 'boot/db'
import { atendimentoStore, situacao as situacaoDe } from 'stores/atendimento'
import { negocioStore } from 'stores/negocio'
import { produtoStore } from 'stores/produto'

// O atendimento de cópias (TASK-323/324): a fila e o detalhe são a mesma tela. Os painéis são os
// da fila do setor do PDV (à esquerda o que está nas mãos da loja e as Últimas encerradas; à
// direita quem espera e os números do dia); no meio, um atendimento por vez: a senha (com o
// pedido dela) ou o pedido que ainda não chegou, com o resumo, o cliente, o histórico e um card
// por trabalho (a prévia, o que fazer e a conta do preço). O endereço é o do atendimento
// (/atendimento/senha/…); a /fila abre o meu mais antigo ou a próxima da Fila.
// A barra do rodapé tem sempre os mesmos sete botões, cada um fazendo uma coisa, e no mesmo lugar
// o desfazer dele: Cancelar ↔ Desfazer cancelamento, Atender/Assumir/Adiantar, Não veio (volta
// com a espera contando de agora), Devolver à fila (no mesmo lugar; no adiantado, volta para
// fora da loja), Gerar negócio (o negócio cancelado libera de novo), Pronto ↔ Desfazer pronto e
// Atendida ↔ Reabrir. O que não vale agora fica desabilitado, com o motivo.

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
  if (detalhe.value?.situacao === 'atendido') return 'Já atendida: reabra antes'
  if (detalhe.value?.situacao === 'cancelado') return 'Cancelada: desfaça o cancelamento antes'
  return null
})

const motivoCancelar = computed(() => {
  if (outroSetor.value) return outroSetor.value
  if (detalhe.value?.situacao === 'atendido') return 'Já atendida: reabra antes'
  return null
})

const motivoAtender = computed(() => {
  if (outroSetor.value) return outroSetor.value
  if (grupo.value === 'eu') return 'Você já atende'
  if (grupo.value === 'prontos') return 'Já está pronta'
  if (detalhe.value?.situacao === 'atendido') return 'Já atendida'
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
const doPronto = computed(() => (item.value?.origem ? `o pronto ${item.value.origem}` : 'o pronto'))

const motivoNegocio = computed(() => {
  if (grupo.value === 'eu' || grupo.value === 'prontos') {
    if (retirada.value) return `A senha de retirada não tem negócio: gere em ${doPronto.value}`
    if (item.value.codnegocio) return `Já gerou o negócio ${formataCodigo(item.value.codnegocio)}`
    return null
  }
  return naoEMeu.value
})

const motivoPronto = computed(() => {
  if (grupo.value === 'eu') {
    return item.value.fila === 'retirada'
      ? 'A retirada não fica pronta: dê Atendida ao entregar'
      : null
  }
  return naoEMeu.value
})

// encerrar exige o negócio fechado (cobrado). A retirada passa sem negócio; a que veio pelo
// celular encerra junto o pronto, e aí vale o negócio dele.
const motivoAtendida = computed(() => {
  if (grupo.value !== 'eu' && grupo.value !== 'prontos') return naoEMeu.value
  const s = item.value
  if (retirada.value) {
    if (!s.origem || s.negociofechadoorigem) return null
    return s.codnegocioorigem
      ? `Feche o negócio ${formataCodigo(s.codnegocioorigem)} de ${doPronto.value} antes`
      : `Gere o negócio de ${doPronto.value} e feche antes`
  }
  if (s.negociofechado) return null
  return s.codnegocio
    ? `Feche o negócio ${formataCodigo(s.codnegocio)} antes: ele está aberto`
    : 'Gere o negócio e feche antes de encerrar'
})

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
        `${dados.nome} pediu nota com o ${formataCnpjCpf(dados.cnpj, dados.fisica)}, ` +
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
  await Promise.all([carregarFila(), carregarDetalhe()])
  if (!desmontado) timer = setTimeout(atualizar, INTERVALO)
})

onUnmounted(() => {
  desmontado = true
  clearTimeout(timer)
})
</script>

<template>
  <q-page>
    <div
      v-if="detalhe"
      class="q-pa-md"
      style="max-width: 1086px; margin: auto; padding-bottom: 80px"
    >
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
              <template v-if="pedido"> · {{ pedido.nome }}</template>
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
          <q-btn
            v-if="senha?.codnegocio"
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="shopping_cart"
            :to="`/negocio/${senha.codnegocio}`"
          >
            <q-tooltip>Negócio {{ formataCodigo(senha.codnegocio) }}</q-tooltip>
          </q-btn>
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
              {{ pedido ? 'pelo celular' : 'no balcão' }}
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

      <div class="row q-col-gutter-md q-mb-md">
        <!-- o cliente -->
        <div class="col-12 col-md-7">
          <q-card v-if="pedido" flat bordered class="full-height">
            <q-item-label header>Cliente</q-item-label>
            <q-item>
              <q-item-section avatar>
                <q-icon :name="pedido.whatsapp ? 'mdi-whatsapp' : 'smartphone'" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label class="text-subtitle1">{{ pedido.nome }}</q-item-label>
                <q-item-label caption>{{ formataTelefone(pedido.celular) }}</q-item-label>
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
            <q-card-section class="q-pt-none q-gutter-xs">
              <q-badge v-if="pedido.whatsapp" color="green-7" label="WhatsApp" />
              <q-badge v-if="pedido.foradaloja" color="orange-8" label="Fora da loja" />
              <q-badge v-if="pedido.preferencial" color="deep-purple" label="Preferencial" />
            </q-card-section>
          </q-card>
          <q-card v-else flat bordered class="full-height">
            <q-item-label header>Cliente</q-item-label>
            <q-item>
              <q-item-section avatar>
                <q-icon name="storefront" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>No balcão</q-item-label>
                <q-item-label caption
                  >Sem pedido pelo celular: os arquivos vêm no balcão</q-item-label
                >
              </q-item-section>
            </q-item>
          </q-card>
        </div>

        <!-- cada passo, com quem fez -->
        <div class="col-12 col-md-5">
          <q-card flat bordered class="full-height">
            <q-item-label header>Histórico</q-item-label>
            <q-list>
              <q-item v-if="pedido">
                <q-item-section avatar><q-icon name="smartphone" color="grey-6" /></q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataTimestamp(pedido.criacao, 2) }}</q-item-label>
                  <q-item-label caption>
                    {{ pedido.whatsapp ? 'Lugar guardado pelo WhatsApp' : 'Pedido pelo celular' }}
                  </q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="pedido?.chegada">
                <q-item-section avatar><q-icon name="storefront" color="grey-6" /></q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataTimestamp(pedido.chegada, 2) }}</q-item-label>
                  <q-item-label caption>Cliente chegou na loja</q-item-label>
                </q-item-section>
              </q-item>
              <template v-if="senha">
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="confirmation_number" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataTimestamp(senha.emissao, 2) }}</q-item-label>
                    <q-item-label caption>Senha {{ senha.senha }} na fila</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="senha.retorno">
                  <q-item-section avatar><q-icon name="undo" color="grey-6" /></q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataTimestamp(senha.retorno, 2) }}</q-item-label>
                    <q-item-label caption>Não veio: voltou para a fila</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="senha.chamada">
                  <q-item-section avatar><q-icon name="campaign" color="grey-6" /></q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataTimestamp(senha.chamada, 2) }}</q-item-label>
                    <q-item-label caption>
                      Chamada<template v-if="senha.usuariochamada">
                        por {{ senha.usuariochamada }}</template
                      ><template v-if="senha.pdvchamada"> ({{ senha.pdvchamada }})</template>
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="senha.pronto">
                  <q-item-section avatar>
                    <q-icon name="inventory_2" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataTimestamp(senha.pronto, 2) }}</q-item-label>
                    <q-item-label caption>
                      Pronto<template v-if="senha.usuariopronto">
                        por {{ senha.usuariopronto }}</template
                      >
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-for="r in detalhe.retiradas" :key="r.codatendimentosenha">
                  <q-item-section avatar>
                    <q-icon name="shopping_bag" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataTimestamp(r.emissao, 2) }}</q-item-label>
                    <q-item-label caption>
                      Veio buscar: senha {{ r.senha }}
                      <template v-if="r.cancelada"> (cancelada)</template>
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="senha.atendida">
                  <q-item-section avatar><q-icon name="done_all" color="grey-6" /></q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataTimestamp(senha.atendida, 2) }}</q-item-label>
                    <q-item-label caption>
                      Atendida<template v-if="senha.usuarioatendida">
                        por {{ senha.usuarioatendida }}</template
                      >
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="senha.cancelada">
                  <q-item-section avatar><q-icon name="block" color="grey-6" /></q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataTimestamp(senha.cancelada, 2) }}</q-item-label>
                    <q-item-label caption>
                      Cancelada<template v-if="senha.usuariocancelada">
                        por {{ senha.usuariocancelada }}</template
                      ><template v-else> pelo cliente</template>
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </template>
              <q-item v-else-if="pedido?.cancelado">
                <q-item-section avatar><q-icon name="block" color="grey-6" /></q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataTimestamp(pedido.cancelado, 2) }}</q-item-label>
                  <q-item-label caption>
                    Cancelado<template v-if="pedido.usuariocancelado">
                      por {{ pedido.usuariocancelado }}</template
                    ><template v-else> pelo cliente</template>
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
      </div>

      <!-- um card por trabalho: a prévia, o que fazer e a conta -->
      <template v-if="pedido">
        <AtendimentoTrabalho
          v-for="(a, i) in pedido.arquivos"
          :key="a.codatendimentopedidoarquivo"
          :arquivo="a"
          :numero="i + 1"
          :total="pedido.arquivos.length"
          class="q-mb-md"
        />
        <q-card v-if="!pedido.arquivos.length && pedido.whatsapp" flat bordered class="q-mb-md">
          <q-card-section class="text-grey-7">
            Os arquivos estão no WhatsApp do cliente.
          </q-card-section>
        </q-card>
      </template>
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

    <!-- a barra: sempre os mesmos sete lugares, cada um com a operação e, no mesmo lugar, o
    desfazer dela. O que não vale agora fica desabilitado, com o motivo ao passar o mouse -->
    <q-page-sticky v-if="detalhe" position="bottom" expand>
      <div class="full-width bg-white">
        <q-separator />
        <div class="q-px-md q-py-sm" style="max-width: 1086px; margin: auto">
          <div class="row items-center justify-end">
            <div class="row items-center justify-end">
              <!-- 1. Cancelar ↔ Desfazer cancelamento -->
              <div v-if="detalhe.situacao === 'cancelado'">
                <q-btn
                  flat
                  color="grey-8"
                  label="Desfazer cancelamento"
                  :disable="!!outroSetor || sAtendimento.salvando"
                  @click="descancelar"
                />
                <q-tooltip v-if="outroSetor">{{ outroSetor }}</q-tooltip>
              </div>
              <div v-else>
                <q-btn
                  flat
                  color="grey-8"
                  :label="grupo === 'foradaloja' ? 'Cancelar pedido' : 'Cancelar senha'"
                  :disable="!!motivoCancelar || sAtendimento.salvando"
                  @click="
                    grupo === 'foradaloja'
                      ? acoes.cancelarPedido(item.pedido)
                      : acoes.cancelarSenha(item)
                  "
                />
                <q-tooltip v-if="motivoCancelar">{{ motivoCancelar }}</q-tooltip>
              </div>

              <!-- 2. Atender / Assumir atendimento / Adiantar (desfaz: Devolver à fila) -->
              <div v-if="grupo === 'outros'">
                <q-btn
                  flat
                  color="primary"
                  label="Assumir atendimento"
                  :disable="sAtendimento.salvando"
                  @click="acoes.assumir(item)"
                />
              </div>
              <div v-else-if="grupo === 'foradaloja' || detalhe.situacao === 'aberto'">
                <q-btn
                  flat
                  color="primary"
                  label="Adiantar"
                  :disable="grupo !== 'foradaloja' || sAtendimento.salvando"
                  @click="acoes.adiantar(item.pedido)"
                />
                <q-tooltip v-if="grupo !== 'foradaloja'">{{ motivoAtender }}</q-tooltip>
              </div>
              <div v-else>
                <q-btn
                  flat
                  color="primary"
                  label="Atender"
                  :disable="!!motivoAtender || sAtendimento.salvando"
                  @click="acoes.chamar(item)"
                />
                <q-tooltip v-if="motivoAtender">{{ motivoAtender }}</q-tooltip>
              </div>

              <!-- 3. Não veio -->
              <div>
                <q-btn
                  flat
                  color="grey-8"
                  label="Não veio"
                  :disable="!!motivoNaoVeio || sAtendimento.salvando"
                  @click="acoes.devolver(item)"
                />
                <q-tooltip v-if="motivoNaoVeio">{{ motivoNaoVeio }}</q-tooltip>
              </div>

              <!-- 4. Devolver à fila (no adiantado, volta para fora da loja) -->
              <div>
                <q-btn
                  flat
                  color="grey-8"
                  label="Devolver à fila"
                  :disable="!!motivoDevolver || sAtendimento.salvando"
                  @click="acoes.desfazerChamada(item)"
                />
                <q-tooltip v-if="motivoDevolver">{{ motivoDevolver }}</q-tooltip>
                <q-tooltip v-else-if="adiantado">O pedido volta para fora da loja</q-tooltip>
              </div>

              <!-- 5. Gerar negócio (o negócio cancelado libera de novo) -->
              <div>
                <q-btn
                  flat
                  color="grey-8"
                  label="Gerar negócio"
                  :loading="gerando === item?.codatendimentosenha"
                  :disable="!!motivoNegocio || sAtendimento.salvando"
                  @click="gerarNegocio(item)"
                />
                <q-tooltip v-if="motivoNegocio">{{ motivoNegocio }}</q-tooltip>
              </div>

              <!-- 6. Pronto ↔ Desfazer pronto -->
              <div v-if="grupo === 'prontos'">
                <q-btn
                  flat
                  color="grey-8"
                  label="Desfazer pronto"
                  :disable="sAtendimento.salvando"
                  @click="acoes.desfazerPronto(item)"
                />
              </div>
              <div v-else>
                <q-btn
                  flat
                  color="grey-8"
                  label="Pronto"
                  :disable="!!motivoPronto || sAtendimento.salvando"
                  @click="acoes.aprontar(item)"
                />
                <q-tooltip v-if="motivoPronto">{{ motivoPronto }}</q-tooltip>
              </div>

              <!-- 7. Atendida ↔ Reabrir -->
              <div v-if="detalhe.situacao === 'atendido'">
                <q-btn
                  flat
                  color="primary"
                  label="Reabrir"
                  :disable="!!motivoReabrir || sAtendimento.salvando"
                  @click="reabrir"
                />
                <q-tooltip v-if="motivoReabrir">{{ motivoReabrir }}</q-tooltip>
              </div>
              <div v-else>
                <q-btn
                  flat
                  color="primary"
                  label="Atendida"
                  :disable="!!motivoAtendida || sAtendimento.salvando"
                  @click="acoes.atender(item)"
                />
                <q-tooltip v-if="motivoAtendida">{{ motivoAtendida }}</q-tooltip>
              </div>
            </div>
          </div>
        </div>
      </div>
    </q-page-sticky>
  </q-page>
</template>
