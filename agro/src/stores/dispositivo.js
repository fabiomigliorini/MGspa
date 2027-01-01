import { defineStore, acceptHMRUpdate } from 'pinia'
import { ref, computed } from 'vue'
import { uid } from 'quasar'
import { api } from 'src/services/api'
import { localizar, dadosDoNavegador } from '@components/dispositivo'
import { extrairErro } from '@components/extrairErro'

// O aparelho do pátio (TASK-383): o mesmo cadastro do PDV do negocios (tbldispositivoperfil,
// TASK-401). O perfil do Chrome se cadastra aqui e um Administrador o libera para um dispositivo na
// tela Dispositivos do negocios. Sem login, o pátio de cargas só abre em aparelho cadastrado, ativo e com a função Pátio do Agro (TASK-400); as
// cargas lançadas ficam no aparelho e sobem em nome de quem entrar depois.
//
// O uuid é a senha do aparelho (TASK-197): fica guardado aqui e nunca aparece na tela. Para
// mostrar o aparelho, o código (formataCodigo) e o apelido.
//
// Sem internet vale o que está guardado: a conferência com o servidor roda quando dá.
const SEM_CONEXAO = 'Sem conexão com o servidor: vale o que está guardado neste dispositivo.'

export const useDispositivoStore = defineStore(
  'dispositivo',
  () => {
    const uuid = ref(null)
    const coddispositivoperfil = ref(null)
    const coddispositivo = ref(null) // vazio = o perfil ainda não foi liberado para um dispositivo
    const apelido = ref(null)
    const setor = ref(null)
    const inativo = ref(null)
    // a função Pátio do Agro (TASK-400); vazio = guardado de antes das funções, vale até o
    // servidor responder
    const patio = ref(null)
    const conferido = ref(null) // última vez que o servidor respondeu sobre o aparelho
    const trabalhando = ref(false)
    const erro = ref(null) // por que a última conferência ou o cadastro não foi

    const cadastrado = computed(() => !!coddispositivoperfil.value)
    const ativo = computed(() => cadastrado.value && !inativo.value && patio.value !== false)

    function aplicar(pdv) {
      coddispositivoperfil.value = pdv.coddispositivoperfil
      coddispositivo.value = pdv.coddispositivo
      apelido.value = pdv.apelido
      setor.value = pdv.setor
      inativo.value = pdv.inativo
      patio.value = pdv.patio
      conferido.value = Date.now()
    }

    // sem o cadastro no servidor (404), o aparelho volta a ser um perfil qualquer; o uuid fica
    // para o Cadastrar usar o mesmo
    function esquecer() {
      coddispositivoperfil.value = null
      coddispositivo.value = null
      apelido.value = null
      setor.value = null
      inativo.value = null
      patio.value = null
      conferido.value = Date.now()
    }

    // localização obrigatória, como no PDV: sem ela o aparelho não cadastra nem confere
    async function dados(acao) {
      if (!uuid.value) uuid.value = uid()
      let pos
      try {
        pos = await localizar()
      } catch (e) {
        throw new Error(`Sem a localização do dispositivo não é possível ${acao}: ${e.message}`)
      }
      return {
        uuid: uuid.value,
        latitude: pos.coords.latitude,
        longitude: pos.coords.longitude,
        precisao: pos.coords.accuracy,
        ...dadosDoNavegador(),
      }
    }

    async function executar(acao, fn) {
      trabalhando.value = true
      erro.value = null
      try {
        await fn()
        return true
      } catch (e) {
        if (e?.response) erro.value = extrairErro(e, `Não foi possível ${acao}`)
        else if (e?.isAxiosError) erro.value = SEM_CONEXAO
        else erro.value = e?.message

        return false
      } finally {
        trabalhando.value = false
      }
    }

    // Cadastrar: o perfil nasce sem dispositivo e sem acesso. Clicar duas vezes devolve o mesmo cadastro
    function cadastrar() {
      return executar('cadastrar', async () => {
        const { data } = await api.post('v1/pdv/dispositivo', await dados('cadastrar'), {
          skipNotify: true,
        })
        aplicar(data.data)
      })
    }

    // Conferir: o servidor diz se o aparelho segue cadastrado e ativo. Sem internet, falha e
    // segue o guardado
    function conferir() {
      if (!uuid.value) return Promise.resolve(false)
      return executar('conferir o dispositivo', async () => {
        try {
          const { data } = await api.put('v1/pdv/dispositivo', await dados('conferir'), {
            skipNotify: true,
            skipLoading: true,
          })
          aplicar(data.data)
        } catch (e) {
          if (e?.response?.status !== 404) throw e
          esquecer()
        }
      })
    }

    return {
      uuid,
      coddispositivoperfil,
      coddispositivo,
      apelido,
      setor,
      inativo,
      patio,
      conferido,
      trabalhando,
      erro,
      cadastrado,
      ativo,
      cadastrar,
      conferir,
    }
  },
  {
    persist: {
      pick: [
        'uuid',
        'coddispositivoperfil',
        'coddispositivo',
        'apelido',
        'setor',
        'inativo',
        'patio',
        'conferido',
      ],
      // o aparelho guardado antes da TASK-401 tem o código com o nome antigo; o número é o mesmo, e
      // sem ele o pátio não abriria sem internet
      afterHydrate: ({ store }) => {
        if (store.coddispositivoperfil) return
        const guardado = JSON.parse(localStorage.getItem(store.$id) || '{}')
        if (guardado.codpdv) store.coddispositivoperfil = guardado.codpdv
      },
    },
  },
)

if (import.meta.hot) {
  import.meta.hot.accept(acceptHMRUpdate(useDispositivoStore, import.meta.hot))
}
