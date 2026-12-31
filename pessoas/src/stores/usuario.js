import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { temMais } from '@components/utils/paginacao'

// a última busca pedida: resposta de uma anterior é descartada
let ultimoPedido = 0

export const usuarioStore = defineStore('usuario', {
  state: () => ({
    usuarios: [],
    // se a rolagem ainda tem o que buscar
    temMaisUsuarios: false,
    detalheUsuarios: [],
    // os cards do topo do detalhe: cargo, acessos, criação e a última mudança de permissão
    resumo: null,
    // a cópia de permissões muda os portadores: o card Portadores recarrega quando isto muda
    portadoresAlterados: 0,
    filtroUsuarioPesquisa: {
      usuario: null,
      page: 1,
      inativo: 1,
    },
  }),

  getters: {},

  actions: {
    async getUsuario(codusuario) {
      const ret = await api.get('v1/usuario/' + codusuario + '/detalhes')
      this.detalheUsuarios = ret.data.data
      return ret
    },

    async getResumo(codusuario) {
      const ret = await api.get('v1/usuario/' + codusuario + '/resumo')
      this.resumo = ret.data.data
      return ret
    },

    // proxima: a página seguinte da rolagem; sem ela, a lista do começo
    async todosUsuarios(proxima = false) {
      const pedido = ++ultimoPedido
      const page = proxima ? this.filtroUsuarioPesquisa.page + 1 : 1
      if (!proxima) this.temMaisUsuarios = false
      try {
        const ret = await api.get('v1/usuario/todos', {
          params: { ...this.filtroUsuarioPesquisa, page },
        })
        // resposta de um filtro que já mudou não entra na lista
        if (pedido !== ultimoPedido) return
        this.usuarios = proxima ? [...this.usuarios, ...ret.data.data] : ret.data.data
        this.filtroUsuarioPesquisa.page = page
        this.temMaisUsuarios = temMais(ret.data)
      } catch (error) {
        if (pedido === ultimoPedido) this.temMaisUsuarios = false
        throw error
      }
    },

    async getGrupoUsuarios() {
      const ret = await api.get('v1/grupo-usuario')
      return ret
    },

    async getFilial() {
      const ret = await api.get('v1/filial')
      return ret
    },

    async excluirUsuario(codusuario) {
      const ret = await api.delete('v1/usuario/' + codusuario)
      return ret
    },

    async ativar(codusuario) {
      const ret = await api.delete('v1/usuario/' + codusuario + '/inativo')
      this.detalheUsuarios = ret.data.data
      return ret
    },

    async inativar(codusuario) {
      const ret = await api.post('v1/usuario/' + codusuario + '/inativo')
      this.detalheUsuarios = ret.data.data
      return ret
    },

    async alterarMinhaSenha(payload) {
      const ret = await api.put('v1/usuario/senha', payload)
      return ret
    },

    async alterarSenhaUsuario(codusuario, payload) {
      const ret = await api.put('v1/usuario/' + codusuario + '/senha', payload)
      return ret
    },

    async putUsuario(model) {
      const ret = await api.put('v1/usuario/' + model.codusuario + '/grupos-usuarios', model)
      // a pessoa pode ter mudado, e com ela o cargo
      this.getResumo(model.codusuario)
      return ret
    },

    async postUsuario(model) {
      const ret = await api.post('v1/usuario/criar', model)
      this.usuarios.push(ret.data.data)
      return ret
    },

    // detalhe do usuário: a janela do grupo e o card Portadores (TASK-99)
    async grupoFiliais(codusuario, codgrupousuario, filiais) {
      const ret = await api.put('v1/usuario/' + codusuario + '/grupo/' + codgrupousuario, {
        filiais,
      })
      this.detalheUsuarios = ret.data.data
      this.getResumo(codusuario)
      return ret.data.data
    },

    // copia de outro usuário os grupos, as filiais e os portadores, substituindo; devolve os avisos
    // do que ficou como estava (grupo Administrador, portador de que não é gestor)
    async copiarPermissoes(codusuario, codusuarioorigem) {
      const ret = await api.post('v1/usuario/' + codusuario + '/permissoes/copia', {
        codusuarioorigem,
      })
      this.detalheUsuarios = ret.data.data
      this.portadoresAlterados++
      this.getResumo(codusuario)
      return ret.data.meta?.avisos || []
    },

    // as ativas e as inativas: o usuário que ainda está no grupo numa filial inativa não a perde
    // ao salvar a janela do grupo
    async filiaisDoGrupo() {
      const ret = await api.get('v1/select/filial', { params: { inativos: true } })
      return ret.data
    },

    async portadores(codusuario) {
      const ret = await api.get('v1/usuario/' + codusuario + '/portador')
      return ret.data.data
    },

    async portadorPapel(codusuario, codportador, papel) {
      const ret = await api.put('v1/usuario/' + codusuario + '/portador/' + codportador, { papel })
      this.getResumo(codusuario)
      return ret.data.data
    },

    async portadorTirar(codusuario, codportador) {
      const ret = await api.delete('v1/usuario/' + codusuario + '/portador/' + codportador)
      this.getResumo(codusuario)
      return ret.data.data
    },

    // usuário gerado pelo RH na tela da pessoa física (TASK-99)
    async sugestaoDaPessoa(codpessoa) {
      const ret = await api.get('v1/pessoa/' + codpessoa + '/usuario/sugestao')
      return ret.data.data
    },

    async gerarDaPessoa(codpessoa, model) {
      const ret = await api.post('v1/pessoa/' + codpessoa + '/usuario', model)
      return ret.data.data
    },
  },
})
