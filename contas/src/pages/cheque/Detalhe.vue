<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from 'src/services/api'
import { formataNumero, formataData, formataCodigo, formataCnpjCpf } from '@components/formatters'
import { notifyError } from '@components/notify'
import { chequeStatusLabel, chequeStatusColor } from 'src/constants/chequeStatus'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'

const route = useRoute()

const cheque = ref(null)
const loading = ref(false)

const codcheque = computed(() => (route.params.codcheque ? Number(route.params.codcheque) : null))

const emitentes = computed(() => cheque.value?.cheque_emitente_s || [])
const repasses = computed(() =>
  (cheque.value?.cheque_repasse_cheque_s || [])
    .map((pivot) => ({
      compensacao: pivot.compensacao,
      repasse: pivot.cheque_repasse,
    }))
    .filter((r) => r.repasse)
    .sort((a, b) => (b.repasse.codchequerepasse ?? 0) - (a.repasse.codchequerepasse ?? 0)),
)

const urlPessoa = (codpessoa) =>
  codpessoa ? `${process.env.PESSOAS_URL}/pessoa/${codpessoa}` : null

async function carregar() {
  if (!codcheque.value) return
  loading.value = true
  try {
    const { data } = await api.get(`v1/cheque/${codcheque.value}`)
    cheque.value = data
  } catch (e) {
    notifyError(e, 'Erro ao carregar cheque')
    cheque.value = null
  } finally {
    loading.value = false
  }
}

