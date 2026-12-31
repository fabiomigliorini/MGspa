<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import {
  formataNumero,
  formataData,
  formataTelefone,
  formataNumeroNota,
  formataCodigo,
} from '@components/formatters'
import { notifySuccess, notifyError } from '@components/notify'
import { useAuthStore } from '@components/auth/authStore'
import { PERMISSOES } from 'src/constants/permissoes'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgInputData from '@components/MgInputData.vue'
import MgNotaFiscalAcoes from '@components/MgNotaFiscalAcoes.vue'
import MgNotaFiscalServicoAcoes from '@components/MgNotaFiscalServicoAcoes.vue'
import SelectPessoa from '@components/MgSelectPessoa.vue'
import {
  getNotaFiscalStatusColor,
  getNotaFiscalStatusLabel,
  isNotaFiscalCanceladaInutilizada,
} from '@components/notaFiscalStatus'
import { abrirPdf } from '@components/abrirPdf'

const route = useRoute()
const $q = useQuasar()
const auth = useAuthStore()

const podeMutar = computed(() =>
  auth.temAlgumaPermissao([PERMISSOES.ADMINISTRADOR, PERMISSOES.FINANCEIRO, PERMISSOES.COBRANCA]),
)

const ag = ref(null)
const loading = ref(false)

const id = computed(() => (route.params.id ? Number(route.params.id) : null))

const estornado = computed(() => !!ag.value?.cancelamento)
const podeEstornar = computed(() => podeMutar.value && ag.value && !estornado.value)

async function carregar() {
  if (!id.value) return
  loading.value = true
  try {
    const { data } = await api.get(`v1/titulo-agrupamento/${id.value}`)
    ag.value = data.data
  } catch (e) {
    notifyError(e, 'Erro ao carregar agrupamento')
    ag.value = null
  } finally {
    loading.value = false
  }
}

function abrirRelatorio() {
  abrirPdf(
    api,
    `v1/titulo-agrupamento/${id.value}/relatorio`,
    {},
    {
      title: 'Agrupamento',
    },
  )
}

const dialogEditar = ref(false)
const editar = ref({ codpessoa: null, emissao: null, observacao: '' })
const salvandoEdicao = ref(false)

function abrirDialogEditar() {
  editar.value = {
    codpessoa: ag.value?.codpessoa ?? null,
    emissao: ag.value?.emissao ? String(ag.value.emissao).slice(0, 10) : null,
    observacao: ag.value?.observacao ?? '',
  }
  dialogEditar.value = true
}

async function salvarEdicao() {
  salvandoEdicao.value = true
  try {
    const { data } = await api.put(`v1/titulo-agrupamento/${id.value}`, {
      codpessoa: editar.value.codpessoa,
      emissao: editar.value.emissao,
      observacao: editar.value.observacao || null,
    })
    ag.value = data.data
    notifySuccess('Agrupamento atualizado')
    dialogEditar.value = false
  } catch (e) {
    notifyError(e, 'Erro ao atualizar agrupamento')
  } finally {
    salvandoEdicao.value = false
  }
}

function estornar() {
  $q.dialog({
    title: 'Estornar',
    message: 'Confirma estornar este agrupamento?',
    ok: { label: 'Confirmar', color: 'primary', flat: true },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
  }).onOk(async () => {
    try {
      const { data } = await api.post(`v1/titulo-agrupamento/${id.value}/estornar`)
      ag.value = data.data
      notifySuccess('Agrupamento estornado')
    } catch (e) {
      notifyError(e, 'Erro ao estornar')
    }
  })
}

const dialogEmail = ref(false)
const emailsSelecionados = ref([])
const emailsExtras = ref([''])

const mensagemWhatsapp = encodeURIComponent(
  'Olá! Aqui é do departamento de Cobrança da MG Papelaria! ' +
    'Acabamos de enviar os documentos do fechamento de(s) sua(s) compra(s). ' +
    'Por favor, poderia confirmar se você recebeu?',
)
const urlWhatsapp = (t) => `https://wa.me/${t.pais}${t.ddd}${t.telefone}?text=${mensagemWhatsapp}`

const dialogModelo = ref(false)
const gerandoNota = ref(false)
const gerarTodos = ref(false)

const NOTAS_URL = process.env.NOTAS_URL
const urlNotaFiscal = (cod) => (cod ? `${NOTAS_URL}/nota/${cod}` : null)
const urlNotaServico = (cod) => (cod ? `${NOTAS_URL}/nota-servico/${cod}` : null)
const totalNotas = computed(
  () => (ag.value?.notas_fiscais?.length || 0) + (ag.value?.notas_servico?.length || 0),
)
function abrirDialogModelo() {
  gerarTodos.value = false
  dialogModelo.value = true
}

