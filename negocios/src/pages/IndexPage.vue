<script setup>
import { formataNumero } from '@components/formatters'
import { ref, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { negocioStore } from 'stores/negocio'
import { produtoStore } from 'stores/produto'
import { atendimentoStore } from 'stores/atendimento'
import { sincronizacaoStore } from 'stores/sincronizacao'
import { useAuthStore } from '@components/auth/authStore'
import { useAuth } from '@components/auth/useAuth'
import { pagarMeStore } from '@components/stores/pagarMeStore'
import { saurusStore } from '@components/stores/saurusStore'
import { pixStore } from '@components/stores/pixStore'
import { cobrancaStore } from '@components/stores/cobrancaStore'
import ListagemProdutos from 'components/offline/ListagemProdutos.vue'
import ListagemItensVale from 'components/offline/ListagemItensVale.vue'
import ListagemContraVale from 'components/offline/ListagemContraVale.vue'
import InputBarras from 'components/offline/InputBarras.vue'
import ListagemTitulos from 'components/offline/ListagemTitulos.vue'
import ListagemNotas from 'components/offline/ListagemNotas.vue'
import ListagemAnexos from 'components/offline/ListagemAnexos.vue'
import ListagemRequisicoes from 'components/offline/ListagemRequisicoes.vue'
import CardEntrega from 'components/offline/CardEntrega.vue'
import { api } from 'src/services/api'
import { abrirPdf } from '@components/abrirPdf'
import { Dialog, Notify, debounce } from 'quasar'
import { db } from 'boot/db'
import emitter from '../utils/emitter.js'
import MgEmptyState from '@components/MgEmptyState.vue'

import { notifyError } from '@components/notify'
const route = useRoute()
const router = useRouter()
const sNegocio = negocioStore()
const sProduto = produtoStore()
const sAtendimento = atendimentoStore()
// a Consulta de Preços só monta o orçamento: não recebe nem fecha, e só cancela o dela (TASK-400)
const sSinc = sincronizacaoStore()
const sAuth = useAuthStore()
const { estaAutenticado, expiresAt } = useAuth()
const sPagarMe = pagarMeStore()
const sSaurus = saurusStore()
const sPix = pixStore()
const sCobranca = cobrancaStore()
const listagemNotasRef = ref(null)
const listagemAnexosRef = ref(null)
const dialogOrcamentoSelecionar = ref(false)
const dialogOrcamento = ref(false)
const iFrameOrcamentoRef = ref(null)
const dialogOrcamentoTermica = ref(false)
const iFrameOrcamentoTermicaRef = ref(null)
// o F3 espera o servidor consultar e cancelar no banco as cobranças em aberto (TASK-306)
const dialogFechando = ref(false)

const hotkeys = (event) => {
  // o cursor ja descansa no campo Barras (useCursorNoLeitor, TASK-244)
  // atalho só vale tecla de teclado, cujo code é o da própria tecla: o leitor do PDA manda
  // key 'F8' com code 'F12' a cada leitura, e abria o Receber (TASK-273)
  if (event.code !== event.key) {
    return
  }
  switch (event.key) {
    case 'F1': // Pesquisa
      event.preventDefault()
      if (sNegocio.podeEditar) {
        sProduto.dialogPesquisa = true
      }
      break

    case 'F2': // Novo
      event.preventDefault()
      vazioOuCriar()
      break

    case 'F3': // Fechar
      event.preventDefault()
      fechar()
      break

    case 'F4': // Comanda
      event.preventDefault()
      comanda()
      break

    // Receber: F8 é a oficial; F6/F7/F9 fazem o mesmo para não quebrar o hábito antigo
    case 'F6':
    case 'F7':
    case 'F8':
    case 'F9':
      event.preventDefault()
      receber()
      break

    case 'F10': // Pessoa (com loja destino a pessoa é a filial dela, TASK-55)
      event.preventDefault()
      if (!sNegocio.negocio?.codestoquelocaldestino) {
        emitter.emit('informarPessoa')
      }
      break

    default:
      break
  }
}

const vazioOuCriar = async () => {
  await fecharDialogs()
  const neg = await sNegocio.carregarPrimeiroVazioOuCriar()
  if (!neg) {
    return false
  }
  try {
    let audio = new Audio('/novo.mp3')
    audio.play()
  } catch (error) {
    console.log(error)
  }
  router.push('/offline/' + neg.uuid)
}

const duplicar = async () => {
  await fecharDialogs()
  Dialog.create({
    title: 'Duplicar',
    message: 'Tem certeza que deseja duplicar esse negócio?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'OK', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      // o atendimento ligado ao original passa a ter a cópia também (TASK-331); o card guardado
      // antes da TASK-343 tem o código da senha, que é o mesmo do atendimento
      const original = sNegocio.negocio.codnegocio
      const senhas = (sNegocio.negocio.AtendimentoS || []).map(
        (a) => a.codatendimento ?? a.codatendimentosenha,
      )
      await sNegocio.duplicar()
      router.push('/offline/' + sNegocio.negocio.uuid)
      let audio = new Audio('/novo.mp3')
      audio.play()
      if (original && senhas.length) await ligarSenhasDaCopia(original, senhas)
    } catch (error) {
      console.log(error)
    }
  })
}

