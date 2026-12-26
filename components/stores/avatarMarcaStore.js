import { defineStore } from 'pinia'
import { reactive } from 'vue'
import { api } from 'src/services/api'
import { paraDate } from '@components/utils/datas'

// Logotipo da marca (TASK-348), para o @components/midia/MgAvatarMarca. Como o
// avatarGrupoEconomicoStore: uma chamada por marca (GET v1/marca/{codmarca}/logotipo), guardada
// até `expira` (a meia-noite do dia seguinte). Quem troca ou tira o logotipo chama
// aplicar(codmarca, resposta), e todo logotipo daquela marca se atualiza.
//   marcas[codmarca] = { dados, carregando, seq }, com `dados` sendo a resposta da rota:
//   { codmarca, marca, url: { thumb, card } | null, expira }
export const useAvatarMarcaStore = defineStore('avatarMarca', () => {
  const marcas = reactive({})

  function valido(s) {
    const expira = paraDate(s.dados?.expira)
    return !!expira && expira.getTime() > Date.now()
  }

  function estado(codmarca) {
    // relido do reactive depois de criar: o objeto cru não avisaria a tela
    if (!marcas[codmarca]) {
      marcas[codmarca] = { dados: null, carregando: false, seq: 0 }
    }
    return marcas[codmarca]
  }

  function carregar(codmarca) {
    if (!codmarca) return
    const s = estado(codmarca)
    if (s.carregando || valido(s)) return
    // a resposta de uma chamada mais velha não passa por cima da do aplicar
    const seq = ++s.seq
    s.carregando = true
    // em segundo plano: sem a barra de carregando e sem aviso de erro (fica a inicial)
    api
      .get(`v1/marca/${codmarca}/logotipo`, { skipLoading: true, skipNotify: true })
      .then((ret) => {
        if (seq === s.seq) s.dados = ret.data
      })
      .catch(() => {})
      .finally(() => {
        if (seq === s.seq) s.carregando = false
      })
  }

  // a resposta do incluir ou do tirar já é o logotipo novo
  function aplicar(codmarca, dados) {
    const s = estado(codmarca)
    s.seq++
    s.carregando = false
    s.dados = dados
  }

  return { marcas, carregar, aplicar }
})
