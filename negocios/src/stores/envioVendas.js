import { defineStore } from 'pinia'
import { api } from 'src/services/api'
import { db } from 'boot/db'
import { formataDataRecente, formataNumero } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import { negocioStore, faltaReceber } from 'stores/negocio'
import { sincronizacaoStore } from 'stores/sincronizacao'

// As vendas que ficaram só no aparelho, sem login ou sem internet (TASK-383): sobem quando alguém
// entra, e a que já foi recebida é fechada em seguida, em nome de quem entrou. Uma por vez; o erro
// de uma não para as outras. A janela (DialogEnvioVendas) mostra o andamento de cada uma.
const TRAVA = 'envio-vendas'
const VALORES = ['valortotal', 'valordesconto', 'valorprodutos', 'valorjuros', 'valoroutras']

const temConteudo = (neg) =>
  (neg.itens ?? []).some((i) => !i.inativo) || (neg.vales ?? []).some((v) => !v.inativo)

// o que a pessoa mexeu na venda, sem o que o próprio envio grava
const conteudo = (neg) => JSON.stringify({ ...neg, codnegocio: null, sincronizado: null })

// sem resposta do servidor ou com o login recusado: não adianta tentar as outras. Recusado, a
// janela de login abre e o envio recomeça quando a pessoa entra
const motivoDeParar = (error) => {
  if (error?.isAxiosError && !error.response) return 'sem conexão'
  if (error?.response?.status === 401) return 'entre de novo'
  return null
}

export const envioVendasStore = defineStore('envioVendas', {
  state: () => ({
    dialog: false,
    rodando: false,
    // { uuid, titulo, criacao, valor, estado: espera | rodando | certo | erro, texto }
    vendas: [],
  }),

  actions: {
    // `discreto`: ninguém acabou de entrar (abertura do app, conexão que voltou); a janela só
    // aparece se o servidor responder. `menos`: a venda da tela, que está em uso
    async enviar({ discreto = false, menos = null } = {}) {
      if (this.rodando) return
      this.rodando = true
      try {
        // uma aba por vez
        if (navigator.locks) {
          await navigator.locks.request(TRAVA, { ifAvailable: true }, async (trava) => {
            if (trava) await this.enviarPendentes(discreto, menos)
          })
        } else {
          await this.enviarPendentes(discreto, menos)
        }
      } finally {
        this.rodando = false
      }
    },

    async enviarPendentes(discreto, menos) {
      const sSinc = sincronizacaoStore()
      if (!sSinc.pdv.coddispositivoperfil || sSinc.pdv.inativo || !sSinc.fazNegocio) return

      const abertas = await db.negocio
        .where('[codnegociostatus+coddispositivoperfil]')
        .equals([1, sSinc.pdv.coddispositivoperfil])
        .sortBy('criacao')
      const pendentes = abertas.filter(
        (neg) => !neg.sincronizado && neg.uuid !== menos && temConteudo(neg),
      )
      if (!pendentes.length) return

      this.vendas = pendentes.map((neg) => ({
        uuid: neg.uuid,
        titulo: (neg.codpessoa != 1 && neg.fantasia) || neg.naturezaoperacao || 'Venda',
        criacao: formataDataRecente(neg.criacao),
        valor: neg.valortotal,
        estado: 'espera',
        texto: 'Esperando',
      }))
      this.dialog = !discreto

      let parou = null
      for (const [i, neg] of pendentes.entries()) {
        const venda = this.vendas[i]
        if (parou) {
          Object.assign(venda, { estado: 'erro', texto: `Não enviada: ${parou}` })
          continue
        }
        parou = await this.enviarVenda(neg.uuid, venda)
        if (!parou) this.dialog = true
      }
      await negocioStore().atualizarListagem()
    },

    // devolve o motivo de parar o envio, ou null para seguir com a próxima
    async enviarVenda(uuid, venda) {
      const sSinc = sincronizacaoStore()
      const sNegocio = negocioStore()
      Object.assign(venda, { estado: 'rodando', texto: 'Enviando...' })

      // a venda pode ter mudado (outra aba) enquanto as anteriores subiam: vale a de agora
      const neg = await db.negocio.get(uuid)
      if (!neg || neg.sincronizado || neg.codnegociostatus != 1) {
        Object.assign(venda, { estado: 'certo', texto: 'Já estava enviada' })
        return null
      }
      venda.valor = neg.valortotal

      let codnegocio
      try {
        const { data } = await api.put('/v1/pdv/negocio', { negocio: neg })
        const ret = data.data
        codnegocio = ret.codnegocio
        const confere = VALORES.every((campo) => neg[campo] == ret[campo])
        // mexida durante o envio: o que subiu já é velho, continua pendente
        const agora = await db.negocio.get(neg.uuid)
        if (conteudo(agora) !== conteudo(neg)) {
          await db.negocio.update(neg.uuid, { codnegocio })
          Object.assign(venda, {
            estado: 'erro',
            texto: 'Alterada durante o envio: abra e confira',
          })
          return null
        }
        const mudou = { codnegocio, sincronizado: confere }
        await db.negocio.update(neg.uuid, mudou)
        if (sNegocio.negocio?.uuid === neg.uuid) Object.assign(sNegocio.negocio, mudou)
        if (!confere) {
          Object.assign(venda, {
            estado: 'erro',
            texto: 'Enviada, mas os valores não conferem com os do servidor: abra e confira',
          })
          return null
        }
      } catch (error) {
        console.log(error)
        const parar = motivoDeParar(error)
        Object.assign(venda, {
          estado: 'erro',
          texto: `Não enviada: ${parar ?? extrairErro(error, 'erro no servidor')}`,
        })
        return parar
      }

      // só fecha a que já foi recebida por inteiro; o resto continua em aberto para quem opera
      const motivo = this.motivoParaNaoFechar(neg, sSinc)
      if (motivo) {
        Object.assign(venda, { estado: 'certo', texto: motivo })
        return null
      }

      venda.texto = 'Fechando...'
      try {
        const { data } = await api.post(`/v1/pdv/negocio/${codnegocio}/fechar`, {
          impressora: sNegocio.padrao.codimpressora,
        })
        if (sNegocio.negocio?.uuid === neg.uuid) {
          await sNegocio.atualizarNegocioPeloObjeto(data.data, true)
        } else {
          await db.negocio.put(data.data)
          sNegocio.adicionarUltimo(data.data)
        }
        Object.assign(venda, { estado: 'certo', texto: 'Enviada e fechada' })
        return null
      } catch (error) {
        console.log(error)
        const parar = motivoDeParar(error)
        Object.assign(venda, {
          estado: 'erro',
          texto: parar
            ? 'Enviada, mas o servidor não respondeu ao fechar: abra e confira'
            : `Enviada, mas não fechou: ${extrairErro(error, 'erro no servidor')}`,
        })
        return parar
      }
    },

    motivoParaNaoFechar(neg, sSinc) {
      if (!sSinc.vende) return 'Enviada'
      if (neg.reabertura) return 'Enviada. Reaberta: feche com F3'
      if (!neg.financeiro) return 'Enviada. Continua em aberto: feche com F3'
      const falta = faltaReceber(neg)
      if (falta > 0) return `Enviada. Continua em aberto: falta receber R$ ${formataNumero(falta)}`
      return null
    },
  },
})
