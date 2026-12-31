import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import axios from 'axios'

// Login dos 6 apps (TASK-383). A janela (MgLoginDialog) faz o mesmo POST /oauth/token da tela de
// login do servidor, e o servidor grava o cookie access_token em .mgpapelaria.com.br: entrou num
// app, entrou nos outros, no MG LARA e no MG-SIS. O app adota o cookie que achar (login feito em
// outro lugar) e guarda no aparelho só o token e as permissões de quem entrou, nunca a senha.
// Sem internet nada é conferido: o que está guardado vale até o servidor responder.
//
// As chamadas de auth NÃO passam pela instância `api` (src/services/api.js): vão para o
// API_AUTH_URL, não podem carregar o interceptor do 401 (loop) e têm timeout curto, para uma
// lentidão do servidor não travar a tela esperando o /userinfo.
const TIMEOUT_USERINFO = 2000
const TIMEOUT_TOKEN = 10000

function lerCookie() {
  const item = document.cookie.split(';').find((c) => c.trim().startsWith('access_token='))
  const valor = item ? item.trim().substring('access_token='.length) : ''
  return valor || null
}

// O cookie é do domínio inteiro (.mgpapelaria.com.br); apaga em cada nível do nome do host
function apagarCookie() {
  const base = 'access_token=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'
  document.cookie = base
  const partes = window.location.hostname.split('.')
  for (let i = 1; i < partes.length - 1; i++) {
    document.cookie = `${base}; domain=.${partes.slice(i).join('.')}`
  }
}

function credenciais() {
  return { client_id: process.env.CLIENT_ID, client_secret: process.env.CLIENT_SECRET }
}

// Mensagem do login recusado, na língua de quem está no balcão
export function mensagemErroLogin(error) {
  if (!error?.response) {
    return 'Sem conexão com o servidor. O que não exige login continua funcionando; entre quando a conexão voltar.'
  }
  if (error.response.status >= 500) {
    return 'O servidor não conseguiu fazer o login agora. Tente de novo em instantes.'
  }
  return 'Usuário ou senha incorretos.'
}

