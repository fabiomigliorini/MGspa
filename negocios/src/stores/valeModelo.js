import { defineStore, acceptHMRUpdate } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { Notify } from 'quasar'
import { temMais } from '@components/utils/paginacao'
import { fracaoRecusada } from '../utils/quantidade.js'

// Store do dominio "modelo de vale compras" (catalogo do kit escolar).
// Serve as duas telas do dominio: a listagem com filtros e o formulario de
// novo/editar. CRUD explicito na mao, sem motor generico.

const notificar = (type, message) =>
  Notify.create({
    type,
    message,
    timeout: 3000,
    actions: [{ icon: 'close', color: 'white' }],
  })

const mensagemErro = (error, fallback) => {
  const data = error?.response?.data
  const primeiro = data?.errors ? Object.values(data.errors).flat()[0] : null
  return primeiro || data?.message || error?.message || fallback
}

// inativo: 1 = so ativos (default), 2 = so inativos, 9 = todos
const filtrosVazios = () => ({
  modelo: null,
  codpessoafavorecido: null,
  valorde: null,
  valorate: null,
  inativo: 1,
})

const formVazio = () => ({
  codvalemodelo: null,
  modelo: '',
  codpessoafavorecido: null,
  observacoes: null,
  valoravulso: 0,
  itens: [],
})

