<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { useNotaFiscalStore } from '../stores/notaFiscalStore'
import {
  getStatusLabel,
  getStatusColor,
  getStatusIcon,
  getModeloLabel,
  getPagamentoIcon,
  getPagamentoColor,
  getFreteLabel,
} from '../constants/notaFiscal'
import {
  formataCnpjCpf,
  formataTimestamp,
  formataData,
  formataNumero,
  formataNumeroNota,
  formataChave,
  formataProtocolo,
  formataCodigo,
} from '@components/formatters'
import NotaFiscalItemCard from '../components/NotaFiscalItemCard.vue'
import NotaFiscalPagamentoDialog from '../components/dialogs/NotaFiscalPagamentoDialog.vue'
import NotaFiscalDuplicataDialog from '../components/dialogs/NotaFiscalDuplicataDialog.vue'
import NotaFiscalReferenciadaDialog from '../components/dialogs/NotaFiscalReferenciadaDialog.vue'
import NotaFiscalCartaCorrecaoDialog from '../components/dialogs/NotaFiscalCartaCorrecaoDialog.vue'
import NotaFiscalItemDialog from 'src/components/dialogs/NotaFiscalItemDialog.vue'
import MgNotaFiscalAcoes from '@components/MgNotaFiscalAcoes.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import { abrirXml } from '@components/abrirXml'
import api from '../services/api'
import { useAuth } from '../composables/useAuth'

const { temPermissao } = useAuth()

const router = useRouter()
const route = useRoute()
const $q = useQuasar()
const notaFiscalStore = useNotaFiscalStore()

// Computed
const nota = computed(() => notaFiscalStore.currentNota)
const itens = computed(() => {
  const itensData = notaFiscalStore.itens
  // Ordena por ordem e depois por codnotafiscalprodutobarra
  return [...itensData].sort((a, b) => {
    // Primeiro compara por ordem
    if (a.ordem !== b.ordem) {
      return (a.ordem || 0) - (b.ordem || 0)
    }
    // Se ordem for igual, compara por codnotafiscalprodutobarra
    return (a.codnotafiscalprodutobarra || 0) - (b.codnotafiscalprodutobarra || 0)
  })
})
const pagamentos = computed(() => {
  const pagamentosData = notaFiscalStore.pagamentos
  // Ordena por codnotafiscalformapagamento
  return [...pagamentosData].sort((a, b) => {
    return (a.codnotafiscalpagamento || 0) - (b.codnotafiscalpagamento || 0)
  })
})
const duplicatas = computed(() => {
  const duplicatasData = notaFiscalStore.duplicatas
  // Ordena por vencimento e depois por codnotafiscalduplicatas
  return [...duplicatasData].sort((a, b) => {
    // Primeiro compara por vencimento
    const vencimentoA = a.vencimento ? new Date(a.vencimento).getTime() : 0
    const vencimentoB = b.vencimento ? new Date(b.vencimento).getTime() : 0
    if (vencimentoA !== vencimentoB) {
      return vencimentoA - vencimentoB
    }
    // Se vencimento for igual, compara por codnotafiscalduplicatas
    return (a.codnotafiscalduplicatas || 0) - (b.codnotafiscalduplicatas || 0)
  })
})
const referenciadas = computed(() => {
  const referenciadasData = notaFiscalStore.referenciadas
  // Ordena por nfechave
  return [...referenciadasData].sort((a, b) => {
    const chaveA = a.nfechave || ''
    const chaveB = b.nfechave || ''
    return chaveA.localeCompare(chaveB)
  })
})
const cartasCorrecao = computed(() => {
  const cartas = notaFiscalStore.cartasCorrecao || []
  // Ordena por sequência decrescente (maior primeiro)
  return [...cartas].sort((a, b) => (b.sequencia || 0) - (a.sequencia || 0))
})

// Computa a maior sequência das cartas de correção
const maiorSequenciaCartaCorrecao = computed(() => {
  if (cartasCorrecao.value.length === 0) return 0
  return Math.max(...cartasCorrecao.value.map((c) => c.sequencia || 0))
})

// URL base para negócios
const negociosUrl = process.env.NEGOCIOS_URL

const pessoasUrl = process.env.PESSOAS_URL

// Lista de negócios únicos vinculados à nota
const negociosVinculados = computed(() => {
  const itensData = notaFiscalStore.itens || []
  const negociosMap = new Map()

  itensData.forEach((item) => {
    if (item.codnegocio && !negociosMap.has(item.codnegocio)) {
      negociosMap.set(item.codnegocio, item.codnegocio)
    }
  })

  return Array.from(negociosMap.values()).sort((a, b) => a - b)
})

// Gera URL do negócio
const getNegocioUrl = (codnegocio) => {
  return `${negociosUrl}/negocio/${codnegocio}`
}

const loadingNota = computed(() => notaFiscalStore.loading.nota)

// Paginação client-side dos itens: uma linha de cards por página, no máximo 4 por linha
const itensPorPagina = computed(() => {
  if ($q.screen.xs) return 1 // celular: 1 por linha
  if ($q.screen.sm) return 3 // tablet: 3 por linha
  return 4 // computador: 4 por linha
})
const paginaAtualItens = computed({
  get: () => notaFiscalStore.paginaAtualItens,
  set: (val) => {
    notaFiscalStore.paginaAtualItens = val
  },
})

const totalPaginasItens = computed(() => Math.ceil(itens.value.length / itensPorPagina.value))

const itensPaginados = computed(() => {
  const inicio = (paginaAtualItens.value - 1) * itensPorPagina.value
  const fim = inicio + itensPorPagina.value
  return itens.value.slice(inicio, fim)
})

const mudarPaginaItens = (novaPagina) => {
  paginaAtualItens.value = novaPagina
  // Scroll suave para o topo da seção de itens
  const itensSection = document.querySelector('#itens-section')
  if (itensSection) {
    itensSection.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

const notaBloqueada = computed(() => {
  if (!nota.value) return false
  // Mesma lógica do backend: NotaFiscalStatus::isEditable()
  return ['AUT', 'CAN', 'INU', 'ERR'].includes(nota.value.status)
})

// Methods
const loadData = async () => {
  try {
    // O backend já retorna todos os dados relacionados (itens, pagamentos, duplicatas, referenciadas)
    // em uma única requisição, então não precisamos fazer chamadas separadas
    // A verificação de cache é feita dentro do fetchNota (usa cache se o codnotafiscal for o mesmo)
    await notaFiscalStore.fetchNota(route.params.codnotafiscal)
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao carregar nota fiscal',
      caption: error.response?.data?.message || error.message,
    })
  }
}

// Handler das ações do componente MgNotaFiscalAcoes (enviar, consultar, cancelar, etc).
// As ações já retornam a nota atualizada no payload, então usamos direto, evitando que
// o cache do fetchNota devolva a versão antiga (status DIG) da nota já aberta.
const onActionCompleted = async (_action, notaAtualizada) => {
  carregarSefazComunicacoes()
  if (notaAtualizada) {
    notaFiscalStore.setCurrentNota(notaAtualizada)
  } else {
    await loadData()
  }
}

