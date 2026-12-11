import { computed, toValue, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

// A aba da unidade nas telas da escala (mês, semana e dia). A unidade vai no endereço
// (?unidade=), para seguir junto ao entrar na semana e no dia e ao voltar; sem ela no
// endereço, a tela abre na última unidade que a pessoa olhou neste navegador.

const CHAVE = 'escalaUnidade'

export function useUnidadeEscala(unidades) {
  const route = useRoute()
  const router = useRouter()

  const codunidade = computed(() => {
    const daRota = Number(route.query.unidade) || null
    const ultima = Number(localStorage.getItem(CHAVE)) || null
    const cods = (toValue(unidades) || []).map((u) => u.codunidadenegocio)
    // carregando: segue a do endereço, para os links não perderem a aba
    if (!cods.length) return daRota || ultima
    if (cods.includes(daRota)) return daRota
    if (cods.includes(ultima)) return ultima
    return cods[0]
  })

  const unidade = computed(
    () => (toValue(unidades) || []).find((u) => u.codunidadenegocio === codunidade.value) || null,
  )

  const escolher = (cod) => router.replace({ query: { ...route.query, unidade: cod } })

  watch(unidade, (u) => u && localStorage.setItem(CHAVE, u.codunidadenegocio), { immediate: true })

  // A rota com a aba junto, para os links entre o mês, a semana e o dia
  const comUnidade = (rota) =>
    codunidade.value ? { ...rota, query: { unidade: codunidade.value } } : rota

  return { codunidade, unidade, escolher, comUnidade }
}