async function gerarNota(modelo) {
  dialogModelo.value = false
  gerandoNota.value = true
  try {
    await api.post(`v1/titulo-agrupamento/${id.value}/gerar-nota-fiscal`, {
      modelo,
      todos: gerarTodos.value,
    })
    notifySuccess('Nota Fiscal gerada')
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao gerar Nota Fiscal')
  } finally {
    gerandoNota.value = false
  }
}

// nota de servico dos itens de servico dos negocios (TASK-384)
async function gerarNotaServico() {
  dialogModelo.value = false
  gerandoNota.value = true
  try {
    const { data } = await api.post(`v1/titulo-agrupamento/${id.value}/gerar-nota-servico`, {
      todos: gerarTodos.value,
    })
    notifySuccess(
      data.codnotafiscalservico.length > 1
        ? `${data.codnotafiscalservico.length} Notas de Serviço geradas`
        : 'Nota de Serviço gerada',
    )
    await carregar()
  } catch (e) {
    notifyError(e, 'Erro ao gerar Nota de Serviço')
  } finally {
    gerandoNota.value = false
  }
}

function abrirDialogEmail() {
  emailsSelecionados.value = (ag.value?.pessoa_emails || [])
    .filter((e) => e.cobranca)
    .map((e) => e.email)
  emailsExtras.value = ['']
  dialogEmail.value = true
}

async function enviarEmail() {
  const extras = emailsExtras.value.map((s) => s.trim()).filter(Boolean)
  const todos = [...emailsSelecionados.value, ...extras]
  if (!todos.length) {
    notifyError('Selecione ou informe ao menos um e-mail')
    return
  }
  try {
    const { data } = await api.post(`v1/titulo/agrupamento/${id.value}/mail`, {
      destinatario: todos.join(','),
    })
    if (data.sucesso === false) {
      notifyError(data.mensagem || 'Erro ao enviar e-mail')
    } else {
      notifySuccess('E-mail enviado!')
      dialogEmail.value = false
    }
  } catch (e) {
    notifyError(e, 'Erro ao enviar e-mail')
  }
}

const urlPessoa = (cod) => (cod ? `${process.env.PESSOAS_URL}/pessoa/${cod}` : null)

