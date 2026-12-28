import { defineStore } from 'pinia'
import { Notify } from 'quasar'
import { api } from 'src/services/api'
import { extrairErro } from 'src/utils/rhFormatters'

// Ponto (TASK-312, TASK-316): o ponto segue o período do RH (tblperiodo), apurado na
// hora com o período aberto. Cada ação devolve o que o servidor respondeu, ou null quando ele
// recusou (a mensagem já foi mostrada).

// Pedido com responseType blob: o erro também chega como Blob, e o extrairErro precisa do JSON
const lerErroBlob = async (error) => {
  const data = error.response?.data
  if (data instanceof Blob) {
    try {
      error.response.data = JSON.parse(await data.text())
    } catch {
      // não era JSON: fica o fallback
    }
  }
  return error
}

const notificaOk = (message) => Notify.create({ type: 'positive', color: 'green-5', message })
const notificaErro = (error, fallback) =>
  Notify.create({ type: 'negative', color: 'red-5', message: extrairErro(error, fallback) })

export const pontoStore = defineStore('ponto', {
  state: () => ({
    periodo: null,
    colaborador: null,
    periodos: null,
    carregando: false,
    salvando: false,
    baixando: false,
  }),

  actions: {
    // Os períodos do RH (tblperiodo), do mais novo para o mais velho; guardados
    async carregarPeriodos(forcar = false) {
      if (this.periodos && !forcar) return this.periodos
      try {
        const ret = await api.get('v1/ponto/periodo')
        this.periodos = ret.data.data
        return this.periodos
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os períodos')
        return null
      }
    },

    // O período de hoje (ou o último cadastrado)
    async periodoAtual() {
      try {
        const ret = await api.get('v1/ponto/periodo/atual')
        return ret.data.data.codperiodo
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o período de hoje')
        return null
      }
    },

    // O ponto do período de todos (para juntar à escala do mês)
    async carregarPeriodo(codperiodo) {
      this.carregando = true
      try {
        const ret = await api.get(`v1/ponto/periodo/${codperiodo}`)
        this.periodo = ret.data.data
        return this.periodo
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o ponto do período')
        return null
      } finally {
        this.carregando = false
      }
    },

    // Só o RH; recusa com a lista de quem falta fechar
    async fechar(codperiodo) {
      this.salvando = true
      try {
        const ret = await api.post(
          `v1/ponto/periodo/${codperiodo}/fechado`,
          {},
          { timeout: 120000 },
        )
        notificaOk('Ponto do período fechado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao fechar o ponto do período')
        return null
      } finally {
        this.salvando = false
      }
    },

    async reabrir(codperiodo) {
      this.salvando = true
      try {
        const ret = await api.delete(`v1/ponto/periodo/${codperiodo}/fechado`)
        notificaOk('Ponto do período reaberto')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao reabrir o ponto do período')
        return null
      } finally {
        this.salvando = false
      }
    },

    // O ponto de um colaborador no período (TASK-379): fechar, reabrir e enviar o espelho
    // para ele assinar, cada um no seu botão
    async acaoColaborador(metodo, codperiodo, codcolaborador, acao, ok, erro) {
      this.salvando = true
      try {
        await api[metodo](`v1/ponto/periodo/${codperiodo}/colaborador/${codcolaborador}/${acao}`)
        notificaOk(ok)
        return true
      } catch (error) {
        notificaErro(error, erro)
        return null
      } finally {
        this.salvando = false
      }
    },

    fecharColaborador(codperiodo, codcolaborador) {
      return this.acaoColaborador(
        'post',
        codperiodo,
        codcolaborador,
        'fechado',
        'Ponto do colaborador fechado',
        'Erro ao fechar o ponto do colaborador',
      )
    },

    reabrirColaborador(codperiodo, codcolaborador) {
      return this.acaoColaborador(
        'delete',
        codperiodo,
        codcolaborador,
        'fechado',
        'Ponto do colaborador reaberto',
        'Erro ao reabrir o ponto do colaborador',
      )
    },

    enviarCiente(codperiodo, codcolaborador) {
      return this.acaoColaborador(
        'post',
        codperiodo,
        codcolaborador,
        'ciente',
        'Espelho enviado para o colaborador assinar',
        'Erro ao enviar o espelho',
      )
    },

    // O dia conferido pelo RH, por unidade: só a marca, não trava nada (TASK-379)
    async conferirDia(codunidadenegocio, data, conferido) {
      this.salvando = true
      try {
        const url = `v1/ponto/unidade/${codunidadenegocio}/dia/${data}/conferido`
        await (conferido ? api.post(url) : api.delete(url))
        notificaOk(conferido ? 'Dia conferido' : 'Dia não está mais conferido')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao marcar o dia')
        return null
      } finally {
        this.salvando = false
      }
    },

    // O AEJ da filial no período: um zip com o arquivo e a assinatura .p7s
    async baixarAej(codperiodo, codfilial) {
      this.baixando = true
      try {
        const ret = await api.get(`v1/ponto/periodo/${codperiodo}/aej/${codfilial}`, {
          responseType: 'blob',
          timeout: 120000,
        })
        const nome =
          /filename="?([^";]+)"?/.exec(ret.headers['content-disposition'] || '')?.[1] ||
          `AEJ-${codperiodo}-${codfilial}.zip`
        const url = URL.createObjectURL(ret.data)
        const a = document.createElement('a')
        a.href = url
        a.download = nome
        a.click()
        URL.revokeObjectURL(url)
        return true
      } catch (error) {
        notificaErro(await lerErroBlob(error), 'Erro ao gerar o AEJ')
        return null
      } finally {
        this.baixando = false
      }
    },

    async filiaisRelatorio(codperiodo) {
      try {
        const ret = await api.get(`v1/ponto/periodo/${codperiodo}/relatorio`)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar as filiais')
        return null
      }
    },

    // A escala e o ponto do colaborador no período; o próprio colaborador vê sem as decisões
    async carregarColaborador(codperiodo, codcolaborador) {
      this.carregando = true
      try {
        const ret = await api.get(`v1/ponto/periodo/${codperiodo}/colaborador/${codcolaborador}`)
        this.colaborador = ret.data.data
        return this.colaborador
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o ponto')
        return null
      } finally {
        this.carregando = false
      }
    },

    // O colaborador de quem está logado
    async meu() {
      try {
        const ret = await api.get('v1/ponto/meu')
        return ret.data.data.codcolaborador
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o seu cadastro de colaborador')
        return null
      }
    },

    // A batida que faltou, com o motivo; batida = 'YYYY-MM-DD HH:mm'
    async incluirBatida(codcolaborador, batida, motivo) {
      this.salvando = true
      try {
        const ret = await api.post('v1/ponto/batida', { codcolaborador, batida, motivo })
        notificaOk('Batida incluída')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao incluir a batida')
        return null
      } finally {
        this.salvando = false
      }
    },

    // Só a incluída se exclui; a do relógio se desconsidera
    async excluirBatida(codbatida) {
      this.salvando = true
      try {
        await api.delete(`v1/ponto/batida/${codbatida}`)
        notificaOk('Batida excluída')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao excluir a batida')
        return null
      } finally {
        this.salvando = false
      }
    },

    // A incluída muda de hora ou de motivo (TASK-336); batida = 'YYYY-MM-DD HH:mm'
    async alterarBatida(codbatida, batida, motivo) {
      this.salvando = true
      try {
        const ret = await api.put(`v1/ponto/batida/${codbatida}`, { batida, motivo })
        notificaOk('Batida alterada')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao alterar a batida')
        return null
      } finally {
        this.salvando = false
      }
    },

    // O dia do ponto da batida (TASK-339): o dia dela ou o anterior; data = 'YYYY-MM-DD'
    async mudarDiaBatida(codbatida, data) {
      this.salvando = true
      try {
        const ret = await api.put(`v1/ponto/batida/${codbatida}/dia`, { data })
        notificaOk('Batida passada para outro dia')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao mudar o dia da batida')
        return null
      } finally {
        this.salvando = false
      }
    },

    // desconsiderada: true (não vale, com motivo), false (entre as repetidas, vale
    // esta) ou null (volta ao automático)
    async tratarBatida(codbatida, desconsiderada, motivo = null) {
      this.salvando = true
      try {
        const ret = await api.put(`v1/ponto/batida/${codbatida}/tratamento`, {
          desconsiderada,
          motivo,
        })
        notificaOk(desconsiderada === true ? 'Batida desconsiderada' : 'Batida considerada')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao tratar a batida')
        return null
      } finally {
        this.salvando = false
      }
    },

    // --- decisões do dia ---

    // Domingo ou feriado trabalhado: 'P' paga, 'F' folga a mais, null desfaz
    async compensacao(codpontodia, compensacao) {
      this.salvando = true
      try {
        const ret = await api.put(`v1/ponto/dia/${codpontodia}/compensacao`, {
          compensacao,
        })
        notificaOk(
          compensacao === 'P'
            ? 'Marcado como Paga'
            : compensacao === 'F'
              ? 'Marcado como Folga'
              : 'Desfeito',
        )
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao marcar Paga ou Folga')
        return null
      } finally {
        this.salvando = false
      }
    },

    // Na folga a mais, o domingo ou feriado que ela compensa (null desfaz)
    async compensada(codpontodia, codpontodiacompensada) {
      this.salvando = true
      try {
        const ret = await api.put(`v1/ponto/dia/${codpontodia}/compensada`, {
          codpontodiacompensada,
        })
        notificaOk(codpontodiacompensada ? 'Folga a mais marcada' : 'Desfeito')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao marcar a folga a mais')
        return null
      } finally {
        this.salvando = false
      }
    },

    // Diária de CLT com batida: 'D' horas na diária, 'P' no ponto, null desfaz
    async diaria(coddiaria, ponto) {
      this.salvando = true
      try {
        const ret = await api.put(`v1/ponto/diaria/${coddiaria}/ponto`, { ponto })
        notificaOk(
          ponto === 'D' ? 'Horas na diária' : ponto === 'P' ? 'Horas no ponto' : 'Desfeito',
        )
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao decidir a diária')
        return null
      } finally {
        this.salvando = false
      }
    },

    // o dia desconta (true) ou não desconta (false) o DSR da semana (TASK-375)
    async dsr(codcolaborador, data, desconta) {
      this.salvando = true
      try {
        const ret = await api.put('v1/ponto/dsr', { codcolaborador, data, desconta })
        notificaOk(desconta ? 'Desconta o DSR' : 'Não desconta o DSR')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao decidir o DSR')
        return null
      } finally {
        this.salvando = false
      }
    },

    // o dia volta ao que o ponto marcou para o DSR
    async desfazerDsr(codcolaborador, data) {
      this.salvando = true
      try {
        await api.delete(`v1/ponto/dsr/${codcolaborador}/${data}`)
        notificaOk('Voltou ao que o ponto marcou')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao desfazer o DSR')
        return null
      } finally {
        this.salvando = false
      }
    },

    // a ocorrência do dia que o RH ignora (true) ou volta a valer (false) (TASK-375)
    async ignorarOcorrencia(codcolaborador, data, ocorrencia, ignora) {
      this.salvando = true
      try {
        const url = `v1/ponto/colaborador/${codcolaborador}/dia/${data}/ocorrencia/${ocorrencia}/ignorada`
        await (ignora ? api.post(url) : api.delete(url))
        notificaOk(ignora ? 'Ocorrência ignorada' : 'A ocorrência voltou a valer')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao decidir a ocorrência')
        return null
      } finally {
        this.salvando = false
      }
    },

    // --- a correção das contas do dia pelo RH (TASK-336, TASK-339) ---

    // a carga do dia em minutos e os totalizadores: [{ totalizador, percentual, minutos }]
    async corrigirContas(codcolaborador, data, carga, totalizadores) {
      this.salvando = true
      try {
        await api.put('v1/ponto/correcao', { codcolaborador, data, carga, totalizadores })
        notificaOk('Contas do dia corrigidas')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao corrigir as contas do dia')
        return null
      } finally {
        this.salvando = false
      }
    },

    // volta à conta do ponto
    async desfazerCorrecao(codcolaborador, data) {
      this.salvando = true
      try {
        await api.delete(`v1/ponto/correcao/${codcolaborador}/${data}`)
        notificaOk('Voltou à conta do ponto')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao voltar à conta do ponto')
        return null
      } finally {
        this.salvando = false
      }
    },

    // --- banco de horas (por colaborador, fechado quando o RH quiser) ---

    // O saldo de hoje, para o card da tela da pessoa
    async banco(codcolaborador) {
      try {
        const ret = await api.get(`v1/ponto/colaborador/${codcolaborador}/banco`)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o banco de horas')
        return null
      }
    },

    // tipo 'I' saldo inicial ou 'A' ajuste; minutos com sinal
    async lancarBanco(codcolaborador, data, tipo, minutos, motivo) {
      this.salvando = true
      try {
        const ret = await api.post('v1/ponto/banco', {
          codcolaborador,
          data,
          tipo,
          minutos,
          motivo,
        })
        notificaOk(tipo === 'I' ? 'Saldo inicial lançado' : 'Ajuste lançado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao lançar no banco de horas')
        return null
      } finally {
        this.salvando = false
      }
    },

    async excluirBanco(codbancohoras) {
      this.salvando = true
      try {
        await api.delete(`v1/ponto/banco/${codbancohoras}`)
        notificaOk('Lançamento excluído')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao excluir o lançamento')
        return null
      } finally {
        this.salvando = false
      }
    },

    // Fecha o banco na data (fim de período fechado ou rescisão). Saldo negativo:
    // 'D' desconta na folha, 'S' passa para o banco seguinte
    async fecharBanco(codcolaborador, data, negativo = null) {
      this.salvando = true
      try {
        const ret = await api.post('v1/ponto/banco/fechamento', { codcolaborador, data, negativo })
        notificaOk('Banco de horas fechado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao fechar o banco de horas')
        return null
      } finally {
        this.salvando = false
      }
    },

    async desfazerBanco(codbancohoras) {
      this.salvando = true
      try {
        await api.delete(`v1/ponto/banco/fechamento/${codbancohoras}`)
        notificaOk('Fechamento do banco desfeito')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao desfazer o fechamento do banco')
        return null
      } finally {
        this.salvando = false
      }
    },

    // --- convenção coletiva (RH) ---

    async convencoes() {
      try {
        const ret = await api.get('v1/ponto/convencao')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar as convenções')
        return null
      }
    },

    async salvarConvencao(codconvencao, dados) {
      this.salvando = true
      try {
        const ret = codconvencao
          ? await api.put(`v1/ponto/convencao/${codconvencao}`, dados)
          : await api.post('v1/ponto/convencao', dados)
        notificaOk('Convenção salva')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao salvar a convenção')
        return null
      } finally {
        this.salvando = false
      }
    },

    async excluirConvencao(codconvencao) {
      this.salvando = true
      try {
        await api.delete(`v1/ponto/convencao/${codconvencao}`)
        notificaOk('Convenção excluída')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao excluir a convenção')
        return null
      } finally {
        this.salvando = false
      }
    },

    // --- atestados e abonos ---

    async atestados(codcolaborador) {
      try {
        const ret = await api.get(`v1/ponto/colaborador/${codcolaborador}/atestado`)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar os atestados')
        return null
      }
    },

    // dados: os campos do atestado; arquivo: a foto ou o PDF (File), opcional
    async salvarAtestado(codatestado, dados, arquivo) {
      const form = new FormData()
      for (const [k, v] of Object.entries(dados)) {
        if (v !== null && v !== undefined && v !== '') form.append(k, v)
      }
      if (arquivo) form.append('arquivo', arquivo)
      this.salvando = true
      try {
        // Sem o multipart, o Content-Type json padrão da instância faz o axios
        // converter o FormData em JSON e o arquivo não chega.
        const ret = await api.post(
          codatestado ? `v1/ponto/atestado/${codatestado}` : 'v1/ponto/atestado',
          form,
          { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 60000 },
        )
        notificaOk(dados.tipo === 'abono' ? 'Abono salvo' : 'Atestado salvo')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao salvar o atestado')
        return null
      } finally {
        this.salvando = false
      }
    },

    async excluirAtestado(codatestado) {
      try {
        await api.delete(`v1/ponto/atestado/${codatestado}`)
        notificaOk('Atestado excluído')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao excluir o atestado')
        return null
      }
    },

    // A foto ou o PDF do atestado, a qualquer hora, mesmo com o período fechado
    async anexarArquivoAtestado(codatestado, arquivo) {
      const form = new FormData()
      form.append('arquivo', arquivo)
      this.salvando = true
      try {
        const ret = await api.post(`v1/ponto/atestado/${codatestado}/arquivo`, form, {
          headers: { 'Content-Type': 'multipart/form-data' },
          timeout: 60000,
        })
        notificaOk('Documento anexado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao anexar o documento')
        return null
      } finally {
        this.salvando = false
      }
    },

    // A foto ou o PDF numa aba nova
    async abrirArquivoAtestado(codatestado) {
      try {
        const ret = await api.get(`v1/ponto/atestado/${codatestado}/arquivo`, {
          responseType: 'blob',
        })
        window.open(URL.createObjectURL(ret.data), '_blank')
      } catch (error) {
        notificaErro(await lerErroBlob(error), 'Erro ao abrir o documento do atestado')
      }
    },

    // --- gestações ---

    async gestacoes(codcolaborador) {
      try {
        const ret = await api.get(`v1/ponto/colaborador/${codcolaborador}/gestacao`)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar as gestações')
        return null
      }
    },

    async salvarGestacao(codgestacao, dados) {
      this.salvando = true
      try {
        const ret = codgestacao
          ? await api.put(`v1/ponto/gestacao/${codgestacao}`, dados)
          : await api.post('v1/ponto/gestacao', dados)
        notificaOk('Gestação salva')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao salvar a gestação')
        return null
      } finally {
        this.salvando = false
      }
    },

    async excluirGestacao(codgestacao) {
      try {
        await api.delete(`v1/ponto/gestacao/${codgestacao}`)
        notificaOk('Gestação excluída')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao excluir a gestação')
        return null
      }
    },

    // --- ciente do espelho ---

    async ciente(codpontociente) {
      try {
        const ret = await api.get(`v1/ponto/ciente/${codpontociente}`)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o ciente')
        return null
      }
    },

    async assinarCiente(codpontociente, assinatura) {
      this.salvando = true
      try {
        const ret = await api.post(`v1/ponto/ciente/${codpontociente}/assinatura`, { assinatura })
        notificaOk('Ciente assinado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao assinar o ciente')
        return null
      } finally {
        this.salvando = false
      }
    },
  },
})
