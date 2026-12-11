import { defineStore } from 'pinia'
import { Notify } from 'quasar'
import { api } from 'src/services/api'
import { extrairErro } from 'src/utils/rhFormatters'

// Ponto (TASK-312): o ponto do colaborador no mês (26 a 25), apurado na hora com o
// mês aberto. Cada ação devolve o que o servidor respondeu, ou null quando ele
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
    mes: null,
    colaborador: null,
    carregando: false,
    salvando: false,
    baixando: false,
  }),

  actions: {
    async carregarMes(ano, mes) {
      this.carregando = true
      try {
        const ret = await api.get(`v1/ponto/${ano}/${mes}`)
        this.mes = ret.data.data
        return this.mes
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o mês do ponto')
        return null
      } finally {
        this.carregando = false
      }
    },

    // Só o RH; recusa com a lista de quem tem pendência
    async fechar(ano, mes) {
      this.salvando = true
      try {
        const ret = await api.post(`v1/ponto/${ano}/${mes}/fechado`, {}, { timeout: 120000 })
        notificaOk('Mês do ponto fechado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao fechar o mês do ponto')
        return null
      } finally {
        this.salvando = false
      }
    },

    async reabrir(ano, mes) {
      this.salvando = true
      try {
        const ret = await api.delete(`v1/ponto/${ano}/${mes}/fechado`)
        notificaOk('Mês do ponto reaberto')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao reabrir o mês do ponto')
        return null
      } finally {
        this.salvando = false
      }
    },

    // O AEJ da filial no mês: um zip com o arquivo e a assinatura .p7s
    async baixarAej(ano, mes, codfilial) {
      this.baixando = true
      try {
        const ret = await api.get(`v1/ponto/${ano}/${mes}/aej/${codfilial}`, {
          responseType: 'blob',
          timeout: 120000,
        })
        const nome =
          /filename="?([^";]+)"?/.exec(ret.headers['content-disposition'] || '')?.[1] ||
          `AEJ-${ano}-${mes}-${codfilial}.zip`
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

    async filiaisRelatorio(ano, mes) {
      try {
        const ret = await api.get(`v1/ponto/${ano}/${mes}/relatorio`)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar as filiais')
        return null
      }
    },

    async carregarColaborador(ano, mes, codcolaborador) {
      this.carregando = true
      try {
        const ret = await api.get(`v1/ponto/${ano}/${mes}/colaborador/${codcolaborador}`)
        this.colaborador = ret.data.data
        return this.colaborador
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o ponto')
        return null
      } finally {
        this.carregando = false
      }
    },

    // O ponto de quem está logado, só leitura
    async carregarMeu(ano, mes) {
      this.carregando = true
      try {
        const ret = await api.get(`v1/ponto/meu/${ano}/${mes}`)
        this.colaborador = ret.data.data
        return this.colaborador
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o ponto')
        return null
      } finally {
        this.carregando = false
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
    async compensacao(codescaladia, compensacao) {
      this.salvando = true
      try {
        const ret = await api.put(`v1/ponto/escala-dia/${codescaladia}/compensacao`, {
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
    async compensada(codescaladia, codescaladiacompensada) {
      this.salvando = true
      try {
        const ret = await api.put(`v1/ponto/escala-dia/${codescaladia}/compensada`, {
          codescaladiacompensada,
        })
        notificaOk(codescaladiacompensada ? 'Folga a mais marcada' : 'Desfeito')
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

    // DSR da semana: desconta (true) ou mantém (false)
    async dsr(codcolaborador, semana, desconta) {
      this.salvando = true
      try {
        const ret = await api.put('v1/ponto/dsr', { codcolaborador, semana, desconta })
        notificaOk(desconta ? 'DSR descontado' : 'DSR mantido')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao decidir o DSR')
        return null
      } finally {
        this.salvando = false
      }
    },

    async desfazerDsr(codcolaborador, semana) {
      this.salvando = true
      try {
        await api.delete(`v1/ponto/dsr/${codcolaborador}/${semana}`)
        notificaOk('Decisão do DSR desfeita')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao desfazer o DSR')
        return null
      } finally {
        this.salvando = false
      }
    },

    // --- banco de horas ---

    // O banco do semestre de hoje, com os lançamentos
    async banco(codcolaborador) {
      try {
        const ret = await api.get(`v1/ponto/colaborador/${codcolaborador}/banco`)
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao carregar o banco de horas')
        return null
      }
    },

    // Saldo inicial, em minutos com sinal
    async lancarBanco(codcolaborador, data, minutos, motivo) {
      this.salvando = true
      try {
        const ret = await api.post('v1/ponto/banco', { codcolaborador, data, minutos, motivo })
        notificaOk('Saldo inicial lançado')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao lançar o saldo inicial')
        return null
      } finally {
        this.salvando = false
      }
    },

    async excluirBanco(codbancohoras) {
      try {
        await api.delete(`v1/ponto/banco/${codbancohoras}`)
        notificaOk('Saldo inicial excluído')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao excluir o saldo inicial')
        return null
      }
    },

    // Saldo negativo no fim do semestre: 'D' desconta na folha, 'S' passa para o seguinte
    async decidirBanco(codcolaborador, fim, decisao) {
      this.salvando = true
      try {
        const ret = await api.put('v1/ponto/banco/semestre', { codcolaborador, fim, decisao })
        notificaOk(decisao === 'D' ? 'Desconta na folha' : 'Passa para o semestre seguinte')
        return ret.data.data
      } catch (error) {
        notificaErro(error, 'Erro ao decidir o saldo do banco')
        return null
      } finally {
        this.salvando = false
      }
    },

    async desfazerBanco(codcolaborador, fim) {
      this.salvando = true
      try {
        await api.delete(`v1/ponto/banco/semestre/${codcolaborador}/${fim}`)
        notificaOk('Decisão do saldo desfeita')
        return true
      } catch (error) {
        notificaErro(error, 'Erro ao desfazer a decisão do saldo')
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
