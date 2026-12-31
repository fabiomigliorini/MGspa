import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'
import { notifySuccess, notifyError } from '@components/notify'

// Store do domínio "marca" (TASK-348): serve a lista, o detalhe, a janela de criar/editar, o
// logotipo e os fornecedores. CRUD explícito na mão.

const defaultFilters = () => ({
  codmarca: null,
  marca: null,
  inativo: 1, // 1 = ativas, 2 = inativas, null = todas
  site: null, // true / false / null = todas
  controlada: null, // true / false / null = todas
})

const formVazio = () => ({
  codmarca: null,
  marca: '',
  descricaosite: '',
  site: false,
  controlada: false,
  abcignorar: false,
})

export const useMarcaStore = defineStore(
  'marca',
  () => {
    // ===== Lista =====
    const filters = ref(defaultFilters())
    const items = ref([])
    const loading = ref(false)
    const page = ref(0)
    const hasMore = ref(false)

    const activeFiltersCount = computed(() => {
      const f = filters.value
      let count = 0
      if (f.codmarca) count++
      if (f.marca) count++
      if (f.inativo !== 1) count++
      if (f.site !== null) count++
      if (f.controlada !== null) count++
      return count
    })

    function montarParams() {
      const f = filters.value
      const params = {}
      if (f.codmarca) params.codmarca = f.codmarca
      if (f.marca) params.marca = f.marca
      if (f.inativo) params.inativo = f.inativo
      if (f.site !== null) params.site = f.site
      if (f.controlada !== null) params.controlada = f.controlada
      return params
    }

    // a busca em andamento: a rolagem espera por ela em vez de pedir junto
    let emVoo = null
    // a última busca pedida: a resposta de um filtro que já mudou é descartada
    let pedido = 0

    function fetchItems(reset = false) {
      if (!reset && (loading.value || !hasMore.value)) return emVoo
      emVoo = buscarPagina(reset ? 1 : page.value + 1)
      return emVoo
    }

    async function buscarPagina(pagina) {
      const id = ++pedido
      loading.value = true
      try {
        const { data } = await api.get('v1/marca', {
          params: { ...montarParams(), page: pagina },
        })
        if (id !== pedido) return
        const rows = data.data || []
        items.value = pagina === 1 ? rows : [...items.value, ...rows]
        page.value = pagina
        hasMore.value = temMais(data)
      } catch (e) {
        if (id !== pedido) return
        notifyError(e, 'Erro ao carregar as marcas')
        hasMore.value = false
      } finally {
        if (id === pedido) loading.value = false
      }
    }

    function clearFilters() {
      filters.value = defaultFilters()
    }

    // ===== Detalhe =====
    const marca = ref(null)
    const carregandoMarca = ref(false)

    async function carregarMarca(codmarca) {
      carregandoMarca.value = true
      try {
        const { data } = await api.get(`v1/marca/${codmarca}/detalhes`)
        marca.value = data.data
      } catch (e) {
        marca.value = null
        notifyError(e, 'Erro ao carregar a marca')
      } finally {
        carregandoMarca.value = false
      }
    }

    // a linha da lista e o detalhe aberto mostram o mesmo registro; as contagens de cada um
    // (produtos na linha, resumo no detalhe) ficam onde estavam
    function substituir(registro) {
      const i = items.value.findIndex((m) => m.codmarca === registro.codmarca)
      if (i >= 0) items.value.splice(i, 1, { ...items.value[i], ...registro })
      if (marca.value?.codmarca === registro.codmarca) {
        marca.value = { ...marca.value, ...registro }
      }
    }

    // ===== Criar / editar =====
    const form = ref(formVazio())
    const dialog = ref(false)
    const salvando = ref(false)
    const isNovo = computed(() => !form.value.codmarca)

    function nova() {
      form.value = formVazio()
      dialog.value = true
    }

    function editar(registro) {
      form.value = {
        codmarca: registro.codmarca,
        marca: registro.marca,
        descricaosite: registro.descricaosite || '',
        site: !!registro.site,
        controlada: !!registro.controlada,
        abcignorar: !!registro.abcignorar,
      }
      dialog.value = true
    }

    // devolve o registro salvo (quem cria navega para o detalhe da nova)
    async function salvar() {
      if (salvando.value) return null
      salvando.value = true
      const novo = isNovo.value
      try {
        const { codmarca, ...dados } = form.value
        const { data } = novo
          ? await api.post('v1/marca', dados)
          : await api.put(`v1/marca/${codmarca}`, dados)
        substituir(data.data)
        dialog.value = false
        notifySuccess(novo ? 'Marca cadastrada' : 'Marca alterada')
        return data.data
      } catch (e) {
        notifyError(e, 'Erro ao salvar a marca')
        return null
      } finally {
        salvando.value = false
      }
    }

    async function alternarInativo(registro) {
      try {
        const url = `v1/marca/${registro.codmarca}/inativo`
        const { data } = registro.inativo ? await api.delete(url) : await api.post(url)
        substituir(data.data)
        notifySuccess(data.data.inativo ? 'Marca inativada' : 'Marca ativada')
      } catch (e) {
        notifyError(e, 'Erro ao alterar a situação')
      }
    }

    // a confirmação fica na tela, que navega para a lista depois
    async function excluir(registro) {
      try {
        await api.delete(`v1/marca/${registro.codmarca}`)
        items.value = items.value.filter((m) => m.codmarca !== registro.codmarca)
        if (marca.value?.codmarca === registro.codmarca) marca.value = null
        notifySuccess('Marca excluída')
        return true
      } catch (e) {
        notifyError(e, 'Erro ao excluir a marca')
        return false
      }
    }

    // ===== Logotipo =====
    // A imagem vai em multipart (sem ele, o Content-Type json padrão da instância converte o
    // FormData em JSON e a imagem não chega), com mais prazo que os 15 s do padrão, como no
    // avatar do grupo econômico. As duas devolvem o logotipo novo (o avatarMarcaStore aplica).
    const salvandoLogotipo = ref(false)

    async function incluirLogotipo(codmarca, blob) {
      if (salvandoLogotipo.value) return null
      salvandoLogotipo.value = true
      try {
        const extensao = { 'image/png': 'png', 'image/webp': 'webp' }[blob.type] || 'jpg'
        const fd = new FormData()
        fd.append('imagem', blob, 'logotipo.' + extensao)
        const { data } = await api.post(`v1/marca/${codmarca}/logotipo`, fd, {
          headers: { 'Content-Type': 'multipart/form-data' },
          timeout: 120000,
        })
        notifySuccess('Logotipo salvo')
        return data
      } catch (e) {
        notifyError(e, 'Erro ao salvar o logotipo')
        return null
      } finally {
        salvandoLogotipo.value = false
      }
    }

    async function tirarLogotipo(codmarca) {
      try {
        const { data } = await api.delete(`v1/marca/${codmarca}/logotipo`)
        notifySuccess('Logotipo retirado')
        return data
      } catch (e) {
        notifyError(e, 'Erro ao tirar o logotipo')
        return null
      }
    }

    // ===== Fornecedores =====
    // rota própria, para não segurar o detalhe; anos = 1, 2 ou null (tudo)
    const fornecedores = ref([])
    const carregandoFornecedores = ref(false)
    const anosFornecedores = ref(1)
    let seqFornecedores = 0

    async function carregarFornecedores(codmarca) {
      // a resposta de um período trocado no meio não passa por cima da do último
      const seq = ++seqFornecedores
      carregandoFornecedores.value = true
      try {
        const params = anosFornecedores.value ? { anos: anosFornecedores.value } : {}
        const { data } = await api.get(`v1/marca/${codmarca}/fornecedores`, {
          params,
          skipLoading: true,
        })
        if (seq === seqFornecedores) fornecedores.value = data.data || []
      } catch (e) {
        if (seq === seqFornecedores) fornecedores.value = []
        notifyError(e, 'Erro ao carregar os fornecedores')
      } finally {
        if (seq === seqFornecedores) carregandoFornecedores.value = false
      }
    }

    // ===== Planilhas =====
    // Gravam o .xlsx na pasta pública da rede e devolvem o caminho; vão para o Google Drive na
    // TASK-365.
    const gerandoPlanilha = ref(false)

    async function gerarPlanilha(codmarca, tipo) {
      if (gerandoPlanilha.value) return
      gerandoPlanilha.value = true
      try {
        const url =
          tipo === 'pedido'
            ? `v1/marca/${codmarca}/planilha/pedido`
            : `v1/marca/${codmarca}/planilha/distribuicao-saldo-deposito`
        const { data } = await api.put(url, null, { timeout: 120000 })
        notifySuccess(`Planilha gravada em ${data}`)
      } catch (e) {
        notifyError(e, 'Erro ao gerar a planilha')
      } finally {
        gerandoPlanilha.value = false
      }
    }

    return {
      filters,
      items,
      loading,
      page,
      hasMore,
      activeFiltersCount,
      fetchItems,
      clearFilters,
      marca,
      carregandoMarca,
      carregarMarca,
      form,
      dialog,
      salvando,
      isNovo,
      nova,
      editar,
      salvar,
      alternarInativo,
      excluir,
      salvandoLogotipo,
      incluirLogotipo,
      tirarLogotipo,
      fornecedores,
      carregandoFornecedores,
      anosFornecedores,
      carregarFornecedores,
      gerandoPlanilha,
      gerarPlanilha,
    }
  },
  {
    persist: {
      pick: ['filters'],
      // o filtro gravado antes da TASK-348 tinha outros campos (ordem, ABC, faltando/sobrando)
      // e não tinha site nem controlada: fica só o que a lista usa hoje
      afterHydrate: ({ store }) => {
        const gravado = store.filters || {}
        const filtros = defaultFilters()
        for (const k of Object.keys(filtros)) {
          if (k in gravado) filtros[k] = gravado[k]
        }
        store.filters = filtros
      },
    },
  },
)
