<script setup>
import { nextTick } from 'vue'
import {
  formataNumero,
  formataCodigo,
  formataTimestampCompleto,
  formataNumeroNota,
  tempoRelativo,
} from '@components/formatters'
import { Notify } from 'quasar'
import { api } from 'src/services/api'
import MgNotaFiscalAcoes from '@components/MgNotaFiscalAcoes.vue'
import MgNotaFiscalServicoAcoes from '@components/MgNotaFiscalServicoAcoes.vue'
import { negocioStore } from 'stores/negocio'

const sNegocio = negocioStore()

const STATUS_OPTIONS = [
  { label: 'Lançada', value: 'LAN', icon: 'description', color: 'blue-grey' },
  { label: 'Em Digitação', value: 'DIG', icon: 'edit_note', color: 'blue' },
  {
    label: 'Não Autorizada',
    value: 'ERR',
    icon: 'error',
    color: 'deep-orange',
  },
  {
    label: 'Autorizada',
    value: 'AUT',
    icon: 'check_circle',
    color: 'secondary',
  },
  {
    label: 'Cancelada',
    value: 'CAN',
    icon: 'highlight_off',
    color: 'negative',
  },
  { label: 'Inutilizada', value: 'INU', icon: 'block', color: 'warning' },
  { label: 'Denegada', value: 'DEN', icon: 'report', color: 'negative' },
]

const getStatusOption = (status) => {
  return STATUS_OPTIONS.find((opt) => opt.value === status) || STATUS_OPTIONS[0]
}

const urlNotaFiscal = (codnotafiscal) => {
  return process.env.NOTAS_URL + '/nota/' + codnotafiscal
}

const urlNotaServico = (codnotafiscalservico) => {
  return process.env.NOTAS_URL + '/nota-servico/' + codnotafiscalservico
}

// Map de instancias do MgNotaFiscalAcoes por codnotafiscal, para disparar
// o envio da nota recem-criada (fluxo nova -> enviar).
const notaRefs = new Map()
const setNotaRef = (codnotafiscal, el) => {
  if (el) {
    notaRefs.set(codnotafiscal, el)
  } else {
    notaRefs.delete(codnotafiscal)
  }
}

const nova = async (modelo) => {
  try {
    // busca registros na ApI
    const { data } = await api.post(`/v1/pdv/negocio/${sNegocio.negocio.codnegocio}/nota-fiscal`, {
      modelo,
    })
    Notify.create({
      type: 'positive',
      message: 'Nota Fiscal Criada!',
      timeout: 1000, // 1 segundo
      actions: [{ icon: 'close', color: 'white' }],
    })
    sNegocio.negocio.notas = data.data.notas
    sNegocio.salvar(false)
    return data.data.notas.slice(-1)[0]
  } catch (error) {
    console.log(error)
    Notify.create({
      type: 'negative',
      message: error.response?.data?.message || error.message,
      timeout: 3000, // 3 segundos
      actions: [{ icon: 'close', color: 'white' }],
    })
  }
}

// Dispara a emissao da nota recem-criada na instancia correta do componente.
const enviar = async (nota) => {
  if (!nota) {
    return
  }
  await nextTick()
  const comp = notaRefs.get(nota.codnotafiscal)
  if (comp) {
    await comp.emitir()
  }
}

// Atualiza a listagem offline conforme o retorno das acoes do componente.
const onAcao = (acao, nota) => {
  if (acao === 'excluir') {
    const i = sNegocio.negocio.notas.findIndex((n) => n.codnotafiscal == nota.codnotafiscal)
    if (i >= 0) {
      sNegocio.negocio.notas.splice(i, 1)
    }
  } else if (nota) {
    const i = sNegocio.negocio.notas.findIndex((n) => n.codnotafiscal == nota.codnotafiscal)
    if (i >= 0) {
      sNegocio.negocio.notas[i] = nota
    }
  }
  sNegocio.salvar(false)
}

// ---- nota de servico (TASK-292): uma por NBS dos itens de servico do negocio ----

// gera as notas de servico do negocio, em digitacao (como a Nova NFCe/NFe do cabecalho), e
// devolve as que nasceram agora
const novaNfse = async () => {
  const antes = (sNegocio.negocio.notasServico || []).map((n) => n.codnotafiscalservico)
  try {
    const { data } = await api.post(`/v1/pdv/negocio/${sNegocio.negocio.codnegocio}/nota-servico`)
    Notify.create({
      type: 'positive',
      message: 'Nota de Serviço Criada!',
      timeout: 1000,
      actions: [{ icon: 'close', color: 'white' }],
    })
    sNegocio.negocio.notasServico = data.data.notasServico
    sNegocio.salvar(false)
    return data.data.notasServico.filter((n) => !antes.includes(n.codnotafiscalservico))
  } catch (error) {
    console.log(error)
    Notify.create({
      type: 'negative',
      message: error.response?.data?.message || error.message,
      timeout: 3000,
      actions: [{ icon: 'close', color: 'white' }],
    })
    return []
  }
}

// atualiza a lista offline com o retorno das acoes da nota de servico
const onAcaoNfse = (acao, nota) => {
  const lista = sNegocio.negocio.notasServico || []
  const i = lista.findIndex((n) => n.codnotafiscalservico == nota?.codnotafiscalservico)
  if (acao === 'excluir') {
    if (i >= 0) {
      lista.splice(i, 1)
    }
  } else if (nota && i >= 0) {
    lista[i] = nota
  }
  sNegocio.salvar(false)
}