export const valeModeloStore = defineStore(
  'valeModelo',
  () => {
    const filtros = ref(filtrosVazios())
    const modelos = ref([])
    const paginacao = ref(null)
    const carregando = ref(false)

    const form = ref(formVazio())
    const carregandoForm = ref(false)
    const salvando = ref(false)

    const isNovo = computed(() => !form.value.codvalemodelo)

    const filtrosAtivos = computed(() => {
      const f = filtros.value
      let total = 0
      if (f.modelo) total++
      if (f.codpessoafavorecido) total++
      if (f.valorde !== null && f.valorde !== '') total++
      if (f.valorate !== null && f.valorate !== '') total++
      if (f.inativo !== 1) total++
      return total
    })

    // O valor tem tres partes e o backend recalcula duas delas na gravacao;
    // aqui a tela mostra os mesmos numeros enquanto se edita.
    //   valorProdutos = soma dos itens do kit
    //   valoravulso   = digitado (e o que permite modelo sem produto)
    //   valorVale     = a face do vale (produtos + avulso), o crédito
    const valorProdutos = computed(() =>
      form.value.itens.reduce(
        (soma, i) => soma + Number(i.quantidade || 0) * Number(i.valorunitario || 0),
        0,
      ),
    )
    const valorVale = computed(() => valorProdutos.value + Number(form.value.valoravulso || 0))

    // A busca em andamento: o scroll infinito espera por ela em vez de pedir
    // a mesma pagina de novo (ou concluir que acabou).
    let requisicao = null
    // a última busca pedida: a resposta de um filtro que já mudou é descartada
    let pedido = 0

    function carregar(pagina = 1) {
      requisicao = buscarPagina(pagina)
      return requisicao
    }

    async function buscarPagina(pagina) {
      const id = ++pedido
      carregando.value = true
      try {
        const f = filtros.value
        const params = { page: pagina, inativo: f.inativo }
        if (f.modelo) params.modelo = f.modelo
        if (f.codpessoafavorecido) params.codpessoafavorecido = f.codpessoafavorecido
        if (f.valorde !== null && f.valorde !== '') params.valorde = f.valorde
        if (f.valorate !== null && f.valorate !== '') params.valorate = f.valorate

        const { data } = await api.get('v1/vale-modelo', { params })
        if (id !== pedido) return
        modelos.value = pagina === 1 ? data.data : modelos.value.concat(data.data)
        paginacao.value = { pagina, temMais: temMais(data) }
      } catch (error) {
        if (id !== pedido) return
        notificar('negative', mensagemErro(error, 'Impossível carregar os modelos de vale'))
        // para de paginar: senao o infinite scroll pede de novo na hora, sem parar
        if (paginacao.value) paginacao.value = { ...paginacao.value, temMais: false }
      } finally {
        if (id === pedido) carregando.value = false
      }
    }

    // Chamado pelo q-infinite-scroll; devolve se ainda tem pagina depois
    // desta. Sem nada carregado ainda, carrega a primeira.
    async function carregarMais() {
      if (requisicao) await requisicao
      const meta = paginacao.value
      if (!meta) {
        await carregar(1)
      } else if (meta.temMais) {
        await carregar(meta.pagina + 1)
      }
      return !!paginacao.value?.temMais
    }

    // A listagem sempre abre da primeira pagina, e nao do ponto em que a
    // store ficou na visita anterior.
    function reiniciar() {
      modelos.value = []
      paginacao.value = null
    }

    function limparFiltros() {
      filtros.value = filtrosVazios()
    }

    function novo() {
      form.value = formVazio()
    }

    async function carregarForm(codvalemodelo) {
      carregandoForm.value = true
      try {
        const { data } = await api.get(`v1/vale-modelo/${codvalemodelo}`)
        form.value = data.data
        return true
      } catch (error) {
        notificar('negative', mensagemErro(error, 'Impossível abrir o modelo de vale'))
        return false
      } finally {
        carregandoForm.value = false
      }
    }

    // O item nasce ja com produto: escolher no select e o que acrescenta a
    // linha, entao nunca existe linha pela metade para validar.
    function itemAcrescentar(opcao, quantidade = 1) {
      const quant = Number(quantidade) || 1
      // fracao que a unidade do produto nao aceita (1,5* num UN): recusa (TASK-53)
      const recusa = fracaoRecusada(quant, opcao)
      if (recusa) {
        notificar('negative', recusa + '!')
        return
      }
      const existente = form.value.itens.find((i) => i.codprodutobarra === opcao.value)
      if (existente) {
        existente.quantidade = Number(existente.quantidade || 0) + quant
        return
      }
      form.value.itens.push({
        codvalemodeloprodutobarra: null,
        codprodutobarra: opcao.value,
        produto: opcao.label,
        barras: opcao.barras,
        imagem: opcao.imagem || null,
        sigla: opcao.sigla,
        decimais: opcao.decimais,
        quantidade: quant,
        valorunitario: Number(opcao.preco || 0),
      })
    }

    function itemRemover(indice) {
      form.value.itens.splice(indice, 1)
    }

    // Passos do +/- do card. Não desce de 1: quantidade menor que isso se
    // digita direto no campo, que aceita fração.
    function itemSomarQuantidade(indice, passo) {
      const item = form.value.itens[indice]
      item.quantidade = Math.max(1, Number(item.quantidade || 0) + passo)
    }

    async function salvar() {
      if (salvando.value) return false
      salvando.value = true
      try {
        const f = form.value
        const payload = {
          modelo: f.modelo,
          codpessoafavorecido: f.codpessoafavorecido,
          observacoes: f.observacoes,
          valoravulso: f.valoravulso || 0,
          itens: f.itens.map((i) => ({
            codvalemodeloprodutobarra: i.codvalemodeloprodutobarra,
            codprodutobarra: i.codprodutobarra,
            quantidade: i.quantidade,
            valorunitario: i.valorunitario,
          })),
        }
        if (f.codvalemodelo) {
          await api.put(`v1/vale-modelo/${f.codvalemodelo}`, payload)
        } else {
          await api.post('v1/vale-modelo', payload)
        }
        notificar('positive', 'Modelo de vale salvo')
        await carregar(1)
        return true
      } catch (error) {
        notificar('negative', mensagemErro(error, 'Impossível salvar o modelo de vale'))
        return false
      } finally {
        salvando.value = false
      }
    }

    async function alternarInativo(modelo) {
      try {
        const url = `v1/vale-modelo/${modelo.codvalemodelo}/inativo`
        if (modelo.inativo) {
          await api.delete(url)
        } else {
          await api.post(url)
        }
        await carregar(1)
      } catch (error) {
        notificar('negative', mensagemErro(error, 'Impossível alterar a situação'))
      }
    }

    async function excluir(modelo) {
      try {
        await api.delete(`v1/vale-modelo/${modelo.codvalemodelo}`)
        notificar('positive', 'Modelo de vale excluído')
        await carregar(1)
      } catch (error) {
        notificar('negative', mensagemErro(error, 'Impossível excluir o modelo de vale'))
      }
    }

    return {
      filtros,
      filtrosAtivos,
      modelos,
      paginacao,
      carregando,
      form,
      carregandoForm,
      salvando,
      isNovo,
      valorProdutos,
      valorVale,
      carregar,
      carregarMais,
      reiniciar,
      limparFiltros,
      novo,
      carregarForm,
      itemAcrescentar,
      itemRemover,
      itemSomarQuantidade,
      salvar,
      alternarInativo,
      excluir,
    }
  },
  {
    persist: { pick: ['filtros'] },
  },
)

if (import.meta.hot) {
  import.meta.hot.accept(acceptHMRUpdate(valeModeloStore, import.meta.hot))
}
