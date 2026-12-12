import { defineStore } from 'pinia'
import { Dialog, Notify } from 'quasar'
import { api } from 'src/services/api'
import { extrairErro } from 'src/utils/rhFormatters'
import { blobUrlFromApi } from '@components/blobUrlFromApi'
import { useAvatarPessoaStore } from '@components/stores/avatarPessoaStore'

// Lixeira da midia (TASK-82): as fotos excluídas de todas as pessoas, só para o Administrador.
// A foto fica 30 dias e depois o agendamento apaga de vez; o Eliminar apaga antes. A imagem vem
// pela API, com o token (blobUrlFromApi): a excluída não sai pelo endereço da foto. A galeria da
// pessoa é do @components/midia/MgGaleriaPessoa, que tem vida própria e não passa por aqui.

const notificaOk = (message) => Notify.create({ type: 'positive', color: 'green-5', message })
const notificaErro = (error, fallback) =>
  Notify.create({ type: 'negative', color: 'red-5', message: extrairErro(error, fallback) })

const urlImagem = (codmidia, tamanho) => `v1/midia/${codmidia}/lixeira/${tamanho}`

export const midiaStore = defineStore('midia', {
  state: () => ({
    lixeira: [],
    filtroLixeira: { tipo: null, busca: null },
    paginaLixeira: 1,
    maisLixeira: false,
    carregandoLixeira: false,
    // codmidia -> blob url da imagem do card na grade
    thumbs: {},
    // a foto aberta na janela, com a imagem maior (detalhe)
    aberta: null,
    imagemAberta: null,
    restaurando: null,
    apagando: null,
    // a resposta de uma busca mais velha não passa por cima da do filtro novo
    seqLixeira: 0,
  }),

  actions: {
    async carregarLixeira(reiniciar = true) {
      const seq = ++this.seqLixeira
      const pagina = reiniciar ? 1 : this.paginaLixeira + 1
      this.carregandoLixeira = true
      try {
        const ret = await api.get('v1/midia/lixeira', {
          params: { ...this.filtroLixeira, page: pagina },
        })
        if (seq !== this.seqLixeira) return
        if (reiniciar) {
          this.limparThumbs()
          this.lixeira = []
        }
        this.lixeira.push(...ret.data.data)
        this.paginaLixeira = pagina
        this.maisLixeira = !!ret.data.mais
        ret.data.data.forEach((m) => this.carregarThumb(m.codmidia))
      } catch (error) {
        if (seq === this.seqLixeira) notificaErro(error, 'Erro ao carregar a lixeira')
      } finally {
        if (seq === this.seqLixeira) this.carregandoLixeira = false
      }
    },

    async carregarThumb(codmidia) {
      if (this.thumbs[codmidia]) return
      try {
        this.thumbs[codmidia] = await blobUrlFromApi(api, urlImagem(codmidia, 'card'), 'image/webp')
      } catch {
        // sem imagem, fica o fundo cinza
      }
    },

    limparThumbs() {
      Object.values(this.thumbs).forEach((url) => URL.revokeObjectURL(url))
      this.thumbs = {}
    },

    // tira a foto da grade (restaurada ou eliminada) e fecha a janela dela
    remover(codmidia) {
      this.lixeira = this.lixeira.filter((m) => m.codmidia !== codmidia)
      if (this.thumbs[codmidia]) {
        URL.revokeObjectURL(this.thumbs[codmidia])
        delete this.thumbs[codmidia]
      }
      if (this.aberta?.codmidia === codmidia) this.fechar()
    },

    async abrir(item) {
      this.fechar()
      this.aberta = item
      try {
        const url = await blobUrlFromApi(api, urlImagem(item.codmidia, 'detalhe'), 'image/webp')
        // fechou ou abriu outra enquanto carregava
        if (this.aberta?.codmidia === item.codmidia) this.imagemAberta = url
        else URL.revokeObjectURL(url)
      } catch {
        // fica a imagem do card
      }
    },

    fechar() {
      if (this.imagemAberta) URL.revokeObjectURL(this.imagemAberta)
      this.imagemAberta = null
      this.aberta = null
    },

    async restaurar(item) {
      if (!item.podeRestaurar || this.restaurando) return
      this.restaurando = item.codmidia
      try {
        await api.delete(`v1/midia/${item.codmidia}/inativo`)
        this.remover(item.codmidia)
        // sem avatar, a restaurada vira a principal da pessoa
        if (item.codpessoa) useAvatarPessoaStore().recarregar(item.codpessoa)
        notificaOk('Foto restaurada')
      } catch (error) {
        notificaErro(error, 'Erro ao restaurar a foto')
      } finally {
        this.restaurando = null
      }
    },

    apagar(item) {
      if (this.apagando) return
      Dialog.create({
        title: 'Eliminar foto',
        message: 'A foto é apagada de vez, sem esperar os 30 dias, e não tem como recuperar.',
        cancel: true,
      }).onOk(async () => {
        this.apagando = item.codmidia
        try {
          await api.delete(`v1/midia/${item.codmidia}`)
          this.remover(item.codmidia)
          notificaOk('Foto eliminada')
        } catch (error) {
          notificaErro(error, 'Erro ao eliminar a foto')
        } finally {
          this.apagando = null
        }
      })
    },
  },
})