defineExpose({
  nova,
  enviar,
  novaNfse,
})
</script>
<template>
  <div
    class="col-xs-6 col-sm-4 col-md-4 col-lg-3 col-xl-2"
    v-for="nota in sNegocio.negocio.notas"
    :key="nota.codnotafiscal"
  >
    <q-card flat bordered class="full-height column no-wrap">
      <q-item clickable v-ripple :href="urlNotaFiscal(nota.codnotafiscal)" target="_blank">
        <q-item-section avatar>
          <q-avatar
            :icon="getStatusOption(nota.status).icon"
            :color="getStatusOption(nota.status).color"
            text-color="white"
          />
        </q-item-section>

        <q-item-section>
          <q-item-label class="ellipsis">
            <template v-if="nota.modelo == 55"> Nota Fiscal</template>
            <template v-else-if="nota.modelo == 65"> Cupom</template>
            <template v-else> Documento</template>
          </q-item-label>
          <q-item-label caption class="ellipsis">
            {{ formataNumeroNota(nota.numero, nota.modelo, nota.serie, nota.emitida) }}
          </q-item-label>
          <q-item-label caption class="ellipsis">
            {{ formataCodigo(nota.codnotafiscal) }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-separator inset />

      <q-item>
        <q-item-section>
          <q-item-label class="ellipsis">
            {{ nota.filial?.filial }}
          </q-item-label>
          <q-item-label caption>
            {{ tempoRelativo(nota.saida) }},
            {{ formataTimestampCompleto(nota.saida) }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-item>
        <q-item-section>
          <q-item-label class="ellipsis">
            {{ nota.pessoa?.fantasia }}
          </q-item-label>
          <q-item-label caption class="ellipsis">
            {{ nota.naturezaOperacao?.naturezaoperacao }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-item>
        <q-item-section>
          <q-item-label class="ellipsis">
            R$
            {{ formataNumero(nota.valortotal) }}
          </q-item-label>
          <q-item-label caption class="ellipsis">
            <q-icon
              :name="getStatusOption(nota.status).icon"
              :color="getStatusOption(nota.status).color"
              size="xs"
              class="q-mr-xs"
            />
            {{ getStatusOption(nota.status).label }}
            <!-- tpemis 9: emitida off-line, o robo transmite depois (prazo de 24h) -->
            <q-icon
              v-if="nota.tpemis == 9"
              name="cloud_off"
              color="orange"
              size="xs"
              class="q-ml-sm"
            >
              <q-tooltip>Emitida em contingência off-line</q-tooltip>
            </q-icon>
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-space />
      <q-separator inset />

      <q-card-actions align="right" v-if="nota.emitida">
        <MgNotaFiscalAcoes
          :ref="(el) => setNotaRef(nota.codnotafiscal, el)"
          :nota="nota"
          :api="api"
          compact
          show-extras
          mostrar-excluir
          :abrir-danfe-apos-enviar="true"
          :impressora="sNegocio.padrao.codimpressora"
          @action-completed="onAcao"
        />
      </q-card-actions>
    </q-card>
  </div>

  <!-- notas de servico do negocio (TASK-292) -->
  <div
    class="col-xs-6 col-sm-4 col-md-4 col-lg-3 col-xl-2"
    v-for="nota in sNegocio.negocio.notasServico || []"
    :key="'nfse-' + nota.codnotafiscalservico"
  >
    <q-card flat bordered class="full-height column no-wrap">
      <q-item clickable v-ripple :href="urlNotaServico(nota.codnotafiscalservico)" target="_blank">
        <q-item-section avatar>
          <q-avatar
            :icon="getStatusOption(nota.status).icon"
            :color="getStatusOption(nota.status).color"
            text-color="white"
          />
        </q-item-section>

        <q-item-section>
          <q-item-label class="ellipsis">Nota de Serviço</q-item-label>
          <q-item-label caption class="ellipsis">
            <template v-if="nota.nfsenumero">NFS-e {{ nota.nfsenumero }}</template>
            <template v-else-if="nota.numero">DPS {{ nota.serie }}-{{ nota.numero }}</template>
            <template v-else>Em digitação</template>
          </q-item-label>
          <q-item-label caption class="ellipsis">
            {{ formataCodigo(nota.codnotafiscalservico) }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-separator inset />

      <q-item>
        <q-item-section>
          <q-item-label class="ellipsis">
            {{ nota.filial?.filial }}
          </q-item-label>
          <q-item-label caption class="ellipsis">
            {{ nota.nbs?.descricao }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-item>
        <q-item-section>
          <q-item-label class="ellipsis">
            {{ nota.pessoa?.fantasia || 'Consumidor' }}
          </q-item-label>
          <q-item-label caption class="ellipsis">
            {{ nota.tributacaonacional?.codigoformatado }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-item>
        <q-item-section>
          <q-item-label class="ellipsis"> R$ {{ formataNumero(nota.valorliquido) }} </q-item-label>
          <q-item-label caption class="ellipsis">
            <q-icon
              :name="getStatusOption(nota.status).icon"
              :color="getStatusOption(nota.status).color"
              size="xs"
              class="q-mr-xs"
            />
            {{ getStatusOption(nota.status).label }}
          </q-item-label>
          <q-item-label caption v-if="nota.mensagem" class="text-deep-orange">
            {{ nota.mensagem }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-space />
      <q-separator inset />

      <q-card-actions align="right">
        <MgNotaFiscalServicoAcoes
          :nota="nota"
          :api="api"
          compact
          mostrar-excluir
          :abrir-danfse-apos-enviar="true"
          :impressora="sNegocio.padrao.codimpressora"
          @action-completed="onAcaoNfse"
        />
      </q-card-actions>
    </q-card>
  </div>
</template>
