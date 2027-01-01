import { defineStore, acceptHMRUpdate } from 'pinia'
import { ref, computed } from 'vue'
import { api } from 'src/services/api'
import { Notify } from 'quasar'
import { sincronizacaoStore } from 'stores/sincronizacao'
import { useSelectCacheStore } from '@components/stores/selectCacheStore'
import { useAuthStore } from '@components/auth/authStore'
import { FUNCOES } from 'src/utils/dispositivo'

// Store do dominio "dispositivo" (TASK-46 e TASK-401): o computador (tbldispositivo), com as funcoes
// e a configuracao, e os perfis do Chrome dele (tbldispositivoperfil). Serve a lista com filtro na
// drawer, os perfis que aguardam a liberacao e a pagina de cada dispositivo.
// Toda chamada leva o uuid deste perfil no cabecalho X-Pdv (boot/axios): o backend reconhece o
// proprio dispositivo.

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

// status: '' = ativos (ativo = autorizado), 'inativo', 'todos'
const filtrosVazios = () => ({
  apelido: null,
  codfilial: null,
  codsetor: null,
  status: '',
  ip: null,
  coddispositivoperfil: null,
})

// os mesmos grupos do DispositivoService: o cadastro so' Administrador/Gerente altera. A filial nao vai:
// o backend usa a do local de estoque
const CAMPOS_CADASTRO = [
  'apelido',
  'codsetor',
  'codportador',
  'monitoramento',
  'minutosesquecido',
  'observacoes',
]
const CAMPOS_CONFIGURACAO = [
  'codestoquelocal',
  'codnaturezaoperacao',
  'codimpressora',
  'codmaquineta',
  'codportadorpix',
]

// só o Administrador marca as funções do dispositivo (TASK-400)
const CAMPOS_ADMINISTRADOR = FUNCOES.map((f) => f.value)

const registrosVazios = () => ({ negocios: [], pagamentos: [], ocorrencias: [], localizacoes: [] })

