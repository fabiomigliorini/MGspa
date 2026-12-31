import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from './authStore'

// O login para as telas e para o MgUserMenu (TASK-383). Chamar dentro do setup.
export function useAuth() {
  const store = useAuthStore()
  const route = useRoute()
  const router = useRouter()
  const { token, usuario, expiresAt, carregando, grupos, ehAdmin } = storeToRefs(store)

  const estaAutenticado = computed(() => !!token.value && !!usuario.value)

  // Sair: na rota que exige login, vai para a tela de login (de onde volta para cá); na que não
  // exige (PDV, pátio de cargas), continua onde está.
  async function logout() {
    await store.logout()
    if (route?.meta?.auth) {
      router.replace({ path: '/login', query: { volta: route.fullPath } })
    }
  }

  return {
    token,
    usuario,
    expiresAt,
    carregando,
    permissoes: grupos,
    ehAdmin,
    estaAutenticado,
    // o MgUserMenu mostra o "Entrar" para quem não está logado
    permiteLogin: true,
    login: () => store.abrirLogin(),
    logout,
    validarToken: () => store.validarToken(),
    carregarUsuario: () => store.validarToken().then(() => store.usuario),
    renovarToken: () => store.renovarToken(),
    temPermissao: (nome) => store.temPermissao(nome),
    temAlgumaPermissao: (lista) => store.temAlgumaPermissao(lista),
    temGrupo: (nome) => store.temGrupo(nome),
    filiaisRestritas: () => store.filiaisRestritas(),
  }
}
