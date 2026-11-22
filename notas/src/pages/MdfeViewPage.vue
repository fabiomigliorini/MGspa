<script setup>
import { ref, computed, onMounted, watch, reactive } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import {
  useMdfeStore,
  statusColor,
  labelDe,
  TIPO_EMITENTE_OPTIONS,
  TIPO_TRANSPORTADOR_OPTIONS,
  TIPO_EMISSAO_OPTIONS,
  MODAL_OPTIONS,
} from '../stores/mdfeStore'
import mdfeService from '../services/mdfeService'
import {
  formataChave,
  formataCodigo,
  formataData,
  formataNumero,
  tempoRelativo,
} from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import { notificarSucesso, notificarErro } from '../utils/notify'

const route = useRoute()
const $q = useQuasar()
const store = useMdfeStore()

const codmdfe = computed(() => route.params.codmdfe)
const mdfe = computed(() => store.currentMdfe)
const carregando = ref(false)

const loading = reactive({
  criarXml: false,
  enviar: false,
  consultarEnvio: false,
  consultar: false,
  damdfe: false,
  cancelar: false,
  encerrar: false,
})

const status = computed(() => mdfe.value?.codmdfestatus)
const podeAlterar = computed(() => [1, 2, 4].includes(status.value))

// Resumo: valor e peso da carga são a soma das notas do manifesto
const valorCarga = computed(() =>
  (mdfe.value?.MdfeNfeS || []).reduce((total, nfe) => total + Number(nfe.valor || 0), 0),
)
const pesoCarga = computed(() =>
  (mdfe.value?.MdfeNfeS || []).reduce((total, nfe) => total + Number(nfe.peso || 0), 0),
)

const mgsisUrl = process.env.MGSIS_URL
const linkNotaFiscal = (codnotafiscal) =>
  `${mgsisUrl}/index.php?r=notaFiscal/view&id=${codnotafiscal}`

const loadData = async () => {
  carregando.value = true
  try {
    await store.fetchMdfe(codmdfe.value)
  } catch (error) {
    notificarErro(error, 'Falha ao carregar MDFe')
  } finally {
    carregando.value = false
  }
}

watch(codmdfe, loadData)
onMounted(loadData)

// Notifica resultado de uma ação SEFAZ (cStat/xMotivo) e recarrega
const notificarRetornoSefaz = (data, okStat, sucessoMsg) => {
  if (data?.cStat) {
    const ok = String(data.cStat) === String(okStat)
    $q.notify({
      type: ok ? 'positive' : 'warning',
      message: `${data.cStat} - ${data.xMotivo}`,
      icon: ok ? 'done' : 'warning',
    })
  } else {
    notificarSucesso(sucessoMsg)
  }
}

const executar = async (chave, fn, { okStat, sucesso, erro } = {}) => {
  loading[chave] = true
  try {
    const data = await fn()
    await loadData()
    notificarRetornoSefaz(data, okStat, sucesso)
  } catch (error) {
    notificarErro(error, erro)
  } finally {
    loading[chave] = false
  }
}

const criarXml = () =>
  executar('criarXml', () => mdfeService.criarXml(codmdfe.value), {
    sucesso: 'Arquivo XML criado!',
    erro: 'Falha ao criar XML',
  })

const enviar = () =>
  executar('enviar', () => mdfeService.enviar(codmdfe.value), {
    sucesso: 'MDFe transmitido!',
    erro: 'Falha ao transmitir MDFe',
  })

const consultarEnvio = (codmdfeenviosefaz = null) =>
  executar('consultarEnvio', () => mdfeService.consultarEnvio(codmdfe.value, codmdfeenviosefaz), {
    okStat: 100,
    sucesso: 'Transmissão consultada!',
    erro: 'Falha ao consultar transmissão',
  })

const consultar = () =>
  executar('consultar', () => mdfeService.consultar(codmdfe.value), {
    okStat: 100,
    sucesso: 'MDFe consultado!',
    erro: 'Falha ao consultar MDFe',
  })

