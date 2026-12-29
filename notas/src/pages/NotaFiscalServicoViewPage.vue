<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useQuasar, copyToClipboard } from 'quasar'
import { useNotaFiscalServicoStore } from '../stores/notaFiscalServicoStore'
import {
  getNfseStatusLabel,
  getNfseStatusColor,
  getNfseStatusIcon,
  formataCodigoTributacaoNacional,
  formataNbs,
} from '../constants/notaFiscalServico'
import {
  formataCnpjCpf,
  formataTimestamp,
  formataData,
  formataNumero,
  formataNumeroNota,
  formataChave,
  formataCodigo,
} from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgNotaFiscalServicoAcoes from '@components/MgNotaFiscalServicoAcoes.vue'
import api from '../services/api'

const router = useRouter()
const route = useRoute()
const $q = useQuasar()
const store = useNotaFiscalServicoStore()

const nota = computed(() => store.nota)
const editavel = computed(() => nota.value && ['DIG', 'ERR'].includes(nota.value.status))
const acoesRef = ref(null)
const pessoasUrl = process.env.PESSOAS_URL
const negociosUrl = process.env.NEGOCIOS_URL

async function carregar(force = false) {
  try {
    await store.fetchNota(route.params.codnotafiscalservico, force)
  } catch (error) {
    $q.notify({
      color: 'red-5',
      icon: 'error',
      message: 'Erro ao carregar a nota de serviço',
      caption: error?.response?.data?.message || error?.message,
    })
  }
}

// As acoes devolvem a nota atualizada: usa o payload em vez de buscar de novo
function onAcaoConcluida(acao, notaAtualizada) {
  if (acao === 'excluir') {
    store.removerDaLista(notaAtualizada?.codnotafiscalservico)
    router.push({ name: 'notas-servico' })
    return
  }
  if (!notaAtualizada) return carregar(true)
  store.setNota(notaAtualizada)
  if (acao === 'duplicar') {
    router.push({
      name: 'nota-servico-view',
      params: { codnotafiscalservico: notaAtualizada.codnotafiscalservico },
    })
  }
  // A substituta nasce para ser corrigida: abre direto no formulario
  if (acao === 'substituir') {
    router.push({
      name: 'nota-servico-edit',
      params: { codnotafiscalservico: notaAtualizada.codnotafiscalservico },
    })
  }
}

// Substituicao (TASK-279 #5): "NFS-e 123", "DPS 000.025 - Série 1" ou em digitacao
function descricaoNota(n) {
  if (n.nfsenumero) return `NFS-e ${n.nfsenumero}`
  if (n.numero) return `DPS ${formataNumeroNota(n.numero)} - Série ${n.serie}`
  return 'Nota em digitação'
}

function copiarChave() {
  copyToClipboard(nota.value.nfsechave).then(() =>
    $q.notify({ color: 'green-5', icon: 'done', message: 'Chave copiada' }),
  )
}

// F9 envia, como na nota fiscal
function onKeyDown(event) {
  if (event.key === 'F9' && acoesRef.value?.podeEnviar) {
    event.preventDefault()
    acoesRef.value.enviar()
  }
}

onMounted(() => {
  carregar()
  window.addEventListener('keydown', onKeyDown)
})

onUnmounted(() => {
  window.removeEventListener('keydown', onKeyDown)
})