onMounted(carregar)
watch(() => route.fullPath, carregar)
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <template v-if="cheque">
        <!-- Cabeçalho: situação, título e resumo; ações do cheque à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar
              icon="payments"
              :color="chequeStatusColor(cheque.indstatus)"
              text-color="white"
            />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">Cheque {{ formataCodigo(cheque.codcheque) }}</div>
              <div class="text-caption text-grey-7 ellipsis">
                <q-badge
                  :color="chequeStatusColor(cheque.indstatus)"
                  :label="chequeStatusLabel(cheque.indstatus)"
                />
                <span v-if="cheque.pessoa"> · {{ cheque.pessoa.pessoa }}</span>
                · R$ {{ formataNumero(cheque.valor) }}
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <MgInfoCriacao :registro="cheque" />
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="edit"
              :to="{ name: 'cheque-editar', params: { codcheque: cheque.codcheque } }"
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
          </div>
        </div>

        <!-- Cards resumo -->
        <div class="row q-col-gutter-md q-mb-md">
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center">
              <div class="text-caption text-grey-7">Banco</div>
              <div class="text-h6 text-grey-8 ellipsis">{{ cheque.banco?.banco }}</div>
              <div class="text-caption text-grey-7">Ag. {{ cheque.agencia }}</div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center">
              <div class="text-caption text-grey-7">Valor</div>
              <div class="text-h6 text-weight-bold">R$ {{ formataNumero(cheque.valor) }}</div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center">
              <div class="text-caption text-grey-7">Vencimento</div>
              <div class="text-h6 text-grey-8">{{ formataData(cheque.vencimento) }}</div>
              <div class="text-caption text-grey-7">Emissão {{ formataData(cheque.emissao) }}</div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center">
              <div class="text-caption text-grey-7">Status</div>
              <div class="q-mt-xs">
                <q-badge :color="chequeStatusColor(cheque.indstatus)">
                  {{ chequeStatusLabel(cheque.indstatus) }}
                </q-badge>
              </div>
            </q-card>
          </div>
        </div>

        <div class="row q-col-gutter-md">
          <!-- Detalhes do Cheque -->
          <div class="col-12">
            <q-card flat bordered>
              <q-item-label header>Detalhes do Cheque</q-item-label>
              <q-list class="row">
                <q-item v-if="cheque.codpessoa" class="col-12">
                  <q-item-section avatar>
                    <q-icon name="person" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="text-h6">
                      <a
                        :href="urlPessoa(cheque.codpessoa)"
                        target="_blank"
                        class="text-primary"
                        style="text-decoration: none"
                        >{{ cheque.pessoa?.pessoa }}</a
                      >
                    </q-item-label>
                    <q-item-label caption>Cliente</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="account_balance_wallet" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ cheque.contacorrente }}</q-item-label>
                    <q-item-label caption>Conta Corrente</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="tag" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ cheque.numero }}</q-item-label>
                    <q-item-label caption>Número</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="cheque.cmc7" class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="qr_code" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ cheque.cmc7 }}</q-item-label>
                    <q-item-label caption>CMC7</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="cheque.repasse" class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="move_up" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataData(cheque.repasse) }}</q-item-label>
                    <q-item-label caption>Data Repasse</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="cheque.destino" class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="place" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ cheque.destino }}</q-item-label>
                    <q-item-label caption>Destino</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="cheque.observacao" class="col-12">
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="white-space: pre-line">{{
                      cheque.observacao
                    }}</q-item-label>
                    <q-item-label caption>Observações</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Emitentes -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header class="row items-center no-wrap">
                Emitentes
                <q-badge rounded color="grey-6" :label="emitentes.length" class="q-ml-xs" />
              </q-item-label>
              <q-list separator v-if="emitentes.length">
                <q-item v-for="emit in emitentes" :key="emit.codchequeemitente">
                  <q-item-section>
                    <q-item-label class="text-weight-medium">{{ emit.emitente }}</q-item-label>
                    <q-item-label caption v-if="emit.cnpj">
                      CNPJ/CPF {{ formataCnpjCpf(emit.cnpj) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
              <q-card-section v-else class="text-grey-7">Nenhum emitente</q-card-section>
            </q-card>
          </div>

          <!-- Repasse -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header class="row items-center no-wrap">
                Repasse
                <q-badge rounded color="grey-6" :label="repasses.length" class="q-ml-xs" />
              </q-item-label>
              <q-list separator v-if="repasses.length">
                <q-item
                  v-for="r in repasses"
                  :key="r.repasse.codchequerepasse"
                  :to="{
                    name: 'cheque-repasse-detalhe',
                    params: { codchequerepasse: r.repasse.codchequerepasse },
                  }"
                  :class="{ 'bg-grey-2': !!r.repasse.inativo }"
                >
                  <q-item-section>
                    <q-item-label class="text-primary text-weight-bold">
                      Repasse {{ formataCodigo(r.repasse.codchequerepasse) }}
                      <q-badge v-if="r.repasse.inativo" color="orange-7" class="q-ml-xs">
                        Inativo
                      </q-badge>
                    </q-item-label>
                    <q-item-label caption>{{ r.repasse.portador?.portador }}</q-item-label>
                    <q-item-label caption v-if="r.repasse.observacoes">
                      {{ r.repasse.observacoes }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label class="text-weight-medium">
                      {{ formataData(r.repasse.data) }}
                    </q-item-label>
                    <q-item-label caption v-if="r.compensacao">
                      Comp. {{ formataData(r.compensacao) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
              <q-card-section v-else class="text-grey-7">Cheque ainda não repassado</q-card-section>
            </q-card>
          </div>

          <!-- Título vinculado (cobrança / liquidação) -->
          <div v-if="cheque.codtitulo" class="col-12">
            <q-card flat bordered>
              <q-item-label header>Título vinculado</q-item-label>
              <q-list>
                <q-item :to="{ name: 'titulo-detalhe', params: { codtitulo: cheque.codtitulo } }">
                  <q-item-section>
                    <q-item-label class="text-primary text-weight-bold">
                      Título {{ formataCodigo(cheque.codtitulo) }}
                      <span v-if="cheque.titulo?.numero">— {{ cheque.titulo.numero }}</span>
                    </q-item-label>
                    <q-item-label caption v-if="cheque.titulo?.vencimento">
                      Vencimento {{ formataData(cheque.titulo.vencimento) }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side v-if="cheque.titulo?.valor != null">
                    <q-item-label class="text-weight-medium">
                      R$ {{ formataNumero(Math.abs(cheque.titulo.valor)) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
        </div>
      </template>
    </div>

    <q-inner-loading :showing="loading" color="primary" />
  </q-page>
</template>