onMounted(carregar)
watch(() => route.fullPath, carregar)
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <template v-if="ag">
        <!-- Cabeçalho: situação, título e resumo; ações do agrupamento à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar
              :icon="estornado ? 'undo' : 'receipt_long'"
              :color="estornado ? 'grey' : 'indigo-7'"
              text-color="white"
            />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">
                Agrupamento {{ formataCodigo(ag.codtituloagrupamento) }}
              </div>
              <div class="text-caption text-grey-7 ellipsis">
                <span v-if="estornado" class="text-negative">
                  Estornado em {{ formataData(ag.cancelamento) }} ·
                </span>
                {{ ag.fantasia }} · R$ {{ formataNumero(ag.valor) }} {{ ag.operacao }}
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <MgInfoCriacao :registro="ag" />
            <q-btn
              v-if="podeMutar"
              flat
              dense
              round
              size="sm"
              icon="edit"
              color="grey-7"
              @click="abrirDialogEditar"
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn
              v-if="!estornado"
              flat
              dense
              round
              size="sm"
              icon="email"
              color="grey-7"
              @click="abrirDialogEmail"
            >
              <q-tooltip>Enviar por e-mail</q-tooltip>
            </q-btn>
            <q-btn
              v-if="!estornado"
              flat
              dense
              round
              size="sm"
              icon="print"
              color="grey-7"
              @click="abrirRelatorio"
            >
              <q-tooltip>Relatório</q-tooltip>
            </q-btn>
            <q-btn
              v-if="podeEstornar"
              flat
              dense
              round
              size="sm"
              icon="undo"
              color="grey-7"
              @click="estornar"
            >
              <q-tooltip>Estornar</q-tooltip>
            </q-btn>
          </div>
        </div>

        <!-- Resumo -->
        <div class="row q-col-gutter-md q-mb-md">
          <div class="col-xs-6 col-sm-4">
            <q-card bordered flat class="q-py-sm text-center">
              <div class="text-caption text-grey-7">Pessoa</div>
              <div class="text-h6 ellipsis">
                <q-btn
                  flat
                  dense
                  no-caps
                  padding="0"
                  color="primary"
                  :label="ag.fantasia"
                  :href="urlPessoa(ag.codpessoa)"
                  target="_blank"
                />
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-4">
            <q-card bordered flat class="q-py-sm text-center">
              <div class="text-caption text-grey-7">Emissão</div>
              <div class="text-h6 text-grey-7">{{ formataData(ag.emissao) }}</div>
            </q-card>
          </div>
          <div class="col-xs-12 col-sm-4">
            <q-card bordered flat class="q-py-sm text-center">
              <div class="text-caption text-grey-7">Total</div>
              <div class="text-h6" :class="ag.operacao === 'CR' ? 'text-orange' : 'text-green'">
                {{ formataNumero(ag.valor) }} {{ ag.operacao }}
              </div>
            </q-card>
          </div>
        </div>

        <div class="row q-col-gutter-md">
          <!-- Detalhes do Agrupamento -->
          <div class="col-12 col-sm-8">
            <q-card flat bordered class="full-height">
              <q-item-label header>Detalhes do Agrupamento</q-item-label>
              <q-list v-if="ag.observacao">
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="white-space: pre-line">{{ ag.observacao }}</q-item-label>
                    <q-item-label caption>Observações</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
              <q-card-section v-else class="text-grey-7">Sem observações</q-card-section>
            </q-card>
          </div>

          <!-- WhatsApp -->
          <div class="col-12 col-sm-4">
            <q-card flat bordered class="full-height">
              <q-item-label header class="row items-center no-wrap">
                WhatsApp
                <q-badge
                  rounded
                  color="grey-6"
                  :label="ag.pessoa_telefones.length"
                  class="q-ml-xs"
                />
              </q-item-label>
              <q-list separator>
                <q-item
                  v-for="t in ag.pessoa_telefones"
                  :key="t.codpessoatelefone"
                  clickable
                  tag="a"
                  :href="urlWhatsapp(t)"
                  target="_blank"
                >
                  <q-item-section avatar>
                    <q-icon name="chat" color="green-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataTelefone(t) }}</q-item-label>
                    <q-item-label caption v-if="t.apelido">{{ t.apelido }}</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
              <q-card-section class="text-caption text-grey-7">
                Clique em um número de telefone acima para enviar a mensagem de confirmação de
                recebimento dos documentos por email.
              </q-card-section>
            </q-card>
          </div>

          <!-- Notas Fiscais -->
          <div class="col-12 col-sm-4">
            <q-card flat bordered>
              <q-item-label header class="row items-center no-wrap">
                Notas Fiscais
                <q-badge rounded color="grey-6" :label="totalNotas" class="q-ml-xs" />
                <q-space />
                <q-btn
                  v-if="podeMutar && !estornado"
                  flat
                  dense
                  round
                  size="sm"
                  icon="receipt_long"
                  color="grey-7"
                  @click="abrirDialogModelo"
                >
                  <q-tooltip>Gerar Nota Fiscal</q-tooltip>
                </q-btn>
              </q-item-label>
              <q-list separator>
                <q-item
                  v-for="n in ag.notas_fiscais"
                  :key="n.codnotafiscal"
                  :class="isNotaFiscalCanceladaInutilizada(n.status) ? 'bg-red-1' : ''"
                  :href="urlNotaFiscal(n.codnotafiscal)"
                >
                  <q-item-section>
                    <q-item-label class="text-weight-medium text-primary">
                      {{ formataNumeroNota(n.numero, n.modelo, n.serie, n.emitida) }}
                    </q-item-label>
                    <q-item-label caption :class="`text-${getNotaFiscalStatusColor(n.status)} `">
                      {{ n.filial }}
                      &#8226;
                      <span> {{ getNotaFiscalStatusLabel(n.status) }}</span>
                    </q-item-label>
                    <q-item-label caption>
                      <MgNotaFiscalAcoes
                        compact
                        show-extras
                        :nota="n"
                        :api="api"
                        @action-completed="carregar"
                      />
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label class="text-weight-bold text-primary ellipsis">
                      {{ formataNumero(n.valortotal) }}
                    </q-item-label>
                    <q-item-label caption class="ellipsis">{{ n.naturezaoperacao }}</q-item-label>
                    <q-item-label caption class="ellipsis">
                      {{ formataData(n.emissao) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <!-- notas de servico (TASK-384) -->
                <q-item
                  v-for="n in ag.notas_servico"
                  :key="'nfse-' + n.codnotafiscalservico"
                  :class="isNotaFiscalCanceladaInutilizada(n.status) ? 'bg-red-1' : ''"
                  :href="urlNotaServico(n.codnotafiscalservico)"
                >
                  <q-item-section>
                    <q-item-label class="text-weight-medium text-primary">
                      <template v-if="n.nfsenumero">NFS-e {{ n.nfsenumero }}</template>
                      <template v-else-if="n.numero">DPS {{ n.serie }}-{{ n.numero }}</template>
                      <template v-else>Nota de Serviço</template>
                    </q-item-label>
                    <q-item-label caption :class="`text-${getNotaFiscalStatusColor(n.status)} `">
                      {{ n.filial?.filial }}
                      &#8226;
                      <span> {{ getNotaFiscalStatusLabel(n.status) }}</span>
                    </q-item-label>
                    <q-item-label caption>
                      <MgNotaFiscalServicoAcoes
                        compact
                        show-extras
                        :nota="n"
                        :api="api"
                        @action-completed="carregar"
                      />
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label class="text-weight-bold text-primary ellipsis">
                      {{ formataNumero(n.valorliquido) }}
                    </q-item-label>
                    <q-item-label caption class="ellipsis">
                      {{ n.tributacaonacional?.codigoformatado }}
                    </q-item-label>
                    <q-item-label caption class="ellipsis">
                      {{ formataData(n.competencia) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Títulos Gerados -->
          <div class="col-12 col-sm-4">
            <q-card flat bordered>
              <q-item-label header class="row items-center no-wrap">
                Títulos Gerados
                <q-badge
                  rounded
                  color="grey-6"
                  :label="ag.titulos_gerados?.length || 0"
                  class="q-ml-xs"
                />
              </q-item-label>
              <q-list separator v-if="ag.titulos_gerados?.length">
                <q-item
                  v-for="t in ag.titulos_gerados"
                  :key="t.codtitulo"
                  :to="{ name: 'titulo-detalhe', params: { codtitulo: t.codtitulo } }"
                >
                  <q-item-section>
                    <q-item-label class="text-weight-medium text-primary">
                      {{ t.numero }}
                    </q-item-label>
                    <q-item-label caption :class="t.gerencial ? 'text-orange' : 'text-green'">
                      {{ t.filial }}
                    </q-item-label>
                    <q-item-label caption v-if="t.boleto">
                      Boleto {{ t.nossonumero }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label
                      class="text-weight-bold text-right"
                      :class="t.operacao === 'CR' ? 'text-orange' : 'text-green'"
                    >
                      {{ formataNumero(t.valor) }} {{ t.operacao }}
                    </q-item-label>
                    <q-item-label caption>
                      {{ formataData(t.vencimento) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Movimentos (títulos baixados) -->
          <div class="col-12 col-sm-4">
            <q-card flat bordered>
              <q-item-label header class="row items-center no-wrap">
                Movimentos
                <q-badge
                  rounded
                  color="grey-6"
                  :label="ag.titulos_baixados?.length || 0"
                  class="q-ml-xs"
                />
              </q-item-label>
              <q-list separator v-if="ag.titulos_baixados?.length">
                <q-item
                  v-for="m in ag.titulos_baixados"
                  :key="m.codmovimentotitulo"
                  :to="{ name: 'titulo-detalhe', params: { codtitulo: m.titulo?.codtitulo } }"
                >
                  <q-item-section>
                    <q-item-label class="text-weight-medium text-primary">
                      {{ m.titulo?.numero }}
                    </q-item-label>
                    <q-item-label caption v-if="m.titulo.codpessoa != ag.codpessoa">
                      {{ m.titulo?.fantasia }}
                    </q-item-label>

                    <q-item-label
                      caption
                      :class="m.titulo?.gerencial ? 'text-orange' : 'text-green'"
                    >
                      {{ m.titulo?.filial }}
                    </q-item-label>
                    <q-item-label caption v-if="m.titulo?.boleto">
                      Boleto {{ m.titulo?.nossonumero }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label
                      class="text-weight-bold text-right"
                      :class="m.operacao === 'CR' ? 'text-orange' : 'text-green'"
                    >
                      {{ formataNumero(m.total) }} {{ m.operacao }}
                    </q-item-label>
                    <!-- juros, multa e desconto vêm na mesma linha da baixa -->
                    <template v-if="m.juros || m.multa || m.desconto">
                      <q-item-label caption>
                        Principal {{ formataNumero(m.principal) }}
                      </q-item-label>
                      <q-item-label caption v-if="m.juros" class="text-orange">
                        Juros {{ formataNumero(m.juros) }}
                      </q-item-label>
                      <q-item-label caption v-if="m.multa" class="text-orange">
                        Multa {{ formataNumero(m.multa) }}
                      </q-item-label>
                      <q-item-label caption v-if="m.desconto" class="text-blue">
                        Desconto {{ formataNumero(m.desconto) }}
                      </q-item-label>
                    </template>
                    <q-item-label caption>{{ m.tipomovimentotitulo }}</q-item-label>
                    <q-item-label caption>
                      {{ formataData(m.titulo?.vencimento) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
        </div>
      </template>
    </div>

    <q-inner-loading :showing="loading || gerandoNota || salvandoEdicao" color="primary" />

    <!-- Dialog Editar -->
    <q-dialog v-model="dialogEditar">
      <q-card bordered flat style="width: 500px; max-width: 90vw">
        <q-item-label header class="text-h6">Editar agrupamento</q-item-label>
        <q-form @submit.prevent="salvarEdicao">
          <q-separator inset />
          <q-card-section class="">
            <div class="row q-col-gutter-md">
              <div class="col-9">
                <SelectPessoa
                  v-model="editar.codpessoa"
                  clearable
                  outlined
                  label="Pessoa"
                  autofocus
                  :rules="[(v) => !!v || 'Obrigatório']"
                />
              </div>
              <div class="col-3">
                <MgInputData
                  v-model="editar.emissao"
                  type="date"
                  label="Emissão"
                  year-digits="2"
                  stack-label
                  :rules="[(v) => !!v || 'Obrigatório']"
                />
              </div>
            </div>
            <MgInput
              v-model="editar.observacao"
              outlined
              type="textarea"
              label="Observações"
              autogrow
              maxlength="200"
            />
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Salvar" type="submit" color="primary" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Dialog Modelo Nota Fiscal -->
    <q-dialog v-model="dialogModelo">
      <q-card bordered flat style="width: 600px; max-width: 90vw">
        <q-item-label header class="text-h6">Gerar qual modelo de nota fiscal?</q-item-label>
        <q-separator inset />
        <q-card-section>
          <q-checkbox v-model="gerarTodos" label="Incluir itens que já possuem nota fiscal" />
          <div class="text-caption text-grey-7 q-mt-xs">
            Por padrão só entram itens sem nota fiscal ativa.
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="q-pa-md">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="NFC-e (Cupom)" color="primary" @click="gerarNota(65)" />
          <q-btn flat label="NF-e (Nota)" color="primary" @click="gerarNota(55)" />
          <q-btn flat label="NFS-e (Serviço)" color="primary" @click="gerarNotaServico" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Dialog Email -->
    <q-dialog v-model="dialogEmail">
      <q-card bordered flat class="column no-wrap" style="width: 500px; max-width: 90vw">
        <q-item-label header class="text-h6">Enviar por e-mail</q-item-label>
        <q-form class="col column no-wrap" @submit.prevent="enviarEmail">
          <q-separator inset />
          <div class="col scroll">
            <q-card-section v-if="ag?.pessoa_emails?.length">
              <div class="text-caption text-grey-7 q-mb-xs">E-mails cadastrados</div>
              <div v-for="e in ag.pessoa_emails" :key="e.codpessoaemail">
                <q-checkbox
                  v-model="emailsSelecionados"
                  :val="e.email"
                  :label="e.apelido ? `${e.email} (${e.apelido})` : e.email"
                />
              </div>
            </q-card-section>
            <q-separator inset v-if="ag?.pessoa_emails?.length" />
            <q-card-section>
              <div class="row items-center q-mb-xs">
                <div class="text-caption text-grey-7">E-mails adicionais</div>
                <q-space />
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  icon="add"
                  color="primary"
                  @click="emailsExtras.push('')"
                  tabindex="-1"
                >
                  <q-tooltip>Adicionar e-mail</q-tooltip>
                </q-btn>
              </div>
              <MgInput
                v-for="(_, i) in emailsExtras"
                :key="i"
                v-model="emailsExtras[i]"
                outlined
                type="email"
                placeholder="E-mail adicional"
                class="q-mb-sm"
                lazy-rules
                :rules="[(v) => !v || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) || 'E-mail inválido']"
                :autofocus="i === 0 && !ag?.pessoa_emails?.length"
              />
            </q-card-section>
          </div>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Enviar" type="submit" color="primary" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>
