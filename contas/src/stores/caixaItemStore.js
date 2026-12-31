// Itens do caixa (doc-4, "Itens do caixa" e "Itens de parceiro"): o que se controla no portador em
// espécie além do dinheiro. Cédula (chips) conta como cédula no caixa; maquineta de parceiro não se
// conta: o caixa lança o borderô e o financeiro paga o parceiro pela conta corrente da maquineta
// (créditos = borderôs; débitos = títulos gerados; ajustes com observação).
import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { formataTimestampIso } from '@components/formatters'
import { agora, somaDias } from '@components/utils/datas'
import { temMais } from '@components/utils/paginacao'
import { notifySuccess, notifyError } from '@components/notify'

export const MODOS = [
  { value: 'C', label: 'Conta como cédula (chips, ingressos)' },
  { value: 'M', label: 'Maquineta de parceiro' },
]

const vazio = () => ({
  codcaixaitem: null,
  item: '',
  modo: 'C',
  codpessoa: null,
  codfilial: null,
  codcontacontabil: null,
  comissao: null,
  prazo: null,
})

export const useCaixaItemStore = defineStore('caixaItem', () => {
  const items = ref([])
  const loading = ref(false)
  const salvando = ref(false)
  const dialog = ref(false)
  const model = ref(vazio())
  const isNovo = computed(() => !model.value.codcaixaitem)
  // a tela do item: o item e quanto tem dele em cada caixa que já mexeu com ele (a última contagem
  // de caixa fechado)
  const item = ref(null)
  const saldos = ref([])
  // os tipos do item com saldo (descrição + preço distintos) e o dialog que troca a descrição de um em tudo
  const tipos = ref([])
  const tipoDialog = ref(false)
  const tipoModel = ref({ preco: null, descricao: null, nova: '' })
  // o popup dos períodos de um caixa em que o item mexeu (abertura, entradas, fechamento e
  // diferença), do mais novo para o mais antigo (rolagem infinita)
  const fechamentosDialog = ref(false)
  const fechamentosCaixa = ref(null)
  const fechamentos = ref([])
  const fechamentosPagina = ref(1)
  const fechamentosTemMais = ref(true)
  // o total dos períodos fechados (todas as páginas), do servidor
  const fechamentosTotais = ref(null)
  // a conta corrente da maquineta de parceiro (TASK-305): o extrato de um período de acerto a
  // acerto (entre dois cortes; o último, em aberto, até hoje), com a lista dos períodos para as
  // abas; o título, o ajuste e a data de um lançamento
  const conta = ref(null)
  // o corte do fim do período da tela (null: o em aberto)
  const contaCorte = computed(() => conta.value?.periodo?.codcaixaitemcorte ?? null)
  const tituloDialog = ref(false)
  const tituloModel = ref({})
  const ajusteDialog = ref(false)
  const ajusteModel = ref({})

  async function fetchItems() {
    loading.value = true
    try {
      const { data } = await api.get('v1/caixa-item')
      items.value = data.data
    } catch (e) {
      notifyError(e, 'Erro ao carregar os itens do caixa')
    } finally {
      loading.value = false
    }
  }

  // o saldo gravado de todos os itens (go-live, ou para corrigir); o servidor devolve a lista
  async function recalcularSaldos() {
    salvando.value = true
    try {
      const { data } = await api.post('v1/caixa-item/saldo/recalcular')
      items.value = data.data
      notifySuccess('Saldos recalculados')
    } catch (e) {
      notifyError(e, 'Erro ao recalcular os saldos')
    } finally {
      salvando.value = false
    }
  }

  // o saldo gravado do item aberto; recarrega a tela (saldos nos caixas ou conta corrente)
  async function recalcularSaldo() {
    salvando.value = true
    try {
      const { data } = await api.post(`v1/caixa-item/${item.value.codcaixaitem}/saldo/recalcular`)
      upsertLocal(data.data)
      notifySuccess('Saldo recalculado')
      await carregar(data.data.codcaixaitem, contaCorte.value)
    } catch (e) {
      notifyError(e, 'Erro ao recalcular o saldo')
    } finally {
      salvando.value = false
    }
  }

  function upsertLocal(registro) {
    const idx = items.value.findIndex((i) => i.codcaixaitem === registro.codcaixaitem)
    if (idx >= 0) items.value.splice(idx, 1, registro)
    else items.value.push(registro)
    if (item.value?.codcaixaitem === registro.codcaixaitem) item.value = registro
  }

  // a maquineta mostra a conta corrente; o item de cédula, os saldos nos caixas e os tipos
  // `corte`: o período da conta corrente da maquineta (o da URL); sem ele, o em aberto
  async function carregar(codcaixaitem, corte = null) {
    loading.value = true
    try {
      const i = await api.get(`v1/caixa-item/${codcaixaitem}`)
      item.value = i.data.data
      saldos.value = []
      tipos.value = []
      conta.value = null
      if (item.value.modo === 'M') {
        await carregarConta(corte)
      } else {
        const [s, t] = await Promise.all([
          api.get(`v1/caixa-item/${codcaixaitem}/saldo`),
          api.get(`v1/caixa-item/${codcaixaitem}/tipo`),
        ])
        saldos.value = s.data.data
        tipos.value = t.data.data
      }
    } catch (e) {
      item.value = null
      saldos.value = []
      tipos.value = []
      conta.value = null
      notifyError(e, 'Erro ao carregar o item')
    } finally {
      loading.value = false
    }
  }

  // ==== conta corrente da maquineta de parceiro ====

  // toda rota da conta devolve o extrato do período da tela (ou do que a ação levou) já com o
  // que mudou
  async function executarConta(fn, ok) {
    salvando.value = true
    try {
      const { data } = await fn(contaCorte.value)
      conta.value = data.data
      if (ok) notifySuccess(ok)
      return true
    } catch (e) {
      notifyError(e)
      return false
    } finally {
      salvando.value = false
    }
  }

  const urlConta = () => `v1/caixa-item/${item.value.codcaixaitem}/conta`

  // o período que termina no corte (sem ele, o em aberto); o corte que não existe mais (juntado,
  // ou de outra maquineta, na URL) cai no em aberto
  async function carregarConta(corte = null) {
    const ok = await executarConta(() => api.get(urlConta(), { params: { corte } }))
    if (!ok && corte) return carregarConta(null)
    return ok
  }

  // Dividir numa data: o período da tela vira dois; a tela vai para o que termina no corte
  function dividirConta(data) {
    return executarConta(() => api.post(`${urlConta()}/corte`, { data }), 'Período dividido')
  }

  // Juntar ao anterior: apaga o corte do início do período da tela
  function juntarConta() {
    const periodos = conta.value.periodos
    const i = periodos.findIndex((p) => p.codcaixaitemcorte === contaCorte.value)
    const anterior = periodos[i - 1]
    return executarConta(
      () => api.delete(`v1/caixa-item-corte/${anterior.codcaixaitemcorte}`),
      'Períodos juntados',
    )
  }

  // a data sugerida para lançar no período da tela: o fim dele; no em aberto, agora
  const dataNoPeriodo = () =>
    conta.value?.periodo?.fim ? formataTimestampIso(conta.value.periodo.fim) : agora()

  // o valor sugerido é o saldo no fim do período (o que devemos por ele), a comissão e o prazo
  // do cadastro da maquineta; a data é a do fechamento do parceiro, o fim do período
  function abrirTitulo() {
    const saldo = conta.value?.saldofinal ?? 0
    const transacao = dataNoPeriodo()
    const valor = saldo > 0 ? saldo : null
    const percentual = item.value.comissao ?? null
    tituloModel.value = {
      valor,
      percentual,
      comissao: valor && percentual ? Math.round(valor * percentual) / 100 : null,
      outros: null,
      outrosdescricao: '',
      vencimento: somaDias(transacao.slice(0, 10), item.value.prazo ?? 0),
      transacao,
      observacoes: '',
    }
    tituloDialog.value = true
  }

  async function gerarTitulo() {
    const { valor, comissao, outros, outrosdescricao, vencimento, transacao, observacoes } =
      tituloModel.value
    const corpo = {
      valor,
      comissao: comissao || 0,
      outros: outros || 0,
      outrosdescricao: outros ? outrosdescricao : null,
      vencimento,
      transacao,
      observacoes,
    }
    if (
      await executarConta(
        (corte) => api.post(`${urlConta()}/titulo`, { ...corpo, corte }),
        'Título gerado',
      )
    ) {
      tituloDialog.value = false
    }
  }

  function abrirAjuste() {
    ajusteModel.value = {
      sinal: null,
      valor: null,
      observacoes: '',
      transacao: dataNoPeriodo(),
    }
    ajusteDialog.value = true
  }

  // sinal 1 aumenta o que devemos ao parceiro, -1 diminui
  async function ajustarConta() {
    const { sinal, valor, observacoes, transacao } = ajusteModel.value
    const corpo = { valor: sinal * valor, observacoes, transacao }
    if (
      await executarConta(
        (corte) => api.post(`${urlConta()}/ajuste`, { ...corpo, corte }),
        'Ajuste lançado',
      )
    ) {
      ajusteDialog.value = false
    }
  }

  // a data de um ajuste ou título (o título a pagar muda junto)
  // o Editar da linha: a data (com a justificativa) e, no ajuste, o motivo; só o que mudou
  function editarAcerto(codcaixaitemacerto, dados) {
    return executarConta(
      (corte) => api.put(`v1/caixa-item-acerto/${codcaixaitemacerto}`, { ...dados, corte }),
      'Lançamento alterado',
    )
  }

  function cancelarAcerto(codcaixaitemacerto, justificativa) {
    return executarConta(
      (corte) =>
        api.post(`v1/caixa-item-acerto/${codcaixaitemacerto}/cancelar`, { justificativa, corte }),
      'Lançamento cancelado',
    )
  }

  // a resposta do caixa que estava aberto antes não entra na lista do atual
  let fechamentosPedido = 0

  function abrirFechamentos(saldo) {
    fechamentosPedido++
    fechamentosCaixa.value = saldo
    fechamentos.value = []
    fechamentosPagina.value = 1
    fechamentosTemMais.value = true
    fechamentosTotais.value = null
    fechamentosDialog.value = true
  }

  async function carregarFechamentos() {
    if (!fechamentosTemMais.value) return
    const pedido = fechamentosPedido
    const { codcaixaitem } = item.value
    const { codportador } = fechamentosCaixa.value
    try {
      const { data } = await api.get(`v1/caixa-item/${codcaixaitem}/saldo/${codportador}`, {
        params: { page: fechamentosPagina.value },
      })
      if (pedido !== fechamentosPedido) return
      fechamentos.value = [...fechamentos.value, ...data.data]
      fechamentosTemMais.value = temMais(data)
      if (data.meta.current_page === 1) fechamentosTotais.value = data.meta.totais
      fechamentosPagina.value++
    } catch (e) {
      if (pedido !== fechamentosPedido) return
      fechamentosTemMais.value = false
      notifyError(e, 'Erro ao carregar os fechamentos')
    }
  }

  function abrirTipo(tipo) {
    tipoModel.value = { preco: tipo.preco, descricao: tipo.descricao, nova: tipo.descricao ?? '' }
    tipoDialog.value = true
  }

  async function salvarTipo() {
    salvando.value = true
    try {
      await api.put(`v1/caixa-item/${item.value.codcaixaitem}/tipo`, tipoModel.value)
      notifySuccess('Descrição alterada')
      tipoDialog.value = false
      await carregar(item.value.codcaixaitem)
    } catch (e) {
      notifyError(e, 'Erro ao alterar a descrição')
    } finally {
      salvando.value = false
    }
  }

  function abrirNovo() {
    model.value = vazio()
    dialog.value = true
  }

  function abrirEditar(row) {
    model.value = {
      codcaixaitem: row.codcaixaitem,
      item: row.item,
      modo: row.modo ?? 'C',
      codpessoa: row.codpessoa ?? null,
      codfilial: row.codfilial ?? null,
      codcontacontabil: row.codcontacontabil ?? null,
      comissao: row.comissao ?? null,
      prazo: row.prazo ?? null,
    }
    dialog.value = true
  }

  async function salvar() {
    const modoAntes = item.value?.codcaixaitem === model.value.codcaixaitem ? item.value.modo : null
    salvando.value = true
    try {
      const { data } = isNovo.value
        ? await api.post('v1/caixa-item', model.value)
        : await api.put(`v1/caixa-item/${model.value.codcaixaitem}`, model.value)
      upsertLocal(data.data)
      notifySuccess(isNovo.value ? 'Item criado' : 'Item atualizado')
      dialog.value = false
      // trocou o modo na tela do item: a conta corrente no lugar dos saldos, ou o contrário
      if (modoAntes && modoAntes !== data.data.modo) await carregar(data.data.codcaixaitem)
    } catch (e) {
      notifyError(e, 'Erro ao salvar o item')
    } finally {
      salvando.value = false
    }
  }

  async function alternarInativo(row) {
    try {
      const { data } = row.inativo
        ? await api.delete(`v1/caixa-item/${row.codcaixaitem}/inativo`)
        : await api.post(`v1/caixa-item/${row.codcaixaitem}/inativo`)
      upsertLocal(data.data)
      notifySuccess(data.data.inativo ? 'Item inativado' : 'Item reativado')
    } catch (e) {
      notifyError(e, 'Erro ao alterar o status')
    }
  }

  async function excluir(row) {
    try {
      await api.delete(`v1/caixa-item/${row.codcaixaitem}`)
      items.value = items.value.filter((i) => i.codcaixaitem !== row.codcaixaitem)
      notifySuccess('Item excluído')
      return true
    } catch (e) {
      notifyError(e, 'Erro ao excluir')
      return false
    }
  }

  return {
    items,
    loading,
    salvando,
    dialog,
    model,
    isNovo,
    item,
    saldos,
    tipos,
    tipoDialog,
    tipoModel,
    fechamentosDialog,
    fechamentosCaixa,
    fechamentos,
    fechamentosTemMais,
    fechamentosTotais,
    conta,
    contaCorte,
    tituloDialog,
    tituloModel,
    ajusteDialog,
    ajusteModel,
    fetchItems,
    recalcularSaldos,
    recalcularSaldo,
    carregarConta,
    dividirConta,
    juntarConta,
    abrirTitulo,
    gerarTitulo,
    abrirAjuste,
    ajustarConta,
    editarAcerto,
    cancelarAcerto,
    carregar,
    abrirFechamentos,
    abrirTipo,
    salvarTipo,
    carregarFechamentos,
    abrirNovo,
    abrirEditar,
    salvar,
    alternarInativo,
    excluir,
  }
})
