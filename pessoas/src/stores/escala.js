import { defineStore } from 'pinia'
import { Notify } from 'quasar'
import { api } from 'src/services/api'
import { extrairErro } from 'src/utils/rhFormatters'
import { abrirPdf } from '@components/abrirPdf'

// Escala de folgas 5x2 (doc-10): mês → semana → dia, o dia de cada colaborador,
// rodízio, ciente e diárias. Cada ação devolve o que o servidor respondeu, ou
// null quando ele recusou (a mensagem já foi mostrada).

const notificaOk = (message) => Notify.create({ type: 'positive', color: 'green-5', message })
const notificaErro = (error, fallback) =>
  Notify.create({ type: 'negative', color: 'red-5', message: extrairErro(error, fallback) })

export const escalaStore = defineStore('escala', {
  state: () => ({
    mes: null,
    semana: null,
    dia: null,
    carregando: false,
    salvando: false,
  }),

  actions: {
    async pedir(fn, fallback, ok = null) {
      this.salvando = true
      try {
        const ret = await fn()
        if (ok) notificaOk(ok)
        return ret.data.data ?? ret.data
      } catch (error) {
        notificaErro(error, fallback)
        return null
      } finally {
        this.salvando = false
      }
    },

    async ler(fn, fallback) {
      try {
        const ret = await fn()
        return ret.data.data
      } catch (error) {
        notificaErro(error, fallback)
        return null
      }
    },

    // --- os três degraus ---

    // O mês da escala é o período do RH, de 26 a 25 (TASK-316)
    async carregarMes(codperiodo) {
      this.carregando = true
      try {
        this.mes = await this.ler(
          () => api.get(`v1/escala/periodo/${codperiodo}`),
          'Erro ao carregar a escala do mês',
        )
        return this.mes
      } finally {
        this.carregando = false
      }
    },

    async carregarSemana(inicio) {
      this.carregando = true
      try {
        this.semana = await this.ler(
          () => api.get(`v1/escala/semana/${inicio}`),
          'Erro ao carregar a escala da semana',
        )
        return this.semana
      } finally {
        this.carregando = false
      }
    },

    async carregarDia(data) {
      this.carregando = true
      try {
        this.dia = await this.ler(
          () => api.get(`v1/escala/dia/${data}`),
          'Erro ao carregar a escala do dia',
        )
        return this.dia
      } finally {
        this.carregando = false
      }
    },

    // --- montar e publicar ---

    montarSemana(codunidadenegocio, inicio, refazer = false) {
      return this.pedir(
        () => api.post('v1/escala/semana/montar', { codunidadenegocio, inicio, refazer }),
        'Erro ao montar o rascunho',
        'Rascunho montado',
      )
    },

    montarMes(codunidadenegocio, codperiodo, inicio) {
      return this.pedir(
        () =>
          api.post(`v1/escala/periodo/${codperiodo}/unidade/${codunidadenegocio}/montar`, {
            inicio,
          }),
        'Erro ao montar o rascunho do mês',
      )
    },

    excluirSemana(codescalasemana) {
      return this.pedir(
        () => api.delete(`v1/escala/semana/${codescalasemana}`),
        'Erro ao apagar o rascunho',
        'Rascunho apagado',
      )
    },

    excluirMes(codunidadenegocio, codperiodo, ate) {
      return this.pedir(
        () =>
          api.delete(`v1/escala/periodo/${codperiodo}/unidade/${codunidadenegocio}/rascunho`, {
            params: { ate },
          }),
        'Erro ao apagar o rascunho do mês',
      )
    },

    publicarSemana(codescalasemana) {
      return this.pedir(
        () => api.post(`v1/escala/semana/${codescalasemana}/publicar`),
        'Erro ao publicar a semana',
        'Semana publicada; o ciente foi pedido a cada colaborador',
      )
    },

    publicarMes(codunidadenegocio, codperiodo) {
      return this.pedir(
        () => api.post(`v1/escala/periodo/${codperiodo}/unidade/${codunidadenegocio}/publicar`),
        'Erro ao publicar o mês',
      )
    },

    // --- o dia de um colaborador ---

    detalheDia(codcolaborador, data) {
      return this.ler(
        () => api.get(`v1/escala/colaborador/${codcolaborador}/dia/${data}`),
        'Erro ao carregar o dia',
      )
    },

    salvarDia(payload) {
      return this.pedir(
        () => api.put('v1/escala/dia', payload),
        'Erro ao salvar o dia',
        'Dia salvo',
      )
    },

    trocar(payload) {
      return this.pedir(
        () => api.post('v1/escala/dia/troca', payload),
        'Erro ao trocar a folga',
        'Folgas trocadas',
      )
    },

    confirmar(codescaladia, confirmada) {
      return this.pedir(
        () => api.post(`v1/escala/dia/${codescaladia}/confirmacao`, { confirmada }),
        'Erro ao confirmar a folga',
        confirmada ? 'Folga confirmada' : 'Marcado: não tirou a folga',
      )
    },

    desconfirmar(codescaladia) {
      return this.pedir(
        () => api.delete(`v1/escala/dia/${codescaladia}/confirmacao`),
        'Erro ao desfazer a confirmação',
      )
    },

    // --- rodízio ---

    rodizio(codcolaborador) {
      return this.ler(
        () => api.get(`v1/escala/colaborador/${codcolaborador}/rodizio`),
        'Erro ao carregar o rodízio',
      )
    },

    // tela do grupo de rodízio: extrato, fila, trocas e o que a janela do grupo precisa
    grupo(codescalagrupo) {
      return this.ler(
        () => api.get(`v1/escala/grupo/${codescalagrupo}`),
        'Erro ao carregar o grupo de rodízio',
      )
    },

    salvarGrupo(codescalagrupo, payload) {
      return this.pedir(
        () =>
          codescalagrupo
            ? api.put(`v1/escala/grupo/${codescalagrupo}`, payload)
            : api.post('v1/escala/grupo', payload),
        'Erro ao salvar o grupo de rodízio',
        'Grupo de rodízio salvo',
      )
    },

    inativarGrupo(codescalagrupo) {
      return this.pedir(
        () => api.post(`v1/escala/grupo/${codescalagrupo}/inativo`),
        'Erro ao inativar o grupo',
        'Grupo inativado',
      )
    },

    // --- ciente ---

    cientesPendentes() {
      return this.ler(() => api.get('v1/escala/ciente/pendentes'), 'Erro ao carregar os cientes')
    },

    ciente(codescalaciente) {
      return this.ler(
        () => api.get(`v1/escala/ciente/${codescalaciente}`),
        'Erro ao abrir o ciente',
      )
    },

    // o que falta o colaborador assinar, para conferir e assinar de uma vez
    cientesDoColaborador(codcolaborador) {
      return this.ler(
        () => api.get(`v1/escala/colaborador/${codcolaborador}/ciente/pendente`),
        'Erro ao carregar os cientes',
      )
    },

    // uma assinatura só para os cientes de um colaborador
    assinar(cientes, assinatura) {
      return this.pedir(
        () => api.post('v1/escala/ciente/assinatura', { cientes, assinatura }),
        'Erro ao assinar',
        cientes.length === 1 ? 'Ciente assinado' : `${cientes.length} cientes assinados`,
      )
    },

    // Quem não tem cadastro de colaborador recebe 404: a tela mostra o vazio, sem erro.
    async meuPainel() {
      try {
        const ret = await api.get('v1/escala/meu-painel')
        return ret.data.data
      } catch (error) {
        if (error.response?.status === 404) return { semcolaborador: true }
        notificaErro(error, 'Erro ao carregar a sua escala')
        return null
      }
    },

    // --- horário da loja: o padrão e o de uma data ---

    salvarHorarioLoja(codunidadenegocio, dias, abresabado) {
      return this.pedir(
        () => api.put(`v1/escala/unidade/${codunidadenegocio}/horario`, { dias, abresabado }),
        'Erro ao salvar o horário da loja',
        'Horário da loja salvo',
      )
    },

    // O horário da loja na data, no lugar do padrão; no sábado fechado e no domingo, abre a loja
    salvarHorarioLojaData(codunidadenegocio, data, horario) {
      return this.pedir(
        () => api.post('v1/escala/abertura', { codunidadenegocio, data, horario }),
        'Erro ao salvar o horário da loja neste dia',
        'Horário da loja salvo neste dia',
      )
    },

    // Tira o horário da data: volta o padrão; no sábado fechado e no domingo, a loja fecha
    excluirHorarioLojaData(codunidadenegocio, data) {
      return this.pedir(
        () => api.delete(`v1/escala/abertura/${codunidadenegocio}/${data}`),
        'Erro ao tirar o horário da loja deste dia',
        'Horário da loja deste dia tirado',
      )
    },

    // --- cadastros do colaborador ---

    // A tela dos horários padrão: { unidades: [{ …, setores: [{ …, pessoas: [{ …, dias }] }] }] }
    horarios() {
      return this.ler(() => api.get('v1/escala/horario'), 'Erro ao carregar os horários padrão')
    },

    horario(codcolaborador) {
      return this.ler(
        () => api.get(`v1/escala/colaborador/${codcolaborador}/horario`),
        'Erro ao carregar o horário padrão',
      )
    },

    // dias = { 1: [['08:00', '12:00']], ..., 6: [...] }, de segunda a sábado
    salvarHorario(codcolaborador, dias) {
      return this.pedir(
        () => api.put(`v1/escala/colaborador/${codcolaborador}/horario`, { dias }),
        'Erro ao salvar o horário padrão',
        'Horário padrão salvo',
      )
    },

    // Os colegas da unidade, com o horário de cada um: { nome, colegas: [...] }
    colegasHorario(codcolaborador) {
      return this.ler(
        () => api.get(`v1/escala/colaborador/${codcolaborador}/horario/colegas`),
        'Erro ao carregar os colegas',
      )
    },

    copiarHorario(codcolaborador, codcolaboradores) {
      const n = codcolaboradores.length
      return this.pedir(
        () =>
          api.post(`v1/escala/colaborador/${codcolaborador}/horario/copia`, { codcolaboradores }),
        'Erro ao copiar o horário padrão',
        `Horário padrão copiado para ${n} ${n === 1 ? 'colaborador' : 'colaboradores'}`,
      )
    },

    afastamentos(codcolaborador) {
      return this.ler(
        () => api.get(`v1/escala/colaborador/${codcolaborador}/afastamento`),
        'Erro ao carregar os afastamentos',
      )
    },

    salvarAfastamento(codafastamento, payload) {
      return this.pedir(
        () =>
          codafastamento
            ? api.put(`v1/escala/afastamento/${codafastamento}`, payload)
            : api.post('v1/escala/afastamento', payload),
        'Erro ao salvar o afastamento',
        'Afastamento salvo',
      )
    },

    excluirAfastamento(codafastamento) {
      return this.pedir(
        () => api.delete(`v1/escala/afastamento/${codafastamento}`),
        'Erro ao excluir o afastamento',
        'Afastamento excluído',
      )
    },

    // --- diárias ---

    salvarDiaria(coddiaria, payload) {
      return this.pedir(
        () =>
          coddiaria
            ? api.put(`v1/escala/diaria/${coddiaria}`, payload)
            : api.post('v1/escala/diaria', payload),
        'Erro ao salvar a diária',
        'Diária salva',
      )
    },

    excluirDiaria(coddiaria) {
      return this.pedir(
        () => api.delete(`v1/escala/diaria/${coddiaria}`),
        'Erro ao excluir a diária',
        'Diária excluída',
      )
    },

    executarDiaria(coddiaria, percentual) {
      return this.pedir(
        () => api.post(`v1/escala/diaria/${coddiaria}/execucao`, { percentual }),
        'Erro ao lançar a diária',
        'Diária executada; o título a pagar foi gerado',
      )
    },

    desfazerDiaria(coddiaria) {
      return this.pedir(
        () => api.delete(`v1/escala/diaria/${coddiaria}/execucao`),
        'Erro ao desfazer a execução',
        'Execução desfeita; o título foi estornado',
      )
    },

    reciboDiaria(coddiaria) {
      return abrirPdf(
        api,
        `v1/escala/diaria/${coddiaria}/recibo`,
        {},
        { title: 'Recibo da diária' },
      )
    },
  },
})