const encerrar = () =>
  executar('encerrar', () => mdfeService.encerrar(codmdfe.value), {
    okStat: 135,
    sucesso: 'MDFe encerrado!',
    erro: 'Falha ao encerrar MDFe',
  })

const cancelar = () => {
  $q.dialog({
    title: 'Cancelar MDFe',
    message: 'Informe o motivo do cancelamento (mínimo 15 caracteres):',
    prompt: { model: '', type: 'textarea', isValid: (v) => v && v.length >= 15 },
    cancel: { label: 'Voltar', color: 'grey-8', flat: true },
    ok: { label: 'Cancelar MDFe', color: 'red-5', flat: true },
  }).onOk((justificativa) =>
    executar('cancelar', () => mdfeService.cancelar(codmdfe.value, justificativa), {
      okStat: 135,
      sucesso: 'MDFe cancelado!',
      erro: 'Falha ao cancelar MDFe',
    }),
  )
}

const damdfe = async () => {
  loading.damdfe = true
  try {
    const url = await mdfeService.damdfe(codmdfe.value)
    window.open(url)
    notificarSucesso('DAMDFe gerado!')
  } catch (error) {
    notificarErro(error, 'Falha ao gerar DAMDFe')
  } finally {
    loading.damdfe = false
  }
}
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <div v-if="carregando && !mdfe" class="row justify-center q-py-xl">
        <q-spinner color="primary" size="3em" />
      </div>

      <template v-else-if="mdfe">
        <!-- Cabeçalho: situação, título e resumo; ações do MDFe à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar :color="statusColor(status)" text-color="white">
              {{ mdfe.mdfestatussigla }}
            </q-avatar>
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">MDFe {{ formataCodigo(mdfe.codmdfe) }}</div>
              <div class="text-caption text-grey-7 ellipsis">
                <span v-if="mdfe.filial">{{ mdfe.filial }}</span>
                <span v-if="mdfe.cidadecarregamento || mdfe.estadofim">
                  · {{ mdfe.cidadecarregamento }} → {{ mdfe.estadofim }}</span
                >
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <MgInfoCriacao :registro="mdfe" />
            <q-btn
              v-if="podeAlterar"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="edit"
              :to="{ name: 'mdfe-edit', params: { codmdfe: mdfe.codmdfe } }"
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn
              v-if="[1, 2].includes(status)"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="code"
              :loading="loading.criarXml"
              @click="criarXml"
            >
              <q-tooltip>Criar XML</q-tooltip>
            </q-btn>
            <q-btn
              v-if="mdfe.chmdfe && [1, 2].includes(status)"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="upload"
              :loading="loading.enviar"
              @click="enviar"
            >
              <q-tooltip>Transmitir</q-tooltip>
            </q-btn>
            <q-btn
              v-if="mdfe.MdfeEnvioSefazS.length > 0 && [1, 2].includes(status)"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="download"
              :loading="loading.consultarEnvio"
              @click="consultarEnvio()"
            >
              <q-tooltip>Consultar Transmissão</q-tooltip>
            </q-btn>
            <q-btn
              v-if="mdfe.chmdfe"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="sync"
              :loading="loading.consultar"
              @click="consultar"
            >
              <q-tooltip>Consultar na SEFAZ</q-tooltip>
            </q-btn>
            <q-btn
              v-if="[3, 5].includes(status)"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="picture_as_pdf"
              :loading="loading.damdfe"
              @click="damdfe"
            >
              <q-tooltip>DAMDFe</q-tooltip>
            </q-btn>
            <q-btn
              v-if="status === 3"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="check"
              :loading="loading.encerrar"
              @click="encerrar"
            >
              <q-tooltip>Encerrar</q-tooltip>
            </q-btn>
            <q-btn
              v-if="status === 3"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="block"
              :loading="loading.cancelar"
              @click="cancelar"
            >
              <q-tooltip>Cancelar</q-tooltip>
            </q-btn>
          </div>
        </div>

        <!-- Resumo -->
        <div class="row q-col-gutter-md q-mb-md">
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Situação</div>
              <div class="q-my-xs">
                <q-badge
                  :color="statusColor(status)"
                  :label="mdfe.mdfestatus"
                  class="text-subtitle2"
                />
              </div>
              <div v-if="mdfe.encerramento" class="text-caption text-grey-7">
                Encerrado em {{ formataData(mdfe.encerramento) }}
              </div>
              <div v-else-if="mdfe.inativo" class="text-caption text-grey-7">
                Cancelado em {{ formataData(mdfe.inativo) }}
              </div>
              <div v-else-if="mdfe.protocoloautorizacao" class="text-caption text-grey-7">
                Protocolo {{ mdfe.protocoloautorizacao }}
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Emissão</div>
              <div class="text-h6 text-grey-8">
                {{ mdfe.emissao ? formataData(mdfe.emissao) : '-' }}
              </div>
              <div class="text-caption text-grey-7">
                {{ labelDe(TIPO_EMISSAO_OPTIONS, mdfe.tipoemissao) }}
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Notas Fiscais</div>
              <div class="text-h6 text-grey-8">{{ mdfe.MdfeNfeS?.length || 0 }}</div>
              <div class="text-caption text-grey-7">{{ formataNumero(pesoCarga, 0) }} Kg</div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Valor da Carga</div>
              <div class="text-h6 text-primary text-weight-bold">
                R$ {{ formataNumero(valorCarga) }}
              </div>
            </q-card>
          </div>
        </div>

        <div class="row q-col-gutter-md">
          <!-- Emitente -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Emitente</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="store" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ mdfe.filial }}</q-item-label>
                    <q-item-label caption>Filial</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="labelDe(TIPO_EMITENTE_OPTIONS, mdfe.tipoemitente)">
                  <q-item-section avatar>
                    <q-icon name="badge" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{
                      labelDe(TIPO_EMITENTE_OPTIONS, mdfe.tipoemitente)
                    }}</q-item-label>
                    <q-item-label caption>Tipo de Emitente</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="labelDe(TIPO_TRANSPORTADOR_OPTIONS, mdfe.tipotransportador)">
                  <q-item-section avatar>
                    <q-icon name="local_shipping" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ labelDe(TIPO_TRANSPORTADOR_OPTIONS, mdfe.tipotransportador) }}
                    </q-item-label>
                    <q-item-label caption>Tipo de Transportador</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Número e Status -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Número e Status</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="tag" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      Modelo {{ mdfe.modelo }} · Série {{ mdfe.serie }}
                      <span v-if="mdfe.numero"> · Número {{ mdfe.numero }}</span>
                    </q-item-label>
                    <q-item-label caption>Identificação</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="mdfe.chmdfe">
                  <q-item-section avatar>
                    <q-icon name="key" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="font-family: monospace">{{
                      formataChave(mdfe.chmdfe)
                    }}</q-item-label>
                    <q-item-label caption>Chave</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="mdfe.protocoloautorizacao">
                  <q-item-section avatar>
                    <q-icon name="verified" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>Protocolo {{ mdfe.protocoloautorizacao }}</q-item-label>
                    <q-item-label caption>Autorização</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="mdfe.inativo">
                  <q-item-section avatar>
                    <q-icon name="block" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      <span v-if="mdfe.protocolocancelamento">
                        Protocolo {{ mdfe.protocolocancelamento }} ·
                      </span>
                      {{ tempoRelativo(mdfe.inativo) }}
                    </q-item-label>
                    <q-item-label caption>Cancelamento</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="mdfe.inativo && mdfe.justificativa">
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ mdfe.justificativa }}</q-item-label>
                    <q-item-label caption>Justificativa</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Viagem -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Viagem</q-item-label>
              <q-list>
                <q-item v-if="mdfe.inicioviagem">
                  <q-item-section avatar>
                    <q-icon name="event" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ tempoRelativo(mdfe.inicioviagem) }}</q-item-label>
                    <q-item-label caption>Início</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="labelDe(MODAL_OPTIONS, mdfe.modal)">
                  <q-item-section avatar>
                    <q-icon name="commute" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ labelDe(MODAL_OPTIONS, mdfe.modal) }}</q-item-label>
                    <q-item-label caption>Modal</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="route" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ mdfe.cidadecarregamento }} → {{ mdfe.estadofim }}
                    </q-item-label>
                    <q-item-label caption>Trajeto</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="mdfe.MdfeEstadoS && mdfe.MdfeEstadoS.length">
                  <q-item-section avatar>
                    <q-icon name="map" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ mdfe.MdfeEstadoS.map((e) => e.estado).join(', ') }}
                    </q-item-label>
                    <q-item-label caption>Passando por</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Veículos -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Veículos</q-item-label>
              <q-list separator>
                <q-item v-for="v in mdfe.MdfeVeiculoS" :key="v.codveiculo">
                  <q-item-section avatar>
                    <q-icon name="local_shipping" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ v.placa }}</q-item-label>
                    <q-item-label v-if="v.proprietario || v.condutor" caption>
                      <span v-if="v.proprietario">{{ v.proprietario }}</span>
                      <span v-if="v.condutor"> · Condutor: {{ v.condutor }}</span>
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Notas Fiscais -->
          <div class="col-12">
            <q-card flat bordered>
              <q-item-label header>Notas Fiscais</q-item-label>
              <q-list separator>
                <q-item v-for="nfe in mdfe.MdfeNfeS" :key="nfe.nfechave">
                  <q-item-section avatar>
                    <q-icon name="description" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="font-family: monospace">
                      <a
                        v-if="nfe.codnotafiscal"
                        :href="linkNotaFiscal(nfe.codnotafiscal)"
                        target="_blank"
                        class="text-primary"
                        style="text-decoration: none"
                        >{{ formataChave(nfe.nfechave) }}</a
                      >
                      <span v-else>{{ formataChave(nfe.nfechave) }}</span>
                    </q-item-label>
                    <q-item-label v-if="nfe.valor || nfe.peso || nfe.cidadedescarga" caption>
                      <span v-if="nfe.valor">R$ {{ formataNumero(nfe.valor) }}</span>
                      <span v-if="nfe.peso"> · {{ formataNumero(nfe.peso, 0) }} Kg</span>
                      <span v-if="nfe.cidadedescarga"> · {{ nfe.cidadedescarga }}</span>
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Informações -->
          <div v-if="mdfe.informacoesadicionais || mdfe.informacoescomplementares" class="col-12">
            <q-card flat bordered>
              <q-item-label header>Informações</q-item-label>
              <q-list>
                <q-item v-if="mdfe.informacoesadicionais">
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="white-space: pre-line">{{
                      mdfe.informacoesadicionais
                    }}</q-item-label>
                    <q-item-label caption>Adicionais</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="mdfe.informacoescomplementares">
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="white-space: pre-line">{{
                      mdfe.informacoescomplementares
                    }}</q-item-label>
                    <q-item-label caption>Complementares</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Histórico de envios -->
          <div v-if="mdfe.MdfeEnvioSefazS.length" class="col-12">
            <q-card flat bordered>
              <q-item-label header>Histórico de Transmissões</q-item-label>
              <q-list separator>
                <q-item v-for="envio in mdfe.MdfeEnvioSefazS" :key="envio.codmdfeenviosefaz">
                  <q-item-section avatar>
                    <q-icon name="upload" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      Envio {{ envio.criacao ? tempoRelativo(envio.criacao) : '' }}
                    </q-item-label>
                    <q-item-label v-if="envio.cstatretorno" caption>
                      {{ envio.cstatretorno }} - {{ envio.xmotivo }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="sync"
                      :loading="loading.consultarEnvio"
                      @click="consultarEnvio(envio.codmdfeenviosefaz)"
                    >
                      <q-tooltip>Consultar este envio</q-tooltip>
                    </q-btn>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
        </div>
      </template>
    </div>
  </q-page>
</template>