watch(
  () => route.params.codnotafiscalservico,
  (novo, antigo) => {
    if (novo && novo !== antigo) carregar()
  },
)
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <div v-if="store.loadingNota && !nota" class="row justify-center q-py-xl">
        <q-spinner color="primary" size="3em" />
      </div>

      <template v-else-if="nota">
        <!-- Cabeçalho: situação, título e resumo; ações da nota à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar
              :icon="getNfseStatusIcon(nota.status)"
              :color="getNfseStatusColor(nota.status)"
              text-color="white"
            />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">
                <template v-if="nota.nfsenumero">NFS-e {{ nota.nfsenumero }}</template>
                <template v-else-if="nota.numero">
                  DPS {{ formataNumeroNota(nota.numero) }} - Série {{ nota.serie }}
                </template>
                <template v-else>Nota de Serviço em Digitação</template>
              </div>
              <div class="text-caption text-grey-7 ellipsis">
                <template v-if="nota.pessoa">{{ nota.pessoa.fantasia }} · </template>
                {{ nota.filial?.filial }}
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <MgInfoCriacao :registro="nota" />
            <q-btn
              dense
              v-if="editavel"
              flat
              round
              size="sm"
              color="grey-7"
              icon="edit"
              :to="{
                name: 'nota-servico-edit',
                params: { codnotafiscalservico: nota.codnotafiscalservico },
              }"
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <MgNotaFiscalServicoAcoes
              ref="acoesRef"
              compact
              :nota="nota"
              :api="api"
              show-extras
              mostrar-excluir
              abrir-danfse-apos-enviar
              @action-completed="onAcaoConcluida"
            />
          </div>
        </div>

        <!-- Rejeição / erro do Sistema Nacional -->
        <q-banner
          v-if="nota.status === 'ERR' && nota.mensagem"
          class="bg-red-1 text-red-9 q-mb-md"
          rounded
        >
          <template v-slot:avatar>
            <q-icon name="error" color="negative" />
          </template>
          <div class="text-weight-bold">Não autorizada pelo Sistema Nacional</div>
          <div style="white-space: pre-line">{{ nota.mensagem }}</div>
        </q-banner>

        <!-- Resumo -->
        <div class="row q-col-gutter-md q-mb-md">
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Situação</div>
              <div class="q-my-xs">
                <q-badge :color="getNfseStatusColor(nota.status)" class="text-subtitle2">
                  <q-icon :name="getNfseStatusIcon(nota.status)" size="sm" class="q-mr-xs" />
                  {{ getNfseStatusLabel(nota.status) }}
                </q-badge>
              </div>
              <div v-if="nota.nfsecancelamento" class="text-caption text-grey-7">
                Cancelada em {{ formataTimestamp(nota.nfsecancelamento, 4, true) }}
              </div>
              <div v-else-if="nota.nfseautorizacao" class="text-caption text-grey-7">
                Autorizada em {{ formataTimestamp(nota.nfseautorizacao, 4, true) }}
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Emissão</div>
              <div class="text-h6 text-grey-8">
                {{ nota.emissao ? formataData(nota.emissao) : '-' }}
              </div>
              <div class="text-caption text-grey-7">
                Competência {{ formataData(nota.competencia) }}
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">ISS</div>
              <div class="text-h6 text-grey-8">
                {{ nota.issvalor != null ? 'R$ ' + formataNumero(nota.issvalor) : '-' }}
              </div>
              <div class="text-caption text-grey-7">
                {{ nota.issretido ? 'Retido pelo tomador' : 'Não retido' }}
                <template v-if="nota.issaliquota != null">
                  · {{ formataNumero(nota.issaliquota) }}%
                </template>
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Valor Líquido</div>
              <div class="text-h6 text-primary text-weight-bold">
                R$ {{ formataNumero(nota.valorliquido || 0) }}
              </div>
              <div class="text-caption text-grey-7">
                Serviço R$ {{ formataNumero(nota.valorservico || 0) }}
              </div>
            </q-card>
          </div>
        </div>

        <div class="row q-col-gutter-md">
          <!-- Nota -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Nota</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="store" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ nota.filial?.filial || '-' }}</q-item-label>
                    <q-item-label caption>Filial</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="tag" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      <template v-if="nota.numero">
                        {{ formataNumeroNota(nota.numero) }} - Série {{ nota.serie }}
                      </template>
                      <template v-else>Recebe no envio</template>
                    </q-item-label>
                    <q-item-label caption>DPS</q-item-label>
                  </q-item-section>
                </q-item>
                <!-- os negocios da nota: o do botao do negocio (TASK-292) ou os do agrupamento (TASK-384) -->
                <q-item v-if="nota.codnegocios?.length">
                  <q-item-section avatar>
                    <q-icon name="shopping_cart" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      <template v-for="(cod, i) in nota.codnegocios" :key="cod">
                        <span v-if="i">, </span>
                        <a
                          :href="`${negociosUrl}/negocio/${cod}`"
                          target="_blank"
                          class="text-primary"
                        >
                          {{ formataCodigo(cod) }}
                        </a>
                      </template>
                    </q-item-label>
                    <q-item-label caption>
                      {{ nota.codnegocios.length > 1 ? 'Negócios' : 'Negócio' }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="nota.justificativa">
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ nota.justificativa }}</q-item-label>
                    <q-item-label caption>Justificativa</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="nota.nfsechave">
                  <q-item-section avatar>
                    <q-icon name="key" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="font-family: monospace">{{
                      formataChave(nota.nfsechave)
                    }}</q-item-label>
                    <q-item-label caption>Chave de Acesso</q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-btn
                      dense
                      flat
                      round
                      size="sm"
                      color="grey-7"
                      icon="content_copy"
                      @click="copiarChave"
                    >
                      <q-tooltip>Copiar chave</q-tooltip>
                    </q-btn>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
          <!-- Tomador -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Tomador</q-item-label>
              <q-list v-if="nota.pessoa">
                <q-item>
                  <q-item-section avatar>
                    <q-icon :name="nota.pessoa.fisica ? 'person' : 'business'" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="text-h6">
                      <a
                        :href="`${pessoasUrl}/pessoa/${nota.pessoa.codpessoa}`"
                        target="_blank"
                        class="text-primary"
                        style="text-decoration: none"
                        >{{ nota.pessoa.fantasia }}</a
                      >
                    </q-item-label>
                    <q-item-label caption>{{ nota.pessoa.pessoa }}</q-item-label>
                    <q-item-label caption>
                      {{ formataCnpjCpf(nota.pessoa.cnpj, nota.pessoa.fisica) }}
                      <template v-if="nota.pessoa.ie"> · IE {{ nota.pessoa.ie }}</template>
                    </q-item-label>
                    <q-item-label v-if="nota.pessoa.emailnfe || nota.pessoa.telefone1" caption>
                      {{ nota.pessoa.emailnfe }}
                      <template v-if="nota.pessoa.telefone1">
                        · {{ nota.pessoa.telefone1 }}</template
                      >
                    </q-item-label>
                    <q-item-label v-if="nota.pessoa.endereco" caption>
                      {{ nota.pessoa.endereco }}, {{ nota.pessoa.numero }}
                      <template v-if="nota.pessoa.bairro"> · {{ nota.pessoa.bairro }}</template>
                    </q-item-label>
                    <q-item-label v-if="nota.pessoa.cidade" caption>
                      {{ nota.pessoa.cidade }} / {{ nota.pessoa.uf }}
                      <template v-if="nota.pessoa.cep"> · CEP {{ nota.pessoa.cep }}</template>
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
              <q-card-section v-else class="text-grey-7">Tomador não identificado</q-card-section>
            </q-card>
          </div>
          <!-- Serviço -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Serviço</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="description" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="text-weight-medium" style="white-space: pre-line">{{
                      nota.descricao
                    }}</q-item-label>
                    <q-item-label caption>Descrição do Serviço</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="gavel" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      <b>{{ formataCodigoTributacaoNacional(nota.tributacaonacional?.codigo) }}</b>
                      {{ nota.tributacaonacional?.descricao }}
                    </q-item-label>
                    <q-item-label caption>Código de Tributação Nacional</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="category" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      <b>{{ formataNbs(nota.nbs?.codigo) }}</b>
                      {{ nota.nbs?.descricao }}
                    </q-item-label>
                    <q-item-label caption>NBS</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="place" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ nota.cidadeprestacao?.cidade }}
                      <template v-if="nota.cidadeprestacao?.uf">
                        / {{ nota.cidadeprestacao.uf }}</template
                      >
                    </q-item-label>
                    <q-item-label caption>Local da Prestação</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="nota.observacoes">
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="white-space: pre-line">{{
                      nota.observacoes
                    }}</q-item-label>
                    <q-item-label caption>Observações</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
          <!-- Valores -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Valores</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="payments" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>R$ {{ formataNumero(nota.valorservico || 0) }}</q-item-label>
                    <q-item-label caption>Valor do Serviço</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="nota.valordescontoincondicionado">
                  <q-item-section avatar>
                    <q-icon name="remove_circle_outline" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label
                      >R$ {{ formataNumero(nota.valordescontoincondicionado || 0) }}</q-item-label
                    >
                    <q-item-label caption>Desconto Incondicionado</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="nota.valordescontocondicionado">
                  <q-item-section avatar>
                    <q-icon name="remove_circle_outline" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label
                      >R$ {{ formataNumero(nota.valordescontocondicionado || 0) }}</q-item-label
                    >
                    <q-item-label caption>Desconto Condicionado</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="nota.issretido">
                  <q-item-section avatar>
                    <q-icon name="account_balance" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{
                      nota.issvalor != null ? 'R$ ' + formataNumero(nota.issvalor) : '-'
                    }}</q-item-label>
                    <q-item-label caption
                      >{{
                        nota.issaliquota != null ? formataNumero(nota.issaliquota) + '%' : '-'
                      }}
                      de R$ {{ formataNumero(nota.basecalculo || 0) }}
                      (ISS Retido)
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="pie_chart" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{
                      nota.tributospercentual != null
                        ? formataNumero(nota.tributospercentual) + '%'
                        : '-'
                    }}</q-item-label>
                    <q-item-label caption>Tributos Aprox. (Simples)</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
          <!-- Substituição -->
          <div class="col-12" v-if="nota.substituida || nota.substituta">
            <q-card flat bordered>
              <q-item-label header>Substituição</q-item-label>
              <q-list separator>
                <q-item v-if="nota.substituida">
                  <q-item-section avatar>
                    <q-icon name="find_replace" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      <router-link
                        :to="{
                          name: 'nota-servico-view',
                          params: { codnotafiscalservico: nota.substituida.codnotafiscalservico },
                        }"
                        class="text-primary"
                        style="text-decoration: none"
                        >{{ descricaoNota(nota.substituida) }}</router-link
                      >
                      <q-badge :color="getNfseStatusColor(nota.substituida.status)" class="q-ml-sm">
                        {{ getNfseStatusLabel(nota.substituida.status) }}
                      </q-badge>
                    </q-item-label>
                    <q-item-label caption>Substitui a</q-item-label>
                    <q-item-label caption>
                      {{ nota.substituicaomotivodescricao }}
                      <template v-if="nota.substituicaojustificativa">
                        · {{ nota.substituicaojustificativa }}</template
                      >
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="nota.substituta">
                  <q-item-section avatar>
                    <q-icon name="find_replace" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      <router-link
                        :to="{
                          name: 'nota-servico-view',
                          params: { codnotafiscalservico: nota.substituta.codnotafiscalservico },
                        }"
                        class="text-primary"
                        style="text-decoration: none"
                        >{{ descricaoNota(nota.substituta) }}</router-link
                      >
                      <q-badge :color="getNfseStatusColor(nota.substituta.status)" class="q-ml-sm">
                        {{ getNfseStatusLabel(nota.substituta.status) }}
                      </q-badge>
                    </q-item-label>
                    <q-item-label caption>Substituída pela</q-item-label>
                    <q-item-label caption>
                      {{ nota.substituta.substituicaomotivodescricao }}
                      <template v-if="nota.substituta.substituicaojustificativa">
                        · {{ nota.substituta.substituicaojustificativa }}</template
                      >
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
        </div>
      </template>

      <q-card v-else flat bordered class="q-pa-xl text-center">
        <q-icon name="error" size="4em" color="negative" />
        <div class="text-h6 text-grey-7 q-mt-md">Nota de serviço não encontrada</div>
      </q-card>
    </div>
  </q-page>
</template>
