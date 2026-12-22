import { computed, toValue, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

// A aba da unidade nas telas da escala. A unidade vai no endereço e segue junto nos links
// entre o mês, a semana e o dia:
//   /escala/{codunidade}/{codperiodo}
//   /escala/{codunidade}/{ano}/{mes}/{dia}/semana
//   /escala/{codunidade}/{ano}/{mes}/{dia}/dia
//   /escala/{codunidade}/horario/{diasemana}
// /escala sozinho abre no dia de hoje, na última unidade que a pessoa olhou neste navegador
// (TASK-362); o mês sem o período abre no período de hoje.
//
// pagina: 'mes', 'semana', 'dia' ou 'horario'; data: o codperiodo do mês (o período do RH,
// TASK-316), o 'YYYY-MM-DD' da semana e do dia, ou o dia da semana (1 segunda … 6 sábado) do
// horário padrão

const CHAVE = 'escalaUnidade'

const partes = (data) => ({ ano: data.slice(0, 4), mes: data.slice(5, 7), dia: data.slice(8, 10) })

export function useUnidadeEscala(unidades, pagina, data) {
  const route = useRoute()
  const router = useRouter()

  const codunidade = computed(() => {
    const daRota = Number(route.params.codunidade) || null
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

  // Os endereços das telas na unidade da aba; antes de saber a unidade, nenhum
  // o mês é o período do RH; sem ele, o período de hoje
  const rotaMes = (codperiodo, cod = codunidade.value) =>
    cod
      ? {
          name: 'escalaMes',
          params: codperiodo ? { codunidade: cod, codperiodo } : { codunidade: cod },
        }
      : null
  const rotaSemana = (dataSemana, cod = codunidade.value) =>
    cod ? { name: 'escalaSemana', params: { codunidade: cod, ...partes(dataSemana) } } : null
  const rotaDia = (dataDia, cod = codunidade.value) =>
    cod ? { name: 'escalaDia', params: { codunidade: cod, ...partes(dataDia) } } : null

  const rotaHorario = (diasemana, cod = codunidade.value) =>
    cod ? { name: 'escalaHorario', params: { codunidade: cod, diasemana } } : null

  const aqui = (cod) =>
    ({ mes: rotaMes, semana: rotaSemana, dia: rotaDia, horario: rotaHorario })[pagina](
      toValue(data),
      cod,
    )

  const escolher = (cod) => router.replace(aqui(cod))

  // O endereço fica sempre inteiro e com a unidade da aba: /escala sozinho, a unidade que
  // não tem ninguém no período ou a semana aberta por um dia do meio dela
  watch(
    unidade,
    (u) => {
      if (!u) return
      localStorage.setItem(CHAVE, u.codunidadenegocio)
      const certo = router.resolve(aqui(u.codunidadenegocio))
      if (certo.fullPath !== route.fullPath) router.replace(certo)
    },
    { immediate: true },
  )

  return { codunidade, unidade, escolher, rotaMes, rotaSemana, rotaDia, rotaHorario }
}