// a cópia precisa ir ao servidor antes, para ter o código. Sem conexão, ela fica sem a senha: o
// card do atendimento não mostra a ligação que não existe
const ligarSenhasDaCopia = async (original, senhas) => {
  const uuid = sNegocio.negocio.uuid
  const aplicar = async (cards) => {
    if (sNegocio.negocio?.uuid === uuid) sNegocio.negocio.AtendimentoS = cards
    await db.negocio.update(uuid, { AtendimentoS: cards })
  }
  try {
    if (!sNegocio.negocio.codnegocio) await sNegocio.sincronizar(uuid)
    const codnegocio =
      sNegocio.negocio?.uuid === uuid
        ? sNegocio.negocio.codnegocio
        : (await db.negocio.get(uuid))?.codnegocio
    if (!codnegocio) throw new Error('Sem conexão com o servidor.')
    let cards = []
    for (const codatendimento of senhas) {
      cards = await sAtendimento.ligarNegocio(codatendimento, codnegocio, original)
    }
    await aplicar(cards)
  } catch (e) {
    await aplicar([])
    notifyError(e, 'A cópia não ficou ligada à senha do atendimento.', {
      actions: [{ icon: 'close', color: 'white' }],
    })
  }
}

const carregareOuCriarNegocio = async () => {
  const uuid = route.params.uuid
  if (uuid) {
    const ret = await sNegocio.carregarPeloUuid(uuid)
    if (ret != undefined) {
      return
    }
  }
  const codnegocio = route.params.codnegocio
  if (codnegocio) {
    const ret = await sNegocio.carregarPeloCodnegocio(parseInt(codnegocio))
    if (ret != undefined) {
      router.push('/offline/' + sNegocio.negocio.uuid)
      return
    }
  }
  // sem usuario (ou com a sessao vencida) nao abre negocio sozinho: manda-lo pro servidor
  // abriria o login. F2/Novo continuam abrindo, inclusive sem login e sem rede (TASK-197)
  const sessaoVencida = expiresAt.value && new Date(expiresAt.value) < new Date()
  if (!estaAutenticado.value || sessaoVencida) {
    return
  }
  vazioOuCriar()
}

const fecharDialogs = async () => {
  sCobranca.fechar()
  sNegocio.dialog.valores = false
  sNegocio.dialog.vale = false
  sAuth.janelaLogin = false
  sPagarMe.dialog.detalhesPedido = false
  sSaurus.dialog.detalhesPedido = false
  sPix.dialog.detalhesPixCob = false
  dialogOrcamentoSelecionar.value = false
  dialogOrcamento.value = false
  dialogOrcamentoTermica.value = false
}

const abrirDocumentoSeFechado = async () => {
  if (sNegocio.negocio.codnegociostatus == 2) {
    let audio = new Audio('/registradora.mp3')
    audio.play()
    romaneioOuNota()
  }
}

var fechando = false
const fechar = debounce(async () => {
  if (fechando) {
    Notify.create({
      type: 'negative',
      message: 'Duplo fechamento detectado, abortando!',
      timeout: 3000, // 3 segundos
      actions: [{ icon: 'close', color: 'white' }],
    })
    return
  }
  if (!sNegocio.exigirPdv()) return
  fechando = true
  try {
    if (!sNegocio.podeEditar) {
      if (sNegocio.negocio.codnegociostatus == 1) {
        Notify.create({
          type: 'negative',
          message: 'Você não pode fechar um negócio de outro dispositivo ou perfil!',
          timeout: 3000, // 3 segundos
          actions: [{ icon: 'close', color: 'white' }],
        })
      }
      return
    }
    await fecharDialogs()
    dialogFechando.value = true
    await sNegocio.fechar()
    dialogFechando.value = false
    abrirDocumentoSeFechado()
    emitter.emit('negocioAlterado')
  } catch (error) {
    console.log(error)
  } finally {
    // finally: sem ele o `return` do negocio nao editavel deixava a flag presa e todo
    // F3 seguinte caia em "Duplo fechamento detectado"
    fechando = false
    dialogFechando.value = false
  }
}, 300)

