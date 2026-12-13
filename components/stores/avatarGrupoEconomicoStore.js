import { defineStore } from 'pinia'
import { reactive } from 'vue'
import { api } from 'src/services/api'
import { paraDate } from '@components/utils/datas'

// Avatar do grupo econômico (TASK-317), para o @components/midia/MgAvatarGrupoEconomico. Como o
// avatarPessoaStore: uma chamada por grupo (GET v1/grupoeconomico/{codgrupoeconomico}/avatar),
// guardada até `expira` (a meia-noite do dia seguinte). Quem troca ou tira o avatar chama
// aplicar(codgrupoeconomico, resposta), e todo avatar daquele grupo se atualiza.
//   grupos[codgrupoeconomico] = { dados, carregando, seq }, com `dados` sendo a resposta da rota:
//   { codgrupoeconomico, grupoeconomico, url: { thumb, card } | null, expira }
export const useAvatarGrupoEconomicoStore = defineStore('avatarGrupoEconomico', () => {
  const grupos = reactive({})

  function valido(s) {
    const expira = paraDate(s.dados?.expira)
    return !!expira && expira.getTime() > Date.now()
  }

  function estado(codgrupoeconomico) {
    // relido do reactive depois de criar: o objeto cru não avisaria a tela
    if (!grupos[codgrupoeconomico]) {
      grupos[codgrupoeconomico] = { dados: null, carregando: false, seq: 0 }
    }
    return grupos[codgrupoeconomico]
  }

  function carregar(codgrupoeconomico) {
    if (!codgrupoeconomico) return
    const s = estado(codgrupoeconomico)
    if (s.carregando || valido(s)) return
    // a resposta de uma chamada mais velha não passa por cima da do aplicar
    const seq = ++s.seq
    s.carregando = true
    // em segundo plano: sem a barra de carregando e sem aviso de erro (fica o ícone)
    api
      .get(`v1/grupoeconomico/${codgrupoeconomico}/avatar`, { skipLoading: true, skipNotify: true })
      .then((ret) => {
        if (seq === s.seq) s.dados = ret.data
      })
      .catch(() => {})
      .finally(() => {
        if (seq === s.seq) s.carregando = false
      })
  }

  // a resposta do incluir ou do tirar já é o avatar novo
  function aplicar(codgrupoeconomico, dados) {
    const s = estado(codgrupoeconomico)
    s.seq++
    s.carregando = false
    s.dados = dados
  }

  return { grupos, carregar, aplicar }
})