const handleDelete = () => {
  $q.dialog({
    title: 'Confirmar exclusão',
    message: `Deseja realmente excluir a nota fiscal ${getModeloLabel(nota.value.modelo)} nº ${nota.value.numero}?`,
    cancel: {
      label: 'Cancelar',
      color: 'grey-8',
      flat: true,
    },
    ok: {
      label: 'Excluir',
      color: 'red-5',
      flat: true,
    },
  }).onOk(async () => {
    try {
      await notaFiscalStore.deleteNota(route.params.codnotafiscal)
      $q.notify({
        type: 'positive',
        message: 'Nota fiscal excluída com sucesso',
      })
      router.push({ name: 'notas' })
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao excluir nota fiscal',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// ==================== ITENS ====================
const itemDialog = ref(false)
const itemSelecionado = ref(null)

const novoItem = () => {
  itemSelecionado.value = null
  itemDialog.value = true
}

const createItem = async (prod) => {
  try {
    const ret = await notaFiscalStore.createItem(route.params.codnotafiscal, {
      codprodutobarra: prod.produto.codprodutobarra,
    })

    const adicionado = [...ret.itens].sort((a, b) => {
      // compara por codnotafiscalprodutobarra
      return (b.codnotafiscalprodutobarra || 0) - (a.codnotafiscalprodutobarra || 0)
    })[0]

    router.push({
      name: 'nota-fiscal-item-edit',
      params: {
        codnotafiscal: adicionado.codnotafiscal,
        codnotafiscalitem: adicionado.codnotafiscalprodutobarra,
      },
    })

    $q.notify({
      type: 'positive',
      message: 'Item adicionado com sucesso',
    })
  } catch (error) {
    console.log(error)
    $q.notify({
      type: 'negative',
      message: 'Erro ao excluir item',
      caption: error.response?.data?.message || error.message,
    })
  }
}

const handleDeleteItem = (item) => {
  $q.dialog({
    title: 'Confirmar exclusão',
    message: `Deseja realmente excluir o item "${item.produtoBarra?.descricao}"?`,
    cancel: {
      label: 'Cancelar',
      color: 'grey-8',
      flat: true,
    },
    ok: {
      label: 'Excluir',
      color: 'red-5',
      flat: true,
    },
  }).onOk(async () => {
    try {
      await notaFiscalStore.deleteItem(route.params.codnotafiscal, item.codnotafiscalprodutobarra)
      $q.notify({
        type: 'positive',
        message: 'Item excluído com sucesso',
      })
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao excluir item',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// ==================== FORMAS DE PAGAMENTO ====================
const pagamentoDialog = ref(false)
const pagamentoSelecionado = ref(null)

const novoPagamento = () => {
  pagamentoSelecionado.value = null
  pagamentoDialog.value = true
}

const editarPagamento = (pagamento) => {
  pagamentoSelecionado.value = pagamento
  pagamentoDialog.value = true
}

const salvarPagamento = async (data) => {
  try {
    if (data.codnotafiscalpagamento) {
      await notaFiscalStore.updatePagamento(
        route.params.codnotafiscal,
        data.codnotafiscalpagamento,
        data,
      )
      $q.notify({
        type: 'positive',
        message: 'Pagamento atualizado com sucesso',
      })
    } else {
      await notaFiscalStore.createPagamento(route.params.codnotafiscal, data)
      $q.notify({
        type: 'positive',
        message: 'Pagamento adicionado com sucesso',
      })
    }
    pagamentoDialog.value = false
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao salvar pagamento',
      caption: error.response?.data?.message || error.message,
    })
  }
}

const excluirPagamento = (pagamento) => {
  $q.dialog({
    title: 'Confirmar exclusão',
    message: 'Deseja realmente excluir esta forma de pagamento?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await notaFiscalStore.deletePagamento(
        route.params.codnotafiscal,
        pagamento.codnotafiscalpagamento,
      )
      $q.notify({
        type: 'positive',
        message: 'Pagamento excluído com sucesso',
      })
      pagamentoDialog.value = false
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao excluir pagamento',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// ==================== DUPLICATAS ====================
const duplicataDialog = ref(false)
const duplicataSelecionada = ref(null)

const novaDuplicata = () => {
  duplicataSelecionada.value = null
  duplicataDialog.value = true
}

const editarDuplicata = (duplicata) => {
  duplicataSelecionada.value = duplicata
  duplicataDialog.value = true
}

const salvarDuplicata = async (data) => {
  try {
    if (data.codnotafiscalduplicatas) {
      await notaFiscalStore.updateDuplicata(
        route.params.codnotafiscal,
        data.codnotafiscalduplicatas,
        data,
      )
      $q.notify({
        type: 'positive',
        message: 'Duplicata atualizada com sucesso',
      })
    } else {
      await notaFiscalStore.createDuplicata(route.params.codnotafiscal, data)
      $q.notify({
        type: 'positive',
        message: 'Duplicata adicionada com sucesso',
      })
    }
    duplicataDialog.value = false
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao salvar duplicata',
      caption: error.response?.data?.message || error.message,
    })
  }
}

const excluirDuplicata = (duplicata) => {
  $q.dialog({
    title: 'Confirmar exclusão',
    message: 'Deseja realmente excluir esta duplicata?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await notaFiscalStore.deleteDuplicata(
        route.params.codnotafiscal,
        duplicata.codnotafiscalduplicatas,
      )
      $q.notify({
        type: 'positive',
        message: 'Duplicata excluída com sucesso',
      })
      duplicataDialog.value = false
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao excluir duplicata',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// ==================== NOTAS REFERENCIADAS ====================
const referenciadaDialog = ref(false)
const referenciadaSelecionada = ref(null)

const novaReferenciada = () => {
  referenciadaSelecionada.value = null
  referenciadaDialog.value = true
}

const editarReferenciada = (referenciada) => {
  referenciadaSelecionada.value = referenciada
  referenciadaDialog.value = true
}

const salvarReferenciada = async (data) => {
  try {
    if (data.codnotafiscalreferenciada) {
      // Não há update para referenciadas, apenas create e delete
      $q.notify({
        type: 'warning',
        message: 'Notas referenciadas não podem ser editadas. Exclua e crie novamente.',
      })
      return
    } else {
      await notaFiscalStore.createReferenciada(route.params.codnotafiscal, data)
      $q.notify({
        type: 'positive',
        message: 'Nota referenciada adicionada com sucesso',
      })
    }
    referenciadaDialog.value = false
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao salvar nota referenciada',
      caption: error.response?.data?.message || error.message,
    })
  }
}

const excluirReferenciada = (referenciada) => {
  $q.dialog({
    title: 'Confirmar exclusão',
    message: 'Deseja realmente excluir esta nota referenciada?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await notaFiscalStore.deleteReferenciada(
        route.params.codnotafiscal,
        referenciada.codnotafiscalreferenciada,
      )
      $q.notify({
        type: 'positive',
        message: 'Nota referenciada excluída com sucesso',
      })
      referenciadaDialog.value = false
    } catch (error) {
      $q.notify({
        type: 'negative',
        message: 'Erro ao excluir nota referenciada',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// ==================== CARTAS DE CORREÇÃO ====================
const cartaCorrecaoDialog = ref(false)
const cartaCorrecaoDialogRef = ref(null)
const cartaCorrecaoPdfDialog = ref(false)
const cartaCorrecaoPdfUrl = ref('')

const novaCartaCorrecao = () => {
  cartaCorrecaoDialog.value = true
}

const abrirCartaCorrecaoPdf = async () => {
  try {
    cartaCorrecaoPdfUrl.value = await notaFiscalStore.getCartaCorrecaoPdfUrl(
      nota.value.codnotafiscal,
    )
    cartaCorrecaoPdfDialog.value = true
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao abrir PDF da Carta de Correção',
      caption: error?.response?.data?.message || error?.message || 'Erro desconhecido',
    })
  }
}

// ==================== ESPELHO ====================
const espelhoPdfDialog = ref(false)
const espelhoPdfUrl = ref('')

const abrirEspelhoPdf = async () => {
  try {
    espelhoPdfUrl.value = await notaFiscalStore.getEspelhoUrl(nota.value.codnotafiscal)
    espelhoPdfDialog.value = true
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao abrir Espelho da Nota Fiscal',
      caption: error?.response?.data?.message || error?.message || 'Erro desconhecido',
    })
  }
}

// ---------------------------------------------------------- Comunicacao com a SEFAZ
// Toda conversa (inclusive as tentativas que falharam) fica registrada na
// tblsefazcomunicacao, com o XML de request/response gzipado em disco.
const sefazComunicacoes = ref([])
const loadingSefaz = ref(false)

const carregarSefazComunicacoes = async () => {
  loadingSefaz.value = true
  try {
    const { data } = await api.get(`/v1/nota-fiscal/${route.params.codnotafiscal}/sefaz`)
    sefazComunicacoes.value = data.data ?? []
  } catch {
    sefazComunicacoes.value = []
  } finally {
    loadingSefaz.value = false
  }
}

// O conteudo nao e um XML puro: e o log da conversa (marcadores REQUEST/RESPONSE +
// cabecalhos HTTP + os dois envelopes SOAP). O MgXmlDialog reconhece esse formato e
// separa em abas.
const abrirSefazXml = (c) =>
  abrirXml(
    api,
    `/v1/sefaz-comunicacao/${c.codsefazcomunicacao}/xml`,
    {},
    {
      titulo: `SEFAZ #${c.codsefazcomunicacao} — ${c.operacao}`,
      nomeArquivo: `sefaz-${c.codsefazcomunicacao}-${c.operacao}.txt`,
      erroFallback: 'Erro ao abrir o XML da comunicação',
    },
  )

const enviarCartaCorrecao = async (texto) => {
  loadingCartaCorrecao.value = true
  try {
    const response = await notaFiscalStore.enviarCartaCorrecao(route.params.codnotafiscal, texto)

    // Sempre mostra o resultado, independente de sucesso ou erro
    const tipo = response.sucesso ? 'positive' : 'negative'
    const mensagem = `${response.cStat} - ${response.xMotivo}`

    $q.dialog({
      title: 'Carta de Correção',
      message: mensagem,
      ok: { label: 'OK', color: tipo, flat: true },
    })

    if (response.sucesso) {
      cartaCorrecaoDialog.value = false
    }
  } catch (error) {
    $q.notify({
      type: 'negative',
      message: 'Erro ao enviar carta de correção',
      caption: error.response?.data?.message || error.message,
    })
  } finally {
    loadingCartaCorrecao.value = false
    cartaCorrecaoDialogRef.value?.setLoading(false)
  }
}

// DUPLICAR
const duplicarNota = () => {
  $q.dialog({
    title: 'Confirma duplicação',
    message: 'Deseja realmente duplicar esta nota fsical?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Duplicar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await notaFiscalStore.duplicarNota(nota.value.codnotafiscal)
      $q.notify({
        type: 'positive',
        message: 'Nota fiscal duplicada!',
      })
      router.replace({
        name: 'nota-fiscal-view',
        params: {
          codnotafiscal: nota.value.codnotafiscal,
        },
      })
    } catch (error) {
      console.log(error)
      $q.notify({
        type: 'negative',
        message: 'Erro ao duplicar nota fiscal',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// INCORPORAR VALORES
const incorporarValores = () => {
  $q.dialog({
    title: 'Incorporar Valores aos Produtos',
    message:
      'Esta ação irá incorporar os valores de desconto, frete, seguro e outras despesas no valor dos produtos, refazendo o rateio. Esta ação não pode ser desfeita. Digite INCORPORAR para confirmar:',
    prompt: {
      model: '',
      type: 'text',
      outlined: true,
      isValid: (val) => val === 'INCORPORAR',
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'warning', flat: true },
  }).onOk(async () => {
    try {
      await notaFiscalStore.incorporarValores(nota.value.codnotafiscal)
      $q.notify({
        type: 'positive',
        message: 'Valores incorporados com sucesso!',
      })
    } catch (error) {
      console.log(error)
      $q.notify({
        type: 'negative',
        message: 'Erro ao incorporar valores',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// RECALCULAR TRIBUTAÇÃO
const recalcularTributacao = () => {
  $q.dialog({
    title: 'Recalcular Tributação',
    message:
      'Esta ação irá recalcular todos os tributos dos produtos da nota fiscal com base nas configurações atuais de tributação. Digite RECALCULAR para confirmar:',
    prompt: {
      model: '',
      type: 'text',
      outlined: true,
      isValid: (val) => val === 'RECALCULAR',
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'warning', flat: true },
  }).onOk(async () => {
    try {
      await notaFiscalStore.recalcularTributacao(nota.value.codnotafiscal)
      $q.notify({
        type: 'positive',
        message: 'Tributação recalculada com sucesso!',
      })
    } catch (error) {
      console.log(error)
      $q.notify({
        type: 'negative',
        message: 'Erro ao recalcular tributação',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// UNIFICAR ITENS
const unificarItens = () => {
  $q.dialog({
    title: 'Unificar Itens',
    message:
      'Esta ação irá unificar os itens da nota fiscal que possuem o mesmo produto, somando as quantidades. Esta ação não pode ser desfeita. Digite UNIFICAR para confirmar:',
    prompt: {
      model: '',
      type: 'text',
      outlined: true,
      isValid: (val) => val === 'UNIFICAR',
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'warning', flat: true },
  }).onOk(async () => {
    try {
      await notaFiscalStore.unificarItens(nota.value.codnotafiscal)
      $q.notify({
        type: 'positive',
        message: 'Itens unificados com sucesso!',
      })
    } catch (error) {
      console.log(error)
      $q.notify({
        type: 'negative',
        message: 'Erro ao unificar itens',
        caption: error.response?.data?.message || error.message,
      })
    }
  })
}

// ==================== UNIFICAR NOTAS ====================
const unificarDialog = ref(false)
const notasParaUnificar = ref([])
const notasSelecionadas = ref([])
const loadingUnificar = ref(false)

const podeUnificar = computed(() => {
  return nota.value && nota.value.status === 'DIG'
})

const abrirUnificarDialog = async () => {
  loadingUnificar.value = true
  try {
    const notas = await notaFiscalStore.getNotasParaUnificar(nota.value.codnotafiscal)
    notasParaUnificar.value = notas || []
    notasSelecionadas.value = []
    if (notasParaUnificar.value.length === 0) {
      $q.notify({
        type: 'warning',
        message: 'Não há notas disponíveis para unificar',
      })
      return
    }
    unificarDialog.value = true
  } catch (error) {
    console.log(error)
    $q.notify({
      type: 'negative',
      message: 'Erro ao buscar notas para unificar',
      caption: error.response?.data?.message || error.message,
    })
  } finally {
    loadingUnificar.value = false
  }
}

const confirmarUnificar = async () => {
  if (notasSelecionadas.value.length === 0) {
    $q.notify({
      type: 'warning',
      message: 'Selecione ao menos uma nota para unificar',
    })
    return
  }

  loadingUnificar.value = true
  try {
    const notas = notasSelecionadas.value.map((codnotafiscal) => ({ codnotafiscal }))
    await notaFiscalStore.unificarNotas(nota.value.codnotafiscal, notas)
    $q.notify({
      type: 'positive',
      message: 'Notas unificadas com sucesso!',
    })
    unificarDialog.value = false
  } catch (error) {
    console.log(error)
    $q.notify({
      type: 'negative',
      message: 'Erro ao unificar notas',
      caption: error.response?.data?.message || error.message,
    })
  } finally {
    loadingUnificar.value = false
  }
}

const toggleNotaSelecionada = (codnotafiscal) => {
  const index = notasSelecionadas.value.indexOf(codnotafiscal)
  if (index === -1) {
    notasSelecionadas.value.push(codnotafiscal)
  } else {
    notasSelecionadas.value.splice(index, 1)
  }
}

// ==================== NFE ACTIONS ====================
const loadingCartaCorrecao = ref(false)

const podeIncorporar = computed(() => {
  return (
    nota.value && nota.value.status === 'DIG' && nota.value.valortotal != nota.value.valorprodutos
  )
})

const podeRecalcularTributacao = computed(() => {
  return nota.value && nota.value.status === 'DIG'
})

// Copiar chave da NFe
const copiarChave = () => {
  if (nota.value?.nfechave) {
    navigator.clipboard.writeText(nota.value.nfechave)
    $q.notify({
      type: 'positive',
      message: 'Chave copiada!',
      position: 'bottom',
      timeout: 1000,
    })
  }
}

// Ref do componente de ações
const acoesRef = ref(null)

// Atalho F9 para emitir a NFe
const handleKeyDown = (e) => {
  if (e.key === 'F9') {
    e.preventDefault()
    if (acoesRef.value?.podeEmitir && !acoesRef.value?.loadingEmitir) {
      acoesRef.value.emitir()
    }
  }
}

// Lifecycle
onMounted(() => {
  loadData()
  carregarSefazComunicacoes()
  window.addEventListener('keydown', handleKeyDown)
})

// Recarrega os dados quando o parâmetro da rota muda (navegação entre notas)
watch(
  () => route.params.codnotafiscal,
  (newCod, oldCod) => {
    if (newCod && newCod !== oldCod) {
      paginaAtualItens.value = 1
      loadData()
    }
  },
)

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeyDown)
})
</script>

<template>
  <q-page>
    <!-- Loading -->
    <div v-if="loadingNota" class="row justify-center q-py-xl">
      <q-spinner color="primary" size="3em" />
    </div>

    <!-- Conteúdo -->
    <div v-else-if="nota" class="q-pa-md" style="max-width: 1086px; margin: auto">
      <!-- Cabeçalho: situação, título e resumo; ações da nota à direita -->
      <div class="row items-center q-mb-md">
        <div class="col-12 col-sm row items-center no-wrap">
          <q-avatar
            :icon="getStatusIcon(nota.status)"
            :color="getStatusColor(nota.status)"
            text-color="white"
          />
          <div class="col q-ml-md overflow-hidden">
            <div class="text-h5 ellipsis">
              {{ getModeloLabel(nota.modelo) }} {{ formataNumeroNota(nota.numero) }} - Série
              {{ nota.serie }}
            </div>
            <div class="text-caption text-grey-7 ellipsis">
              <q-badge :color="getStatusColor(nota.status)" :label="getStatusLabel(nota.status)" />
              <q-badge v-if="nota.tpemis == 9" color="orange" label="Contingência" class="q-ml-xs">
                <q-tooltip>
                  NFC-e emitida em contingência off-line. Deve ser transmitida à SEFAZ em até 24h —
                  o robô cuida disso automaticamente.
                </q-tooltip>
              </q-badge>
              <span v-if="nota.pessoa"> · {{ nota.pessoa.fantasia }}</span>
              · R$ {{ formataNumero(nota.valortotal) }}
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
          <MgInfoCriacao :registro="nota" />
          <q-btn
            v-if="!notaBloqueada"
            flat
            round
            size="sm"
            color="grey-7"
            icon="edit"
            :to="{
              name: 'nota-fiscal-edit',
              params: { codnotafiscal: route.params.codnotafiscal },
            }"
          >
            <q-tooltip>Editar</q-tooltip>
          </q-btn>
          <q-btn flat round size="sm" color="grey-7" icon="content_copy" @click="duplicarNota">
            <q-tooltip>Duplicar Nota Fiscal</q-tooltip>
          </q-btn>
          <q-btn
            v-if="podeUnificar"
            flat
            round
            size="sm"
            color="grey-7"
            icon="merge"
            :loading="loadingUnificar"
            @click="abrirUnificarDialog"
          >
            <q-tooltip>Unificar Notas</q-tooltip>
          </q-btn>
          <q-btn flat round size="sm" color="grey-7" icon="print" @click="abrirEspelhoPdf">
            <q-tooltip>Espelho da Nota Fiscal</q-tooltip>
          </q-btn>
          <q-btn
            v-if="podeIncorporar || true"
            flat
            round
            size="sm"
            color="grey-7"
            icon="rebase_edit"
            @click="incorporarValores"
          >
            <q-tooltip>Incorporar valores (desconto, frete, seguro, outras) aos produtos</q-tooltip>
          </q-btn>
          <q-btn
            v-if="nota.status === 'AUT' || nota.status === 'LAN'"
            flat
            round
            size="sm"
            color="grey-7"
            icon="assignment_returned"
            :to="{
              name: 'nota-fiscal-devolucao',
              params: { codnotafiscal: route.params.codnotafiscal },
            }"
          >
            <q-tooltip>Realizar Devolução</q-tooltip>
          </q-btn>
          <q-btn
            v-if="podeRecalcularTributacao"
            flat
            round
            size="sm"
            color="grey-7"
            icon="calculate"
            @click="recalcularTributacao"
          >
            <q-tooltip>Recalcular tributação</q-tooltip>
          </q-btn>
          <q-btn
            v-if="!notaBloqueada"
            flat
            round
            size="sm"
            color="grey-7"
            icon="delete"
            @click="handleDelete"
          >
            <q-tooltip>Excluir</q-tooltip>
          </q-btn>
        </div>
      </div>

      <div class="row q-col-gutter-md">
        <!-- FILIAL -->
        <div class="col-12 col-sm-6 col-md-3">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium"> Filial </q-item-label>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-list>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="store" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >{{ nota.filial?.filial || '-' }} /
                    {{ nota.estoqueLocal?.estoquelocal || '-' }}</q-item-label
                  >
                  <q-item-label caption>Filial / Local de Estoque</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="swap_horiz" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >{{ nota.codoperacao === 1 ? 'Entrada' : 'Saída' }} |
                    {{ nota.naturezaOperacao?.naturezaoperacao || '-' }}</q-item-label
                  >
                  <q-item-label caption>Natureza de Operação</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="event" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataTimestamp(nota.emissao, 4, true) }}</q-item-label>
                  <q-item-label caption>Emissão</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="schedule" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataTimestamp(nota.saida, 4, true) }}</q-item-label>
                  <q-item-label caption>Saída/Entrada</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="negociosVinculados.length > 0">
                <q-item-section avatar>
                  <q-icon name="point_of_sale" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    <a
                      v-for="(codnegocio, index) in negociosVinculados"
                      :key="codnegocio"
                      :href="getNegocioUrl(codnegocio)"
                      target="_blank"
                      class="text-primary"
                      style="text-decoration: none"
                      >{{ formataCodigo(codnegocio)
                      }}<span v-if="index < negociosVinculados.length - 1">, </span></a
                    >
                  </q-item-label>
                  <q-item-label caption>Negócios</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- TRANSPORTE -->
        <div class="col-12 col-sm-6 col-md-3">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium"> Transporte </q-item-label>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-list>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="local_shipping" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ getFreteLabel(nota.frete) }}</q-item-label>
                  <q-item-label caption>Frete</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.transportador">
                <q-item-section avatar>
                  <q-icon name="business" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nota.transportador?.fantasia }}</q-item-label>
                  <q-item-label caption>Transportador</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.placa">
                <q-item-section avatar>
                  <q-icon name="pin" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >{{ nota.placa }}/{{
                      nota.estadoPlaca?.sigla || nota.estadoPlaca
                    }}</q-item-label
                  >
                  <q-item-label caption>Placa</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.volumes">
                <q-item-section avatar>
                  <q-icon name="inventory_2" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ nota.volumes }} {{ nota.volumesespecie }} {{ nota.volumesmarca }}
                    <template v-if="nota.volumesnumero">N {{ nota.volumesnumero }}</template>
                  </q-item-label>
                  <q-item-label caption>Volumes</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.pesobruto">
                <q-item-section avatar>
                  <q-icon name="scale" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.pesobruto, 3) }} kg</q-item-label>
                  <q-item-label caption>Peso Bruto</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.pesoliquido">
                <q-item-section avatar>
                  <q-icon name="scale" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.pesoliquido, 3) }} kg</q-item-label>
                  <q-item-label caption>Peso Líquido</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- NFE: as ações da SEFAZ ficam no título do card -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium">NF-e</q-item-label>
              </q-item-section>
              <q-item-section v-if="nota?.emitida" side>
                <MgNotaFiscalAcoes
                  ref="acoesRef"
                  :nota="nota"
                  :api="api"
                  show-extras
                  @action-completed="onActionCompleted"
                />
              </q-item-section>
            </q-item>
            <q-separator />
            <q-list>
              <q-item v-if="nota.modelo">
                <q-item-section avatar>
                  <q-icon name="tag" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label style="font-family: monospace"
                    >{{ formataNumeroNota(nota.numero) }} - Série {{ nota.serie }}</q-item-label
                  >
                  <q-item-label caption>{{ getModeloLabel(nota.modelo) }}</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.nfechave">
                <q-item-section avatar>
                  <q-icon name="key" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label style="font-family: monospace">{{
                    formataChave(nota.nfechave)
                  }}</q-item-label>
                  <q-item-label caption>Chave</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-btn
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="content_copy"
                    @click="copiarChave"
                  >
                    <q-tooltip>Copiar chave</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.nfeTerceiros?.length">
                <q-item-section avatar>
                  <q-icon name="link" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    <div v-for="t in nota.nfeTerceiros" :key="t.codnfeterceiro">
                      <router-link
                        :to="{
                          name: 'nfe-terceiro-view',
                          params: { codnfeterceiro: t.codnfeterceiro },
                        }"
                        class="text-primary"
                        style="text-decoration: none"
                        >#{{ t.nsu }} - {{ t.emitente }}</router-link
                      >
                    </div>
                  </q-item-label>
                  <q-item-label caption>NFe Terceiro</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.nfeautorizacao">
                <q-item-section avatar>
                  <q-icon name="verified" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >{{ formataProtocolo(nota.nfeautorizacao) }} |
                    {{ formataTimestamp(nota.nfedataautorizacao, 4, true) }}</q-item-label
                  >
                  <q-item-label caption>Autorização</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.nfecancelamento">
                <q-item-section avatar>
                  <q-icon name="block" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >{{ formataProtocolo(nota.nfecancelamento) }} |
                    {{ formataTimestamp(nota.nfedatacancelamento, 4, true) }}</q-item-label
                  >
                  <q-item-label caption>Cancelamento</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.nfeinutilizacao">
                <q-item-section avatar>
                  <q-icon name="block" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >{{ formataProtocolo(nota.nfeinutilizacao) }} |
                    {{ formataTimestamp(nota.nfedatainutilizacao, 4, true) }}</q-item-label
                  >
                  <q-item-label caption>Inutilização</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.justificativa">
                <q-item-section avatar>
                  <q-icon name="notes" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ nota.justificativa }}</q-item-label>
                  <q-item-label caption>Justificativa</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Destinatário/Remetente -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium">
                  {{ nota.codoperacao === 1 ? 'Destinatário' : 'Remetente' }}
                </q-item-label>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-list>
              <q-item v-if="nota.pessoa">
                <q-item-section avatar>
                  <q-icon :name="nota.pessoa.fisica ? 'person' : 'business'" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-h6">
                    <a
                      :href="`${pessoasUrl}/pessoa/${nota.pessoa.codpessoa}`"
                      target="_blank"
                      class="text-primary"
                      style="text-decoration: none"
                      >{{ nota.pessoa.fantasia || '-' }}</a
                    >
                  </q-item-label>
                  <q-item-label caption>{{ nota.pessoa.pessoa }}</q-item-label>
                  <q-item-label v-if="nota.pessoa.cnpj || nota.pessoa.ie" caption>
                    {{ formataCnpjCpf(nota.pessoa.cnpj, nota.pessoa.fisica) }}
                    <template v-if="nota.pessoa.ie"> · IE {{ nota.pessoa.ie }}</template>
                  </q-item-label>
                  <q-item-label v-if="nota.pessoa.email || nota.pessoa.telefone1" caption>
                    {{ nota.pessoa.email }}
                    <template v-if="nota.pessoa.telefone1"> · {{ nota.pessoa.telefone1 }}</template>
                  </q-item-label>
                  <q-item-label v-if="nota.pessoa.endereco" caption>
                    {{ nota.pessoa.endereco }}, {{ nota.pessoa.numero }}
                    <template v-if="nota.pessoa.bairro"> · {{ nota.pessoa.bairro }}</template>
                  </q-item-label>
                  <q-item-label v-if="nota.pessoa.cidade" caption>
                    {{ nota.pessoa.cidade }} / {{ nota.pessoa.uf }}
                    <template v-if="nota.pessoa.cep"> · CEP {{ nota.pessoa.cep }}</template>
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Totais -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium"> Totais </q-item-label>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-list>
              <q-item v-if="nota.baseicms > 0 || nota.valoricms > 0">
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >{{ formataNumero(nota.baseicms || 0) }} /
                    {{ formataNumero(nota.valoricms || 0) }}</q-item-label
                  >
                  <q-item-label caption>ICMS</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.baseicmsst > 0 || nota.valoricmsst > 0">
                <q-item-section avatar>
                  <q-icon name="account_balance" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label
                    >{{ formataNumero(nota.baseicmsst || 0) }} /
                    {{ formataNumero(nota.valoricmsst || 0) }}</q-item-label
                  >
                  <q-item-label caption>ICMS ST</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.valoripi > 0">
                <q-item-section avatar>
                  <q-icon name="factory" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valoripi) }}</q-item-label>
                  <q-item-label caption>IPI</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.valorpis > 0">
                <q-item-section avatar>
                  <q-icon name="receipt" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valorpis) }}</q-item-label>
                  <q-item-label caption>PIS</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.valorcofins > 0">
                <q-item-section avatar>
                  <q-icon name="receipt" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valorcofins) }}</q-item-label>
                  <q-item-label caption>COFINS</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.valoribpt > 0">
                <q-item-section avatar>
                  <q-icon name="pie_chart" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valoribpt) }}</q-item-label>
                  <q-item-label caption>IBPT</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="inventory_2" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valorprodutos || 0) }}</q-item-label>
                  <q-item-label caption>Produtos</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.valordesconto > 0">
                <q-item-section avatar>
                  <q-icon name="remove_circle_outline" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valordesconto) }}</q-item-label>
                  <q-item-label caption>Desconto</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.valorfrete > 0">
                <q-item-section avatar>
                  <q-icon name="local_shipping" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valorfrete) }}</q-item-label>
                  <q-item-label caption>Frete</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.valorseguro > 0">
                <q-item-section avatar>
                  <q-icon name="shield" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valorseguro) }}</q-item-label>
                  <q-item-label caption>Seguro</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="nota.valoroutras > 0">
                <q-item-section avatar>
                  <q-icon name="add_circle_outline" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ formataNumero(nota.valoroutras) }}</q-item-label>
                  <q-item-label caption>Outras Despesas</q-item-label>
                </q-item-section>
              </q-item>
              <q-item>
                <q-item-section avatar>
                  <q-icon name="attach_money" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-h6 text-primary">
                    R$ {{ formataNumero(nota.valortotal || 0) }}
                  </q-item-label>
                  <q-item-label caption>Total</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Itens -->
        <div class="col-12">
          <q-card flat bordered>
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium">
                  Itens
                  <q-badge rounded color="grey-6" :label="itens.length" class="q-ml-xs" />
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <q-pagination
                    v-if="totalPaginasItens > 1 && $q.screen.gt.xs"
                    v-model="paginaAtualItens"
                    :max="totalPaginasItens"
                    :max-pages="5"
                    direction-links
                    boundary-links
                    class="q-mr-sm"
                    @update:model-value="mudarPaginaItens"
                  />
                  <q-btn
                    v-if="!notaBloqueada"
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="merge"
                    @click="unificarItens"
                  >
                    <q-tooltip>Unificar itens duplicados</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-if="!notaBloqueada"
                    flat
                    round
                    size="sm"
                    color="primary"
                    icon="add"
                    @click="novoItem"
                  >
                    <q-tooltip>Adicionar Item</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-card-section v-if="itens.length === 0" class="text-grey-7"
              >Nenhum item adicionado</q-card-section
            >
            <q-card-section v-else>
              <div class="row q-col-gutter-md">
                <NotaFiscalItemCard
                  v-for="item in itensPaginados"
                  :key="item.codnotafiscalprodutobarra"
                  :item="item"
                  :nota-bloqueada="notaBloqueada"
                  @delete="handleDeleteItem"
                />
              </div>

              <!-- PAGINACAO RODAPE -->
              <div class="row items-center justify-between">
                <div
                  v-if="itens.length > itensPorPagina"
                  class="text-center text-caption text-grey-7 q-mt-sm"
                >
                  Mostrando {{ (paginaAtualItens - 1) * itensPorPagina + 1 }}
                  -
                  {{ Math.min(paginaAtualItens * itensPorPagina, itens.length) }}
                  de {{ itens.length }} itens
                </div>
                <q-pagination
                  v-if="totalPaginasItens > 1 && $q.screen.lt.sm"
                  v-model="paginaAtualItens"
                  size="sm"
                  :max="totalPaginasItens"
                  :max-pages="5"
                  direction-links
                  boundary-links
                  @update:model-value="mudarPaginaItens"
                />
              </div>
            </q-card-section>
          </q-card>
        </div>

        <!-- Observações -->
        <div class="col-12" v-if="nota.observacoes || true">
          <q-card flat bordered>
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium"> Observações </q-item-label>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-card-section style="white-space: pre-wrap">{{ nota.observacoes }}</q-card-section>
          </q-card>
        </div>

        <!-- Formas de Pagamento -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium">
                  Formas de Pagamento
                  <q-badge rounded color="grey-6" :label="pagamentos.length" class="q-ml-xs" />
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <q-btn
                    flat
                    round
                    size="sm"
                    color="primary"
                    icon="add"
                    v-if="!notaBloqueada"
                    @click="novoPagamento"
                  >
                    <q-tooltip>Adicionar Forma de Pagamento</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-card-section v-if="pagamentos.length === 0" class="text-grey-7"
              >Nenhuma forma de pagamento adicionada</q-card-section
            >
            <q-list v-else separator>
              <q-item v-for="pag in pagamentos" :key="pag.codnotafiscalpagamento">
                <q-item-section avatar>
                  <q-icon :name="getPagamentoIcon(pag.tipo)" :color="getPagamentoColor(pag.tipo)" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ pag.tipodescricao || '-' }}
                    <q-badge
                      v-if="pag.avista"
                      color="secondary"
                      outline
                      label="À vista"
                      class="q-ml-xs"
                    />
                  </q-item-label>
                  <q-item-label v-if="pag.bandeiradescricao" caption>{{
                    pag.bandeiradescricao
                  }}</q-item-label>
                  <q-item-label v-if="pag.fantasia" caption>{{ pag.fantasia }}</q-item-label>
                  <q-item-label v-if="pag.autorizacao" caption
                    >Aut: {{ pag.autorizacao }}</q-item-label
                  >
                  <q-item-label v-if="pag.troco" caption>
                    Troco: {{ formataNumero(pag.troco) }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label class="text-weight-bold text-grey-9">
                    {{ formataNumero(pag.valorpagamento) }}
                  </q-item-label>
                </q-item-section>
                <q-item-section v-if="!notaBloqueada" side>
                  <div class="row items-center no-wrap">
                    <q-btn
                      flat
                      round
                      size="sm"
                      color="grey-7"
                      icon="edit"
                      @click="editarPagamento(pag)"
                    >
                      <q-tooltip>Editar</q-tooltip>
                    </q-btn>
                    <q-btn
                      flat
                      round
                      size="sm"
                      color="grey-7"
                      icon="delete"
                      @click="excluirPagamento(pag)"
                    >
                      <q-tooltip>Excluir</q-tooltip>
                    </q-btn>
                  </div>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Duplicatas -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium">
                  Duplicatas
                  <q-badge rounded color="grey-6" :label="duplicatas.length" class="q-ml-xs" />
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <q-btn
                    flat
                    round
                    size="sm"
                    color="primary"
                    icon="add"
                    v-if="!notaBloqueada"
                    @click="novaDuplicata"
                  >
                    <q-tooltip>Adicionar Duplicata</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-card-section v-if="duplicatas.length === 0" class="text-grey-7"
              >Nenhuma duplicata adicionada</q-card-section
            >
            <q-list v-else separator>
              <q-item v-for="dup in duplicatas" :key="dup.codnotafiscalduplicatas">
                <q-item-section avatar>
                  <q-icon name="receipt_long" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ dup.fatura || '-' }}</q-item-label>
                  <q-item-label caption>Vencimento {{ formataData(dup.vencimento) }}</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label class="text-weight-bold text-grey-9">
                    {{ formataNumero(dup.valor) }}
                  </q-item-label>
                </q-item-section>
                <q-item-section v-if="!notaBloqueada" side>
                  <div class="row items-center no-wrap">
                    <q-btn
                      flat
                      round
                      size="sm"
                      color="grey-7"
                      icon="edit"
                      @click="editarDuplicata(dup)"
                    >
                      <q-tooltip>Editar</q-tooltip>
                    </q-btn>
                    <q-btn
                      flat
                      round
                      size="sm"
                      color="grey-7"
                      icon="delete"
                      @click="excluirDuplicata(dup)"
                    >
                      <q-tooltip>Excluir</q-tooltip>
                    </q-btn>
                  </div>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Notas Referenciadas -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium">
                  Notas Fiscais Referenciadas
                  <q-badge rounded color="grey-6" :label="referenciadas.length" class="q-ml-xs" />
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <q-btn
                    flat
                    round
                    size="sm"
                    color="primary"
                    icon="add"
                    v-if="!notaBloqueada"
                    @click="novaReferenciada"
                  >
                    <q-tooltip>Adicionar Nota Referenciada</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-card-section v-if="referenciadas.length === 0" class="text-grey-7"
              >Nenhuma nota fiscal referenciada</q-card-section
            >
            <q-list v-else separator>
              <q-item v-for="ref in referenciadas" :key="ref.codnotafiscalreferenciada">
                <q-item-section avatar>
                  <q-icon name="link" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label style="font-family: monospace">
                    {{ formataChave(ref.nfechave) }}
                  </q-item-label>
                  <q-item-label caption>Chave de Acesso</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <div class="row items-center no-wrap">
                    <q-btn
                      v-for="n in ref.notas"
                      :key="n.codnotafiscal"
                      flat
                      round
                      size="sm"
                      color="grey-7"
                      icon="description"
                      :to="`/nota/${n.codnotafiscal}`"
                    >
                      <q-tooltip>Abrir Nota Referenciada</q-tooltip>
                    </q-btn>
                    <q-btn
                      v-for="n in ref.nfeterceiros"
                      :key="n.codnfeterceiro"
                      flat
                      round
                      size="sm"
                      color="grey-7"
                      icon="open_in_new"
                      :to="{
                        name: 'nfe-terceiro-view',
                        params: { codnfeterceiro: n.codnfeterceiro },
                      }"
                    >
                      <q-tooltip>Abrir Nfe Terceiro</q-tooltip>
                    </q-btn>
                    <template v-if="!notaBloqueada">
                      <q-btn
                        flat
                        round
                        size="sm"
                        color="grey-7"
                        icon="edit"
                        @click="editarReferenciada(ref)"
                      >
                        <q-tooltip>Editar</q-tooltip>
                      </q-btn>
                      <q-btn
                        flat
                        round
                        size="sm"
                        color="grey-7"
                        icon="delete"
                        @click="excluirReferenciada(ref)"
                      >
                        <q-tooltip>Excluir</q-tooltip>
                      </q-btn>
                    </template>
                  </div>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Comunicação com a SEFAZ -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium">
                  Comunicação com a SEFAZ
                  <q-badge
                    rounded
                    color="grey-6"
                    :label="sefazComunicacoes.length"
                    class="q-ml-xs"
                  />
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <q-btn
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="refresh"
                    :loading="loadingSefaz"
                    @click="carregarSefazComunicacoes"
                  >
                    <q-tooltip>Atualizar</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-card-section v-if="sefazComunicacoes.length === 0" class="text-grey-7"
              >Nenhuma comunicação registrada</q-card-section
            >
            <q-list v-else separator>
              <q-item v-for="c in sefazComunicacoes" :key="c.codsefazcomunicacao">
                <q-item-section avatar>
                  <!-- duracaoms 0 = registro aberto, conversa ainda em andamento -->
                  <q-spinner v-if="!c.sucesso && !c.duracaoms" color="primary" size="sm" />
                  <q-icon
                    v-else
                    :name="c.sucesso ? 'done' : 'error'"
                    :color="c.sucesso ? 'green' : 'red'"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-bold">
                    {{ c.operacao }}
                    <span v-if="c.tentativa > 1" class="text-orange">
                      (tentativa {{ c.tentativa }})
                    </span>
                  </q-item-label>
                  <q-item-label caption>
                    <span v-if="c.cstat">{{ c.cstat }} - {{ c.xmotivo }}</span>
                    <span v-else-if="c.erro" class="text-red">{{ c.erro }}</span>
                  </q-item-label>
                  <q-item-label caption>
                    {{ formataTimestamp(c.criacao, 4, true) }}
                    <span v-if="c.duracaoms"> — {{ (c.duracaoms / 1000).toFixed(1) }}s</span>
                  </q-item-label>
                </q-item-section>
                <q-item-section side v-if="c.temxml && temPermissao('Gerente')">
                  <q-btn flat round size="sm" color="grey-7" icon="code" @click="abrirSefazXml(c)">
                    <q-tooltip>Ver XML da conversa</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>

        <!-- Cartas de Correção -->
        <div class="col-12 col-md-6">
          <q-card flat bordered class="full-height">
            <q-item class="text-grey-7 bg-grey-3">
              <q-item-section>
                <q-item-label class="text-subtitle1 text-weight-medium">
                  Cartas de Correção
                  <q-badge rounded color="grey-6" :label="cartasCorrecao.length" class="q-ml-xs" />
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <q-btn
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="picture_as_pdf"
                    v-if="cartasCorrecao.length > 0"
                    @click="abrirCartaCorrecaoPdf"
                  >
                    <q-tooltip>Abrir PDF da Carta de Correção</q-tooltip>
                  </q-btn>
                  <q-btn
                    flat
                    round
                    size="sm"
                    color="primary"
                    icon="add"
                    v-if="nota.status == 'AUT'"
                    @click="novaCartaCorrecao"
                  >
                    <q-tooltip>Adicionar Carta de Correção</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
            <q-separator />
            <q-card-section v-if="cartasCorrecao.length === 0" class="text-grey-7"
              >Nenhuma carta de correção emitida</q-card-section
            >
            <q-list v-else separator>
              <q-item v-for="carta in cartasCorrecao" :key="carta.codnotafiscalcartacorrecao">
                <q-item-section avatar>
                  <q-icon name="edit_note" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    Correção Seq {{ carta.sequencia }}
                    <q-badge color="secondary" label="Autorizada" class="q-ml-xs" />
                  </q-item-label>
                  <q-item-label caption>
                    <span style="font-family: monospace">{{
                      formataProtocolo(carta.protocolo)
                    }}</span>
                    | {{ formataTimestamp(carta.protocolodata, 4, true) }}
                  </q-item-label>
                  <q-item-label
                    :class="{
                      'text-grey-8 text-strike': carta.sequencia !== maiorSequenciaCartaCorrecao,
                    }"
                    style="white-space: pre-wrap"
                  >
                    {{ carta.texto || '-' }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
      </div>
    </div>

    <!-- Erro -->
    <div v-else class="q-pa-md" style="max-width: 1086px; margin: auto">
      <q-card flat bordered class="q-pa-xl text-center">
        <q-icon name="error" size="4em" color="negative" />
        <div class="text-h6 text-grey-7 q-mt-md">Nota fiscal não encontrada</div>
      </q-card>
    </div>

    <!-- Dialogs -->
    <NotaFiscalItemDialog
      v-model="itemDialog"
      :item="itemSelecionado"
      :nota-bloqueada="notaBloqueada"
      @save="createItem"
    />

    <NotaFiscalPagamentoDialog
      v-model="pagamentoDialog"
      :pagamento="pagamentoSelecionado"
      :nota-bloqueada="notaBloqueada"
      @save="salvarPagamento"
      @delete="excluirPagamento"
    />

    <NotaFiscalDuplicataDialog
      v-model="duplicataDialog"
      :duplicata="duplicataSelecionada"
      :nota-bloqueada="notaBloqueada"
      @save="salvarDuplicata"
      @delete="excluirDuplicata"
    />

    <NotaFiscalReferenciadaDialog
      v-model="referenciadaDialog"
      :referenciada="referenciadaSelecionada"
      :nota-bloqueada="notaBloqueada"
      @save="salvarReferenciada"
      @delete="excluirReferenciada"
    />

    <NotaFiscalCartaCorrecaoDialog
      ref="cartaCorrecaoDialogRef"
      v-model="cartaCorrecaoDialog"
      @save="enviarCartaCorrecao"
    />

    <!-- Dialog PDF Carta de Correção -->
    <q-dialog v-model="cartaCorrecaoPdfDialog">
      <q-card style="width: 800px; max-width: 90vw; height: 90vh">
        <q-card-section class="row items-center q-pb-none">
          <div class="text-h6">Carta de Correção</div>
          <q-space />
          <q-btn icon="close" flat round dense v-close-popup />
        </q-card-section>

        <q-card-section class="q-pa-md" style="height: calc(100% - 56px)">
          <iframe :src="cartaCorrecaoPdfUrl" style="width: 100%; height: 100%; border: none" />
        </q-card-section>
      </q-card>
    </q-dialog>

    <!-- Dialog Espelho -->
    <q-dialog v-model="espelhoPdfDialog">
      <q-card style="width: 800px; max-width: 90vw; height: 90vh">
        <q-card-section class="row items-center q-pb-none">
          <div class="text-h6">Espelho da Nota Fiscal</div>
          <q-space />
          <q-btn icon="close" flat round dense v-close-popup />
        </q-card-section>

        <q-card-section class="q-pa-md" style="height: calc(100% - 56px)">
          <iframe :src="espelhoPdfUrl" style="width: 100%; height: 100%; border: none" />
        </q-card-section>
      </q-card>
    </q-dialog>

    <!-- Dialog Unificar Notas -->
    <q-dialog v-model="unificarDialog">
      <q-card style="min-width: 400px; max-width: 600px">
        <q-card-section class="bg-primary text-white">
          <div class="text-h6">
            <q-icon name="call_merge" class="q-mr-sm" />
            Unificar Notas
          </div>
        </q-card-section>

        <q-card-section class="q-pt-md">
          <div class="text-body2 q-mb-md">
            Selecione as notas que deseja unificar com a nota atual:
          </div>

          <q-list separator>
            <q-item
              v-for="notaUnificar in notasParaUnificar"
              :key="notaUnificar.codnotafiscal"
              clickable
              @click="toggleNotaSelecionada(notaUnificar.codnotafiscal)"
            >
              <q-item-section side>
                <q-checkbox v-model="notasSelecionadas" :val="notaUnificar.codnotafiscal" />
              </q-item-section>
              <q-item-section>
                <q-item-label>
                  {{ notaUnificar.filial || '-' }}
                  | {{ notaUnificar.natureza }}
                </q-item-label>
                <q-item-label caption>
                  {{ formataTimestamp(notaUnificar.emissao, 4, true) }}
                </q-item-label>
              </q-item-section>
              <q-item-section side class="text-right">
                <q-item-label class="text-weight-bold">
                  {{ formataNumero(notaUnificar.valortotal) }}
                </q-item-label>
                <q-item-label caption>
                  <q-badge :color="getStatusColor(notaUnificar.status)">
                    {{ getStatusLabel(notaUnificar.status) }}
                  </q-badge>
                </q-item-label>
              </q-item-section>
            </q-item>
          </q-list>

          <div v-if="notasParaUnificar.length === 0" class="text-center text-grey q-py-md">
            Nenhuma nota disponível para unificar
          </div>
        </q-card-section>

        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup />
          <q-btn
            flat
            label="Unificar"
            color="primary"
            :loading="loadingUnificar"
            :disable="notasSelecionadas.length === 0"
            @click="confirmarUnificar"
          />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>