export const useAuthStore = defineStore(
  'auth',
  () => {
    const token = ref(null)
    const refreshToken = ref(null)
    const usuario = ref(null)
    const expiresAt = ref(null)
    const carregando = ref(false)
    const janelaLogin = ref(false)

    const vencido = computed(() => !!expiresAt.value && Date.parse(expiresAt.value) < Date.now())
    const logado = computed(() => !!token.value && !vencido.value)
    const grupos = computed(() => [
      ...new Set((usuario.value?.permissoes || []).map((p) => p.grupousuario)),
    ])
    const ehAdmin = computed(() => grupos.value.includes('Administrador'))

    // Antes da TASK-383: o negocios guardava o token como objeto (access_token, refresh_token,
    // expires_at) e o usuário vazio como {}; os outros apps, o token solto em
    // localStorage.access_token. Quem atualizar o app segue logado.
    function migrarLegado() {
      if (token.value && typeof token.value === 'object') {
        const antigo = token.value
        token.value = antigo.access_token || null
        refreshToken.value = antigo.refresh_token || null
        expiresAt.value = antigo.expires_at || null
      }
      if (usuario.value && !usuario.value.usuario) usuario.value = null
      const solto = localStorage.getItem('access_token')
      if (solto && !token.value) token.value = solto
      localStorage.removeItem('access_token')
      localStorage.removeItem('redirect_after_login')
    }

    function limparSessao() {
      if (lerCookie() && lerCookie() === token.value) apagarCookie()
      token.value = null
      refreshToken.value = null
      usuario.value = null
      expiresAt.value = null
    }

    // Login feito em outro app, no MG LARA ou no MG-SIS: o cookie traz um token que não é o
    // daqui. Adota e esquece o usuário, que é recarregado do /userinfo com o token novo.
    function adotarCookie() {
      const cookie = lerCookie()
      if (!cookie || cookie === token.value) return false
      token.value = cookie
      refreshToken.value = null
      usuario.value = null
      expiresAt.value = null
      validarToken()
      return true
    }

    // true = pode seguir: o servidor confirmou, ou não respondeu (sem internet, servidor fora).
    // false = sem login, ou o servidor recusou o token.
    let validando = null
    function validarToken() {
      adotarCookie()
      if (!token.value) return Promise.resolve(false)
      if (validando) return validando
      const enviado = token.value
      carregando.value = true
      validando = axios
        .get(`${process.env.API_AUTH_URL}/userinfo`, {
          headers: { Authorization: `Bearer ${enviado}` },
          timeout: TIMEOUT_USERINFO,
        })
        .then(({ data }) => {
          if (token.value !== enviado) return !!token.value
          if (!data?.usuario) return false
          usuario.value = data
          if (data.meta?.expires_at) expiresAt.value = data.meta.expires_at
          return true
        })
        .catch((error) => {
          if (!error.response || error.response.status >= 500) {
            console.warn('Login sem conferir (servidor sem resposta), seguindo com o guardado')
            return true
          }
          if (token.value === enviado) limparSessao()
          return false
        })
        .finally(() => {
          carregando.value = false
          validando = null
        })
      return validando
    }

    async function aplicarToken(data) {
      token.value = data.access_token
      refreshToken.value = data.refresh_token || null
      usuario.value = null
      expiresAt.value = null
      await validarToken()
    }

    // Lança o erro do axios: quem chamou mostra mensagemErroLogin(error)
    async function login(nome, senha) {
      const params = new URLSearchParams({
        username: nome,
        password: senha,
        grant_type: 'password',
        scope: 'view-user',
        ...credenciais(),
      })
      const { data } = await axios.post(`${process.env.API_AUTH_URL}/oauth/token`, params, {
        withCredentials: true,
        timeout: TIMEOUT_TOKEN,
      })
      await aplicarToken(data)
      janelaLogin.value = false
      return true
    }

    // Sem refresh_token (login adotado do cookie), só confere o token no /userinfo
    async function renovarToken() {
      if (!refreshToken.value) {
        if (!(await validarToken())) throw new Error('Sessão encerrada')
        return
      }
      const params = new URLSearchParams({
        refresh_token: refreshToken.value,
        grant_type: 'refresh_token',
        ...credenciais(),
      })
      const { data } = await axios.post(`${process.env.API_AUTH_URL}/oauth/token`, params, {
        withCredentials: true,
        timeout: TIMEOUT_TOKEN,
      })
      await aplicarToken(data)
    }

    // RFC 7009: revoga o token no servidor (vale para todos os apps) e limpa o aparelho. Sem
    // resposta do servidor, limpa assim mesmo.
    async function logout() {
      const enviado = token.value
      try {
        if (enviado) {
          const params = new URLSearchParams({
            token: enviado,
            token_type_hint: 'access_token',
            ...credenciais(),
          })
          await axios.post(`${process.env.API_AUTH_URL}/oauth/revoke`, params, {
            timeout: TIMEOUT_TOKEN,
          })
        }
      } catch (error) {
        console.warn('Logout sem resposta do servidor:', error)
      } finally {
        limparSessao()
      }
    }

    // O servidor recusou o token (401) no meio do uso: limpa e abre a janela por cima da
    // tela, que fica onde está. Só limpa se a recusa foi do token atual (outro app pode ter
    // trocado o login no meio tempo).
    function sessaoRecusada(enviado) {
      if (enviado && token.value && enviado !== token.value) return
      limparSessao()
      janelaLogin.value = true
    }

    function abrirLogin() {
      janelaLogin.value = true
    }

    function temPermissao(nome) {
      return ehAdmin.value || grupos.value.includes(nome)
    }

    function temAlgumaPermissao(lista) {
      return ehAdmin.value || (lista || []).some((p) => grupos.value.includes(p))
    }

    // Grupo exato, sem o Administrador passar por todos
    function temGrupo(nome) {
      return grupos.value.includes(nome)
    }

    function filiaisDoGrupo(nome) {
      const filiais = []
      for (const p of usuario.value?.permissoes || []) {
        if (p.grupousuario !== nome) continue
        for (const f of p.filiais || []) {
          if (f.codfilial != null) filiais.push(f.codfilial)
        }
      }
      return [...new Set(filiais)]
    }

    // null = sem restrição (Administrador/Financeiro/Cobranca); array = filiais de Caixa+Gerente
    function filiaisRestritas() {
      if (!usuario.value?.permissoes) return []
      if (temGrupo('Administrador') || temGrupo('Financeiro') || temGrupo('Cobranca')) return null
      return [...new Set([...filiaisDoGrupo('Caixa'), ...filiaisDoGrupo('Gerente')])]
    }

    return {
      token,
      refreshToken,
      usuario,
      expiresAt,
      carregando,
      janelaLogin,
      vencido,
      logado,
      grupos,
      ehAdmin,
      migrarLegado,
      adotarCookie,
      validarToken,
      login,
      renovarToken,
      logout,
      sessaoRecusada,
      abrirLogin,
      temPermissao,
      temAlgumaPermissao,
      temGrupo,
      filiaisDoGrupo,
      filiaisRestritas,
    }
  },
  {
    persist: {
      pick: ['token', 'refreshToken', 'usuario', 'expiresAt'],
      afterHydrate: ({ store }) => store.migrarLegado(),
    },
  },
)