export const dispositivoStore = defineStore(
  'dispositivo',
  () => {
    const sSinc = sincronizacaoStore()

    const filtros = ref(filtrosVazios())
    const dispositivos = ref([])
    const carregando = ref(false)
    const erroLista = ref(null)
    // perfis sem dispositivo: aguardando a liberacao, ou dispensados no filtro Inativos
    const perfis = ref([])

    const dispositivo = ref(null)
    const pode = ref({})
    const erro = ref(null)
    const registros = ref(registrosVazios())
    const salvando = ref(false)

    const filtrosAtivos = computed(
      () => Object.values(filtros.value).filter((v) => v !== null && v !== '').length,
    )

    // deste perfil, ainda que ele tenha sido movido e o guardado esteja para tras
    const ehProprio = (d) =>
      !!d?.perfis?.some((p) => p.coddispositivoperfil === sSinc.pdv.coddispositivoperfil)
    const proprio = computed(() => ehProprio(dispositivo.value))

    // os selects guardam a lista na memoria: o que mudou aqui tem que aparecer neles
    function esquecerSelects() {
      const cache = useSelectCacheStore()
      Object.keys(cache.entities)
        .filter((nome) => nome.startsWith('dispositivo'))
        .forEach((nome) => delete cache.entities[nome])
    }

    function limparFiltros() {
      filtros.value = filtrosVazios()
    }

    // ---- lista ----
    async function carregar() {
      carregando.value = true
      erroLista.value = null
      try {
        const params = Object.fromEntries(
          Object.entries(filtros.value).filter(([, v]) => v !== null && v !== ''),
        )
        const [{ data }] = await Promise.all([
          api.get('/v1/pdv/dispositivo', { params }),
          carregarPerfis(),
        ])
        dispositivos.value = data.data
      } catch (error) {
        dispositivos.value = []
        erroLista.value = mensagemErro(error, 'Falha ao carregar os dispositivos')
      } finally {
        carregando.value = false
      }
    }

    // so' o Administrador libera: para os outros a lista nem e' pedida
    async function carregarPerfis() {
      if (!useAuthStore().ehAdmin) {
        perfis.value = []
        return
      }
      const { data } = await api.get('/v1/pdv/perfil', {
        params: { status: filtros.value.status || undefined },
      })
      perfis.value = data.data
    }

    // ---- pagina do dispositivo ----
    async function buscar(coddispositivo) {
      dispositivo.value = null
      pode.value = {}
      erro.value = null
      try {
        const { data } = await api.get(`/v1/pdv/dispositivo/${coddispositivo}`)
        dispositivo.value = data.data
        pode.value = data.pode
        // o proprio: status, cadastro e configuracao locais em dia (o redirecionamento da
        // abertura olha o status local)
        sSinc.aplicarDispositivoDaPagina(data.data)
      } catch (error) {
        erro.value = mensagemErro(error, 'Falha ao carregar o dispositivo')
      }
    }

    // o dispositivo escolhido na janela, para mostrar a configuracao e os perfis dele sem trocar a
    // pagina aberta
    async function consultar(coddispositivo) {
      const { data } = await api.get(`/v1/pdv/dispositivo/${coddispositivo}`)
      return data.data
    }

    async function carregarRegistros(coddispositivo) {
      registros.value = registrosVazios()
      try {
        const { data } = await api.get(`/v1/pdv/dispositivo/${coddispositivo}/registros`)
        registros.value = data
      } catch (error) {
        notificar('negative', mensagemErro(error, 'Falha ao carregar os registros'))
      }
    }

    // a resposta das acoes e' o dispositivo; as permissoes da tela continuam as mesmas
    function atualizar(d) {
      dispositivo.value = d
      const i = dispositivos.value.findIndex((x) => x.coddispositivo === d.coddispositivo)
      if (i >= 0) {
        dispositivos.value[i] = d
      }
      esquecerSelects()
      // o proprio dispositivo passa a usar na hora o que mudou
      sSinc.aplicarDispositivoDaPagina(d)
    }

    async function acao(metodo, url, sucesso, dados) {
      if (salvando.value) return false
      salvando.value = true
      try {
        const { data } = await api[metodo](url, dados)
        atualizar(data.data)
        notificar('positive', sucesso)
        return true
      } catch (error) {
        notificar('negative', mensagemErro(error, 'Falha ao alterar o dispositivo'))
        return false
      } finally {
        salvando.value = false
      }
    }

    // ativar e' autorizar: o servidor exige uma função, apelido e setor; de quem faz
    // negócio (PDV e Consulta de Preços), também local de estoque e natureza
    const ativar = (d) =>
      acao('delete', `/v1/pdv/dispositivo/${d.coddispositivo}/inativo`, 'Dispositivo ativado!')

    const inativar = (d) =>
      acao('post', `/v1/pdv/dispositivo/${d.coddispositivo}/inativo`, 'Dispositivo inativado!')

    // ---- os perfis: a resposta e' o dispositivo com os perfis em dia ----
    const ativarPerfil = (p) =>
      acao('delete', `/v1/pdv/perfil/${p.coddispositivoperfil}/inativo`, 'Perfil ativado!')

    const inativarPerfil = (p) =>
      acao('post', `/v1/pdv/perfil/${p.coddispositivoperfil}/inativo`, 'Perfil inativado!')

    const alterarPerfil = (p, apelido) =>
      acao('put', `/v1/pdv/perfil/${p.coddispositivoperfil}`, 'Perfil salvo!', { apelido })

    // a resposta e' o dispositivo de onde ele saiu, que e' a pagina aberta
    const moverPerfil = (p, coddispositivo) =>
      acao('put', `/v1/pdv/perfil/${p.coddispositivoperfil}/dispositivo`, 'Perfil movido!', {
        coddispositivo,
      })

    // devolve o codigo do dispositivo, para abrir a pagina dele
    async function liberarPerfil(p, dados) {
      const ok = await acao(
        'post',
        `/v1/pdv/perfil/${p.coddispositivoperfil}/liberar`,
        'Perfil liberado!',
        dados,
      )
      return ok ? dispositivo.value.coddispositivo : null
    }

    // o proprio dispositivo so' manda a configuracao: o servidor recusa o cadastro de quem nao pode
    async function salvar(model) {
      if (salvando.value) return false
      salvando.value = true
      const campos = [
        ...(pode.value.cadastro ? CAMPOS_CADASTRO : []),
        ...CAMPOS_CONFIGURACAO,
        ...(pode.value.ativar ? CAMPOS_ADMINISTRADOR : []),
      ]
      try {
        const { data } = await api.put(`/v1/pdv/dispositivo/${model.coddispositivo}`, {
          ...Object.fromEntries(campos.map((c) => [c, model[c] ?? null])),
        })
        atualizar(data.data)
        notificar('positive', 'Dispositivo salvo!')
        return true
      } catch (error) {
        notificar('negative', mensagemErro(error, 'Falha ao salvar o dispositivo'))
        return false
      } finally {
        salvando.value = false
      }
    }

    return {
      filtros,
      dispositivos,
      carregando,
      erroLista,
      perfis,
      dispositivo,
      pode,
      erro,
      registros,
      salvando,
      filtrosAtivos,
      proprio,
      limparFiltros,
      carregar,
      buscar,
      carregarRegistros,
      ativar,
      inativar,
      salvar,
      ativarPerfil,
      inativarPerfil,
      alterarPerfil,
      moverPerfil,
      liberarPerfil,
      consultar,
    }
  },
  {
    persist: { pick: ['filtros'] },
  },
)

if (import.meta.hot) {
  import.meta.hot.accept(acceptHMRUpdate(dispositivoStore, import.meta.hot))
}
