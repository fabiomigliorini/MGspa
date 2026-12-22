import { defineStore } from 'pinia'
import { Notify } from 'quasar'
import { api } from 'src/services/api'
import { extrairErro } from 'src/utils/rhFormatters'
import { formataData } from '@components/formatters'

// Relógios de ponto e batidas importadas (TASK-307). Cada ação devolve o que o
// servidor respondeu, ou null quando ele recusou (a mensagem já foi mostrada).

const notificaOk = (message) => Notify.create({ type: 'positive', color: 'green-5', message })
const notificaErro = (error, fallback) =>
  Notify.create({ type: 'negative', color: 'red-5', message: extrairErro(error, fallback) })

// O relógio entrega o arquivo devagar: a importação espera até 5 minutos
const TIMEOUT_IMPORTACAO = 300000

export const relogioPontoStore = defineStore('relogioPonto', {
  state: () => ({
    dia: null,
    carregando: false,
    salvando: false,
  }),

  actions: {
    async carregarDia(data) {
      this.carregando = true
      try {
        const ret = await api.get(`v1/relogio-ponto/dia/${data}`)
        this.dia = ret.data.data
        return this.dia
      } catch (error) {
        notificaErro(error, 'Erro ao carregar as batidas do dia')
        return null
      } finally {
        this.carregando = false
      }
    },

    async salvar(dados) {
      this.salvando = true
      try {
        const ret = dados.codrelogioponto
          ? await api.put(`v1/relogio-ponto/${dados.codrelogioponto}`, dados)
          : await api.post('v1/relogio-ponto', dados)
        notificaOk('Relógio salvo')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao salvar o relógio')
        return null
      } finally {
        this.salvando = false
      }
    },

    // Inativo, o relógio sai da importação agendada e da confirmação das folgas
    async inativar(codrelogioponto) {
      try {
        const ret = await api.post(`v1/relogio-ponto/${codrelogioponto}/inativo`)
        notificaOk('Relógio inativado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao inativar o relógio')
        return null
      }
    },

    async ativar(codrelogioponto) {
      try {
        const ret = await api.delete(`v1/relogio-ponto/${codrelogioponto}/inativo`)
        notificaOk('Relógio ativado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao ativar o relógio')
        return null
      }
    },

    async importar(codrelogioponto, desde) {
      this.salvando = true
      try {
        const ret = await api.post(
          `v1/relogio-ponto/${codrelogioponto}/importacao`,
          { desde },
          { timeout: TIMEOUT_IMPORTACAO },
        )
        const r = ret.data.data
        notificaOk(
          `${r.lidas} batidas lidas do relógio, ${r.novas} novas` +
            (r.antigas ? `, ${r.antigas} de antes do início do ponto ignoradas` : '') +
            (r.empregados ? `, ${r.empregados} no cadastro de empregados` : ''),
        )
        return r
      } catch (error) {
        notificaErro(error, 'Erro ao importar as batidas')
        return null
      } finally {
        this.salvando = false
      }
    },

    // As batidas sem colaborador de todos os relógios que agora casam pelo PIS ou pelo
    // Número do ponto, depois de o RH corrigir o cadastro (TASK-357)
    async religar() {
      this.salvando = true
      try {
        const ret = await api.post(
          'v1/relogio-ponto/religacao',
          {},
          { timeout: TIMEOUT_IMPORTACAO },
        )
        const { ligadas, restam, desde } = ret.data.data
        const resolvidas =
          ligadas === 0
            ? 'Nenhuma batida resolvida'
            : ligadas === 1
              ? '1 batida resolvida'
              : `${ligadas} batidas resolvidas`
        const sobraram =
          restam === 0
            ? 'nenhuma ficou com erro'
            : restam === 1
              ? 'sobrou 1 com erro'
              : `sobraram ${restam} com erro`
        notificaOk(`${resolvidas}; ${sobraram} desde ${formataData(desde, 0)}`)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao ligar as batidas sem colaborador')
        return null
      } finally {
        this.salvando = false
      }
    },

    // --- o cadastro dos colaboradores nos relógios, no lugar do Secullum (TASK-358) ---

    // O que falta fazer nos relógios e no cadastro, uma linha por pessoa
    async sincronizacao() {
      try {
        const ret = await api.get('v1/relogio-ponto/sincronizacao', { timeout: TIMEOUT_IMPORTACAO })
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao ler os relógios')
        return null
      }
    },

    // O PIS e o Número Ponto que vêm do relógio, ou o número padrão. O erro vira aviso.
    async gravarCadastro(codcolaborador, dados) {
      try {
        await api.post(`v1/relogio-ponto/cadastro/${codcolaborador}`, dados)
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao gravar no cadastro')
        return false
      }
    },

    // Um colaborador para o relógio. O erro vira aviso e a sincronização segue.
    async incluirColaborador(codrelogioponto, codcolaborador) {
      try {
        const ret = await api.post(
          `v1/relogio-ponto/${codrelogioponto}/colaborador/${codcolaborador}`,
          {},
          { timeout: 120000 },
        )
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao mandar o colaborador para o relógio')
        return null
      }
    },

    // Troca no relógio o PIS errado (o que a sincronização mostrou) pelo do cadastro
    async trocarPis(codrelogioponto, codcolaborador, pis) {
      try {
        const ret = await api.post(
          `v1/relogio-ponto/${codrelogioponto}/colaborador/${codcolaborador}/troca`,
          { pis },
          { timeout: 120000 },
        )
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao trocar o PIS no relógio')
        return null
      }
    },

    // Os arquivos gerados no Secullum (TASK-86). Sem o multipart, o Content-Type
    // json padrão da instância faz o axios converter o FormData em JSON e os arquivos não chegam.
    async importarArquivos(codrelogioponto, arquivos) {
      this.salvando = true
      const dados = new FormData()
      arquivos.forEach((a) => dados.append('arquivos[]', a))
      try {
        const ret = await api.post(`v1/relogio-ponto/${codrelogioponto}/arquivo`, dados, {
          headers: { 'Content-Type': 'multipart/form-data' },
          timeout: 60000,
        })
        const r = ret.data.data
        notificaOk(
          `${r.lidas} batidas nos arquivos, ${r.novas} novas` +
            (r.manuais ? `, ${r.manuais} manuais ignoradas` : '') +
            (r.antigas ? `, ${r.antigas} de antes do início do ponto ignoradas` : '') +
            (r.repetidas ? `, ${r.repetidas} já importadas pelo AFD` : ''),
        )
        return r
      } catch (error) {
        notificaErro(error, 'Erro ao importar os arquivos')
        return null
      } finally {
        this.salvando = false
      }
    },
  },
})
