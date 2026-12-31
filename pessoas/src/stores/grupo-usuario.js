import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

// a última busca pedida: resposta de uma anterior é descartada
let ultimoPedido = 0

export const grupoUsuarioStore = defineStore('grupo-usuario', {
  state: () => ({
    grupoUsuarios: [],
    // se a rolagem ainda tem o que buscar
    temMaisGrupos: false,
    detalheGrupoUsuarios: [],
    filtroGrupoUsuarioPesquisa: {
      grupo: null,
      page: 1,
      inativo: 1,
    },
    dialogGrupoUsuario: false,
    formGrupoUsuario: {},
  }),

  actions: {
    async getGrupoUsuarioDetalhes(codgrupousuario) {
      this.detalheGrupoUsuarios = []
      const ret = await api.get('v1/grupo-usuario/' + codgrupousuario)
      this.detalheGrupoUsuarios = ret.data.data
      return ret
    },

    // as filiais do usuário no grupo aberto (TASK-360), pela rota da janela do grupo no detalhe do
    // usuário; sem nenhuma, ele sai do grupo. Recarrega o detalhe sem apagar a tela.
    async usuarioFiliais(codusuario, filiais) {
      const codgrupousuario = this.detalheGrupoUsuarios.codgrupousuario
      await api.put('v1/usuario/' + codusuario + '/grupo/' + codgrupousuario, { filiais })
      const ret = await api.get('v1/grupo-usuario/' + codgrupousuario)
      this.detalheGrupoUsuarios = ret.data.data
      this.atualizarNaLista(ret.data.data)
    },

    // proxima: a página seguinte da rolagem; sem ela, a lista do começo
    async todosGruposUsuarios(proxima = false) {
      const pedido = ++ultimoPedido
      const page = proxima ? this.filtroGrupoUsuarioPesquisa.page + 1 : 1
      if (!proxima) this.temMaisGrupos = false
      try {
        const ret = await api.get('v1/grupo-usuario/todos', {
          params: { ...this.filtroGrupoUsuarioPesquisa, page },
        })
        // resposta de um filtro que já mudou não entra na lista
        if (pedido !== ultimoPedido) return
        this.grupoUsuarios = proxima ? [...this.grupoUsuarios, ...ret.data.data] : ret.data.data
        this.filtroGrupoUsuarioPesquisa.page = page
        this.temMaisGrupos = temMais(ret.data)
      } catch (error) {
        if (pedido === ultimoPedido) this.temMaisGrupos = false
        throw error
      }
    },

    // async getGrupoUsuarios() {
    //   const ret = await api.get('v1/grupo-usuario');
    //   return ret;
    // },

    // O grupo alterado volta pra listagem também, senão ela fica com o nome/status velho
    atualizarNaLista(grupo) {
      const index = this.grupoUsuarios.findIndex((g) => g.codgrupousuario === grupo.codgrupousuario)
      if (index !== -1) {
        this.grupoUsuarios[index] = grupo
      }
    },

    novoGrupo() {
      this.formGrupoUsuario = { grupousuario: null, observacoes: null }
      this.dialogGrupoUsuario = true
    },

    editarGrupo() {
      this.formGrupoUsuario = {
        codgrupousuario: this.detalheGrupoUsuarios.codgrupousuario,
        grupousuario: this.detalheGrupoUsuarios.grupousuario,
        observacoes: this.detalheGrupoUsuarios.observacoes,
      }
      this.dialogGrupoUsuario = true
    },

    async salvarGrupo() {
      const model = this.formGrupoUsuario
      if (!model.codgrupousuario) {
        const ret = await api.post('v1/grupo-usuario', model)
        this.grupoUsuarios.unshift(ret.data.data)
        return ret
      }
      const ret = await api.put('v1/grupo-usuario/' + model.codgrupousuario + '/alterar', model)
      this.detalheGrupoUsuarios = ret.data.data
      this.atualizarNaLista(ret.data.data)
      return ret
    },

    async getFilial() {
      const ret = await api.get('v1/filial')
      return ret
    },

    async excluir(codgrupousuario) {
      const ret = await api.delete('v1/grupo-usuario/' + codgrupousuario)
      this.grupoUsuarios = this.grupoUsuarios.filter((g) => g.codgrupousuario !== codgrupousuario)
      return ret
    },

    async ativar(codusuario) {
      const ret = await api.delete('v1/grupo-usuario/' + codusuario + '/inativo')
      this.detalheGrupoUsuarios = ret.data.data
      this.atualizarNaLista(ret.data.data)
      return ret
    },

    async inativar(codusuario) {
      const ret = await api.post('v1/grupo-usuario/' + codusuario + '/inativo')
      this.detalheGrupoUsuarios = ret.data.data
      this.atualizarNaLista(ret.data.data)
      return ret
    },
  },
})