const cancelar = async () => {
  if (sNegocio.negocio.codnegociostatus != 1 && sNegocio.negocio.codnegociostatus != 2) {
    return
  }
  Dialog.create({
    title: 'Justificativa de Cancelamento',
    message:
      'Descreva o motivo do cancelamento desse negócio. Precisa conter no mínimo 15 caracteres!',
    prompt: {
      model: '',
      isValid: (val) => val.length > 14,
      outlined: true,
      type: 'text', // optional
      placeholder: 'Justificativa de Cancelamento...',
      persistent: true,
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'OK', color: 'primary', flat: true },
  }).onOk(async (justificativa) => {
    await sNegocio.cancelar(justificativa)
    emitter.emit('negocioAlterado')
  })
}

// venda fechada ou cancelada reaberta pelo gerente (TASK-30): só reabre; o F3 fecha de novo
// com a mesma data, caixa e PDV. O motivo vai para a auditoria (TASK-209)
const reabrir = () => {
  Dialog.create({
    title: 'Justificativa da Reabertura',
    message:
      'Descreva o motivo da reabertura, com no mínimo 15 caracteres. O F3 fecha de novo com a mesma data, caixa e dispositivo.',
    prompt: {
      model: '',
      isValid: (val) => val.trim().length > 14,
      outlined: true,
      type: 'text',
      placeholder: 'Justificativa da Reabertura...',
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Reabrir', color: 'primary', flat: true },
  }).onOk(async (justificativa) => {
    await sNegocio.reabrir(justificativa)
    emitter.emit('negocioAlterado')
  })
}

const receber = async () => {
  if (!sNegocio.podeEditar || !sNegocio.exigirPdv()) {
    return
  }
  if (!sNegocio.negocio.financeiro) {
    Notify.create({
      type: 'negative',
      message: 'Esta natureza de operação não tem financeiro!',
      timeout: 3000, // 3 segundos
      actions: [{ icon: 'close', color: 'white' }],
    })
    return
  }
  await fecharDialogs()
  sNegocio.abrirReceber()
}

// "Vale A", "Vale B"... na ordem em que foram lançados
const letraVale = (indice) => String.fromCharCode(65 + indice)

const checarImpressora = () => {
  if (!sNegocio.padrao.codimpressora) {
    Notify.create({
      type: 'negative',
      message: 'Nenhuma impressora térmica selecionada!',
      timeout: 3000,
      actions: [{ icon: 'close', color: 'white' }],
    })
    return false
  }
  return true
}

const imprimirRomaneio = async () => {
  if (!checarImpressora()) return
  await api.post(
    '/v1/pdv/negocio/' + sNegocio.negocio.codnegocio + '/romaneio/' + sNegocio.padrao.codimpressora,
  )
  Notify.create({
    type: 'positive',
    message: 'Impressão Solicitada!',
    timeout: 1000,
    actions: [{ icon: 'close', color: 'white' }],
  })
}

const imprimirComanda = async () => {
  if (!checarImpressora()) return
  await api.post(
    '/v1/pdv/negocio/' + sNegocio.negocio.codnegocio + '/comanda/' + sNegocio.padrao.codimpressora,
  )
  Notify.create({
    type: 'positive',
    message: 'Impressão Solicitada!',
    timeout: 1000,
    actions: [{ icon: 'close', color: 'white' }],
  })
}

const romaneio = async () => {
  fecharDialogs()
  await abrirPdf(
    api,
    `/v1/pdv/negocio/${sNegocio.negocio.codnegocio}/romaneio`,
    {},
    { title: 'Romaneio', size: 'cupom', onImprimir: imprimirRomaneio },
  )
}

const selecionarOrcamento = (tipo) => {
  fecharDialogs()
  if (tipo === 'papela4') {
    dialogOrcamento.value = true
  } else {
    dialogOrcamentoTermica.value = true
  }
}

const comanda = async () => {
  if (!sNegocio.negocio.sincronizado) {
    Notify.create({
      type: 'negative',
      message: 'Impossível imprimir comanda de um negócio não sincronizado!',
      timeout: 3000,
      actions: [{ icon: 'close', color: 'white' }],
    })
    return
  }
  // a comanda só com vale compras também vale (TASK-400)
  if (sNegocio.itensAtivos.length == 0 && sNegocio.valesAtivos.length == 0) {
    Notify.create({
      type: 'negative',
      message: 'Nenhum item!',
      timeout: 3000,
      actions: [{ icon: 'close', color: 'white' }],
    })
    return
  }
  fecharDialogs()
  imprimirComanda()
  await abrirPdf(
    api,
    `/v1/pdv/negocio/${sNegocio.negocio.codnegocio}/comanda`,
    {},
    { title: 'Comanda', size: 'cupom', onImprimir: imprimirComanda },
  )
}

const imprimirAbrirRomaneio = async () => {
  await imprimirRomaneio()
  await romaneio()
}

const imprimirOrcamento = () => {
  iFrameOrcamentoRef.value.contentWindow.print()
}

const imprimirOrcamentoTermica = () => {
  iFrameOrcamentoTermicaRef.value.contentWindow.print()
}

const novaNota = async (modelo) => {
  let nota = null
  nota = await listagemNotasRef.value.nova(modelo)
  if (nota) {
    await listagemNotasRef.value.enviar(nota)
  }
}

// Servico nao vai na NFC-e (TASK-292): negocio so' de servico fecha imprimindo o romaneio,
// mesmo pago no cartao/PIX. A marca vem do catalogo do PDV
const soServico = async () => {
  const ativos = sNegocio.negocio.itens.filter((i) => i.inativo === null)
  if (ativos.length === 0) {
    return false
  }
  for (const item of ativos) {
    const produto = await db.produto.get(parseInt(item.codprodutobarra))
    if (!produto?.servico) {
      return false
    }
  }
  return true
}

const romaneioOuNotaVenda = async () => {
  // o cancelado (riscado na fechada) não conta
  const integracao = sNegocio.pagamentosAtivos.filter((p) => p.integracao).length
  const tiposEmitir = [
    //1, //Dinheiro
    //2, //Cheque
    3, //Cartão de Crédito
    4, //Cartão de Débito
    //05=Crédito Loja
    //10=Vale Alimentação
    //11=Vale Refeição
    //12=Vale Presente
    //13=Vale Combustível
    15, //Boleto Bancário
    // 16, //Depósito Bancário
    17, //Pagamento Instantâneo (PIX)
    //18=Transferência bancária, Carteira Digital
    //19=Programa de fidelidade, Cashback, Crédito Virtual
    //90= Sem pagamento
    //99=Outros
  ]
  const emitir = sNegocio.pagamentosAtivos.filter((p) => tiposEmitir.includes(p.meio)).length
  // boleto a prazo também emite
  const boleto = sNegocio.parcelasAtivas.filter((np) => np.condicao == 'B').length
  // se foi pago por integracao ou por meio eletronico, emite; NF-e ou NFC-e
  // quem escolhe e' o backend, pelo cadastro do cliente
  if ((integracao > 0 || emitir > 0 || boleto > 0) && !(await soServico())) {
    novaNota()
    return
  }
  imprimirAbrirRomaneio()
}

const romaneioOuNota = async () => {
  // se nao estiver fechado cai fora
  if (sNegocio.negocio.codnegociostatus != 2) {
    return
  }

  // busca natureza
  const nat = await db.naturezaOperacao.get(sNegocio.negocio.codnaturezaoperacao)

  if (nat.venda) {
    // se for venda decide em outra funcao
    romaneioOuNotaVenda()
    return
  } else if (nat.transferencia) {
    // se for transferencia já emite a nf
    novaNota(55)
    return
  }

  // senao romaneio
  imprimirAbrirRomaneio()
}

// saldo zerou → fecha a venda; ainda falta → o painel de totais pisca o que falta
const pagamentoAdicionado = () => {
  if (!sNegocio.podeEditar) {
    return
  }
  if (sNegocio.valorapagar > 0) {
    return
  }
  // sem login a venda fica recebida e guardada no aparelho; quem pede para entrar é o F3
  if (!sAuth.logado) {
    Notify.create({
      type: 'warning',
      message: 'Venda recebida e guardada neste aparelho. Ela é fechada quando você entrar.',
      timeout: 5000,
      actions: [{ icon: 'close', color: 'white' }],
    })
    return
  }
  fechar()
}

onMounted(() => {
  carregareOuCriarNegocio()
  document.addEventListener('keydown', hotkeys)
  emitter.on('pagamentoAdicionado', pagamentoAdicionado)
})

onUnmounted(() => {
  document.removeEventListener('keydown', hotkeys)
  emitter.off('pagamentoAdicionado', pagamentoAdicionado)
})
</script>

<template>
  <q-page v-if="sNegocio.negocio">
    <div class="q-pa-md q-col-gutter-md">
      <q-item-label header v-if="sSinc.vende && sNegocio.negocio.codnegociostatus == 2">
        Notas, Títulos e Documentos anexos
        <q-btn
          flat
          color="primary"
          @click="listagemNotasRef.nova(65)"
          icon="mdi-script-text-outline"
          size="md"
          dense
        >
          <q-tooltip class="bg-accent">Nova NFCe (Cupom)</q-tooltip>
        </q-btn>
        <q-btn
          flat
          color="primary"
          @click="listagemNotasRef.nova(55)"
          icon="mdi-file-document-outline"
          size="md"
          dense
        >
          <q-tooltip class="bg-accent">Nova NFe (Nota Fiscal)</q-tooltip>
        </q-btn>
        <q-btn
          flat
          color="primary"
          @click="listagemNotasRef.novaNfse()"
          icon="mdi-file-certificate-outline"
          size="md"
          dense
        >
          <q-tooltip class="bg-accent">Nova NFS-e (Nota de Serviço)</q-tooltip>
        </q-btn>
        <q-btn flat color="primary" icon="mdi-paperclip" size="md" dense>
          <q-tooltip class="bg-accent">Anexar</q-tooltip>
          <q-menu auto-close>
            <q-list>
              <q-item clickable @click="listagemAnexosRef.anexar('confissao')">
                <q-item-section avatar>
                  <q-icon name="mdi-file-sign" color="primary" />
                </q-item-section>
                <q-item-section>Confissão</q-item-section>
              </q-item>
              <q-item clickable @click="listagemAnexosRef.anexar('pdf')">
                <q-item-section avatar>
                  <q-icon name="mdi-file-pdf-box" color="primary" />
                </q-item-section>
                <q-item-section>PDF</q-item-section>
              </q-item>
              <q-item clickable @click="listagemAnexosRef.anexar('imagem')">
                <q-item-section avatar>
                  <q-icon name="image" color="primary" />
                </q-item-section>
                <q-item-section>Imagem</q-item-section>
              </q-item>
            </q-list>
          </q-menu>
        </q-btn>
      </q-item-label>
      <input-barras v-if="sNegocio.podeEditar" />
      <!-- Notas, titulos, vales e anexos: todos no tamanho do card de produto.
           Vale aparece tambem com o negocio aberto; o botao de adicionar fica
           no input de barras (BotaoValeCompras). -->
      <div
        class="row q-col-gutter-md q-px-md"
        v-if="
          sNegocio.negocio.codnegociostatus == 2 ||
          sNegocio.negocio.codnegociostatus == 3 ||
          sNegocio.valesAtivos.length > 0
        "
      >
        <template
          v-if="sNegocio.negocio.codnegociostatus == 2 || sNegocio.negocio.codnegociostatus == 3"
        >
          <listagem-notas ref="listagemNotasRef" />
          <listagem-titulos />
          <listagem-requisicoes />
          <card-entrega />
        </template>
        <listagem-itens-vale
          v-for="(vale, indice) in sNegocio.valesAtivos"
          :key="vale.uuid"
          :vale="vale"
          :letra="letraVale(indice)"
        />
        <template v-if="sNegocio.negocio.codnegociostatus == 2">
          <listagem-contra-vale
            v-for="pagamento in sNegocio.pagamentosAtivos.filter((p) => p.valenumero)"
            :key="pagamento.uuid"
            :pagamento="pagamento"
          />
        </template>
        <listagem-anexos
          ref="listagemAnexosRef"
          v-if="sNegocio.negocio.codnegociostatus == 2 || sNegocio.negocio.codnegociostatus == 3"
        />
      </div>

      <listagem-produtos />
    </div>

    <div style="padding-bottom: 75px"></div>

    <!-- FECHANDO (F3) -->
    <q-dialog v-model="dialogFechando">
      <q-card flat style="width: 400px; max-width: 90vw">
        <q-item-label header class="text-h6">Aguarde, finalizando…</q-item-label>
        <q-card-section class="flex flex-center q-pt-none">
          <q-spinner-dots color="primary" size="40px" />
        </q-card-section>
      </q-card>
    </q-dialog>

    <!-- ORCAMENTO SELECIONAR -->
    <q-dialog v-model="dialogOrcamentoSelecionar">
      <q-card>
        <q-item-label header class="text-h6">Selecione uma opção</q-item-label>
        <q-separator inset />
        <q-card-section>
          <p>Selecione o tipo de impressão para o orçamento.</p>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="center">
          <q-btn color="primary" flat label="Papel A4" @click="selecionarOrcamento('papela4')" />
          <q-btn color="primary" flat label="Térmica" @click="selecionarOrcamento('termica')" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- ORCAMENTO -->
    <q-dialog v-model="dialogOrcamento" full-height full-width>
      <q-card class="full-height column">
        <q-card-section class="col column no-wrap q-pa-sm">
          <iframe
            ref="iFrameOrcamentoRef"
            class="col no-border"
            :src="'/offline/' + sNegocio.negocio.uuid + '/orcamento'"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn color="primary" flat label="Imprimir" @click="imprimirOrcamento()" />
          <q-btn color="primary" flat label="Fechar" v-close-popup />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- ORCAMENTO TERMICA -->
    <q-dialog v-model="dialogOrcamentoTermica" full-height>
      <q-card class="full-height column" style="width: 500px">
        <q-card-section class="col column no-wrap q-pa-sm">
          <iframe
            ref="iFrameOrcamentoTermicaRef"
            class="col no-border"
            :src="'/offline/' + sNegocio.negocio.uuid + '/orcamento-termica'"
          ></iframe>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn color="primary" flat label="Imprimir" @click="imprimirOrcamentoTermica()" />
          <q-btn color="primary" flat label="Fechar" v-close-popup />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- VERIFICAR DUPLICADOS -->
    <q-dialog v-model="sNegocio.dialogVerificarDuplicados">
      <q-card class="column no-wrap" style="width: 500px; max-width: 90vw">
        <q-item-label header class="text-h6 row items-center no-wrap">
          Produtos duplicados
          <q-space />
          <q-btn icon="close" flat round dense color="grey-7" v-close-popup />
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div v-if="sNegocio.gruposDuplicadosPorBarras.length === 0" class="text-grey-7">
            Nenhum produto duplicado na lista.
          </div>
          <q-list separator v-else>
            <q-item
              v-for="grupo in sNegocio.gruposDuplicadosPorBarras"
              :key="grupo.barras"
              class="q-py-sm"
            >
              <q-item-section>
                <q-item-label class="text-weight-medium">
                  {{ grupo.itens[0].produto }}
                </q-item-label>
                <q-item-label caption>
                  Barras: {{ grupo.barras }} — {{ grupo.itens.length }} slots
                </q-item-label>
                <q-list dense class="q-mt-xs">
                  <q-item v-for="it in grupo.itens" :key="it.uuid" class="q-px-none">
                    <q-item-section>
                      <q-item-label caption>
                        Qtd: {{ it.quantidade }} ×
                        {{ formataNumero(it.valorunitario) }}
                        <span v-if="it.percentualdesconto">
                          (desc {{ it.percentualdesconto }}%)
                        </span>
                        — {{ it.criacao }}
                      </q-item-label>
                    </q-item-section>
                  </q-item>
                </q-list>
                <div v-if="!grupo.podeJuntar" class="text-negative text-caption q-mt-xs">
                  Divergente em: {{ grupo.camposDivergentes.join(', ') }} — ajuste manualmente.
                </div>
              </q-item-section>
              <q-item-section side top>
                <q-btn
                  color="primary"
                  icon="join_inner"
                  label="Juntar"
                  :disable="!grupo.podeJuntar || !sNegocio.podeEditar"
                  @click="sNegocio.juntarItensPorBarras(grupo.barras)"
                />
              </q-item-section>
            </q-item>
          </q-list>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Fechar" color="primary" v-close-popup />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <q-page-scroller position="bottom-left" :scroll-offset="150" :offset="[18, 18]">
      <q-btn fab icon="keyboard_arrow_up" color="secondary" />
    </q-page-scroller>

    <q-page-sticky position="bottom-right" :offset="[18, 18]" v-if="sNegocio.negocio">
      <div class="q-gutter-sm">
        <!-- DUPLICAR -->
        <q-btn
          fab
          icon="content_copy"
          color="secondary"
          @click="duplicar()"
          v-if="sNegocio.itensAtivos.length > 0"
        >
          <q-tooltip class="bg-accent">Duplicar</q-tooltip>
        </q-btn>

        <q-fab
          color="accent"
          icon="print"
          direction="up"
          v-if="
            sNegocio.itensAtivos.length > 0 ||
            (sNegocio.valesAtivos.length > 0 &&
              sNegocio.negocio.sincronizado &&
              sNegocio.negocio.codnegociostatus == 1)
          "
        >
          <!-- COMANDA -->
          <q-fab-action
            external-label
            label-class="bg-accent"
            label="Comanda (F4)"
            label-position="left"
            icon="receipt"
            color="accent"
            @click="comanda()"
            v-if="sNegocio.negocio.sincronizado > 0 && sNegocio.negocio.codnegociostatus == 1"
          />

          <!-- ROMANEIO -->
          <q-fab-action
            external-label
            label-class="bg-accent"
            label="Romaneio"
            label-position="left"
            icon="print"
            color="accent"
            @click="romaneio()"
            v-if="sNegocio.negocio.codnegociostatus == 2"
          />

          <!-- ORCAMENTO -->
          <q-fab-action
            external-label
            label-class="bg-accent"
            label="Orçamento"
            label-position="left"
            icon="mdi-clipboard-edit-outline"
            color="accent"
            @click="dialogOrcamentoSelecionar = true"
            v-if="sNegocio.itensAtivos.length > 0 && sNegocio.negocio.codnegociostatus != 3"
          />
        </q-fab>

        <!-- REQUISITAR DE OUTRA LOJA (TASK-55): a venda fechada vira requisição -->
        <q-btn
          fab
          icon="move_down"
          color="brown"
          :to="`/requisicao/nova?codnegocio=${sNegocio.negocio.codnegocio}`"
          v-if="
            sSinc.vende && sNegocio.negocio.codnegociostatus == 2 && sNegocio.negocio.codnegocio
          "
        >
          <q-tooltip class="bg-accent">Requisitar de outra loja</q-tooltip>
        </q-btn>

        <!-- FECHAR -->
        <q-btn
          fab
          icon="send"
          color="primary"
          @click="fechar()"
          v-if="sSinc.vende && sNegocio.itensAtivos.length > 0 && sNegocio.podeEditar"
        >
          <q-tooltip class="bg-accent">Fechar (F3)</q-tooltip>
        </q-btn>

        <!-- REABRIR -->
        <q-btn
          fab
          icon="lock_open"
          color="secondary"
          @click="reabrir()"
          v-if="sSinc.vende && sNegocio.podeReabrir"
        >
          <q-tooltip class="bg-accent">Reabrir Negócio</q-tooltip>
        </q-btn>

        <!-- CANCELAR -->
        <q-btn fab icon="delete" color="negative" @click="cancelar()" v-if="sNegocio.podeCancelar">
          <q-tooltip class="bg-accent">
            {{ sSinc.vende ? 'Cancelar Negócio' : 'Cancelar Orçamento' }}
          </q-tooltip>
        </q-btn>

        <q-btn
          fab
          icon="assignment_returned"
          color="warning"
          :to="route.params.uuid + '/devolucao/'"
          :itensDevolucao="sNegocio.negocio"
          :disable="sNegocio.negocio.codpessoa == 1"
          v-if="
            sSinc.vende &&
            sNegocio.itensAtivos.length > 0 &&
            sNegocio.negocio.codnegociostatus == 2 &&
            sNegocio.negocio.venda
          "
        >
          <q-tooltip class="bg-accent">
            {{
              sNegocio.negocio.codpessoa == 1
                ? 'Informe o cliente para fazer a devolução'
                : 'Devolução'
            }}
          </q-tooltip>
        </q-btn>
      </div>
    </q-page-sticky>
  </q-page>
  <q-page v-else class="q-pa-md">
    <MgEmptyState icon="point_of_sale">
      Aperte F2 ou clique em Novo para começar {{ sSinc.vende ? 'uma venda' : 'um orçamento' }}
    </MgEmptyState>
  </q-page>
</template>
