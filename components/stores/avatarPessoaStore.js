import { defineStore } from 'pinia'
import { reactive } from 'vue'
import { api } from 'src/services/api'
import { paraDate } from '@components/utils/datas'

// Avatar da pessoa (a foto principal da galeria, TASK-82), para o @components/midia/MgAvatarPessoa.
// Uma chamada por pessoa (GET v1/pessoa/{codpessoa}/avatar), guardada até o link da foto vencer
// (`expira`, a meia-noite do dia seguinte): os avatares de uma lista não refazem a consulta.
// Quem muda a galeria chama recarregar(codpessoa), e todo avatar daquela pessoa se atualiza.
//   pessoas[codpessoa] = { dados, carregando, seq }, com `dados` sendo a resposta da rota:
//   { codpessoa, fantasia, fisica, url: { thumb, card } | null, expira }
export const useAvatarPessoaStore = defineStore('avatarPessoa', () => {
  const pessoas = reactive({})

  function valido(s) {
    const expira = paraDate(s.dados?.expira)
    return !!expira && expira.getTime() > Date.now()
  }

  function carregar(codpessoa, forcar = false) {
    if (!codpessoa) return
    // relido do reactive depois de criar: o objeto cru não avisaria a tela
    if (!pessoas[codpessoa]) {
      pessoas[codpessoa] = { dados: null, carregando: false, seq: 0 }
    }
    const s = pessoas[codpessoa]
    if (!forcar && (s.carregando || valido(s))) return
    // a resposta de uma chamada mais velha não passa por cima da do recarregar
    const seq = ++s.seq
    s.carregando = true
    // em segundo plano: sem a barra de carregando e sem aviso de erro (fica a inicial)
    api
      .get(`v1/pessoa/${codpessoa}/avatar`, { skipLoading: true, skipNotify: true })
      .then((ret) => {
        if (seq === s.seq) s.dados = ret.data
      })
      .catch(() => {})
      .finally(() => {
        if (seq === s.seq) s.carregando = false
      })
  }

  function recarregar(codpessoa) {
    carregar(codpessoa, true)
  }

  return { pessoas, carregar, recarregar }
})
