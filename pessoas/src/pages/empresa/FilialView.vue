<script>
import { formataCodigo, formataTimestamp } from '@components/formatters'
import { ref, onMounted, defineAsyncComponent, computed } from 'vue'
import { empresaStore } from 'src/stores/empresa'
import { useQuasar } from 'quasar'
import { useRoute, useRouter } from 'vue-router'
export default {
  components: {
    MGLayout: defineAsyncComponent(() => import('layouts/MGLayout.vue')),
    CardFilialSimples: defineAsyncComponent(
      () => import('components/empresa/CardFilialSimples.vue'),
    ),
  },

  setup() {
    const sEmpresa = empresaStore()
    const $q = useQuasar()
    const route = useRoute()
    const router = useRouter()
    const loading = ref(false)
    const erro = ref(false)

    const formatarCodigo = (cod) => {
      if (!cod) return ''
      return formataCodigo(cod)
    }

    const criacaoFormatada = computed(() => {
      if (!sEmpresa.filial.criacao) return '-'
      return formataTimestamp(sEmpresa.filial.criacao)
    })

    const alteracaoFormatada = computed(() => {
      if (!sEmpresa.filial.alteracao) return '-'
      return formataTimestamp(sEmpresa.filial.alteracao)
    })

    const carregarFilial = async () => {
      loading.value = true
      erro.value = false
      try {
        await sEmpresa.getFilial(route.params.codfilial)
        if (!sEmpresa.filial || !sEmpresa.filial.codfilial) {
          erro.value = true
          $q.notify({
            color: 'red-5',
            textColor: 'white',
            icon: 'error',
            message: 'Filial não encontrada',
          })
        }
      } catch (error) {
        console.log(error)
        erro.value = true
        $q.notify({
          color: 'red-5',
          textColor: 'white',
          icon: 'error',
          message: 'Erro ao carregar filial',
        })
      } finally {
        loading.value = false
      }
    }

    const confirmarExclusao = () => {
      $q.dialog({
        title: 'Confirmar Exclusão',
        message: `Para excluir a filial "${sEmpresa.filial.filial}", digite EXCLUIR abaixo:`,
        prompt: {
          model: '',
          type: 'text',
          isValid: (val) => val === 'EXCLUIR',
        },
        cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
        ok: { label: 'Excluir', color: 'red-5', flat: true },
      }).onOk(async () => {
        try {
          await sEmpresa.removerFilial(sEmpresa.filial.codfilial)
          $q.notify({
            color: 'green-5',
            textColor: 'white',
            icon: 'check',
            message: 'Filial excluída com sucesso!',
          })
          router.push('/empresa/' + sEmpresa.filial.codempresa)
        } catch (error) {
          $q.notify({
            color: 'red-5',
            textColor: 'white',
            icon: 'error',
            message: error.response?.data?.message || 'Erro ao excluir filial',
          })
        }
      })
    }

    onMounted(() => {
      carregarFilial()
    })

    return {
      sEmpresa,
      loading,
      erro,
      formatarCodigo,
      criacaoFormatada,
      alteracaoFormatada,
      confirmarExclusao,
    }
  },
}
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">
        <template v-if="sEmpresa.filial.codfilial">
          {{ sEmpresa.filial.Empresa?.empresa }} - filial
          {{ sEmpresa.filial.filial }}
        </template>
        <template v-else>Detalhes da Filial</template>
      </span>
    </template>

    <template #botaoVoltar>
      <q-btn
        flat
        dense
        round
        :to="'/empresa/' + sEmpresa.filial.codempresa"
        icon="arrow_back"
        aria-label="Voltar"
      />
    </template>

    <template #content>
      <q-page>
        <div v-if="!loading && erro" class="text-center q-pa-xl">
          <q-icon name="error_outline" size="64px" color="grey" />
          <div class="text-h6 text-grey q-mt-md">Filial não encontrada</div>
          <q-btn
            flat
            color="primary"
            label="Voltar para empresas"
            icon="arrow_back"
            to="/empresa"
            class="q-mt-md"
          />
        </div>

        <div
          v-if="!loading && !erro && sEmpresa.filial?.codfilial"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- Cabeçalho: ícone, código e nome da filial, empresa embaixo -->
          <div class="row items-center no-wrap q-mb-md">
            <q-avatar color="grey-8" text-color="grey-4" icon="store" />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">
                #{{ sEmpresa.filial.codfilial }} {{ sEmpresa.filial.filial }}
              </div>
              <div class="text-caption text-grey-7 ellipsis">
                {{ sEmpresa.filial.Empresa?.empresa }}
              </div>
            </div>
          </div>

          <div class="row q-col-gutter-md">
            <!-- COLUNA PRINCIPAL -->
            <div class="col-xs-12 col-md-8">
              <!-- CARD DETALHES -->
              <q-card bordered flat>
                <q-item-label header class="row items-center no-wrap">
                  Detalhes da Filial
                  <q-space />
                  <q-btn
                    flat
                    round
                    dense
                    icon="edit"
                    size="sm"
                    color="grey-7"
                    :to="'/filial/' + sEmpresa.filial.codfilial + '/editar'"
                  >
                    <q-tooltip>Editar</q-tooltip>
                  </q-btn>
                  <q-btn
                    flat
                    round
                    dense
                    icon="delete"
                    size="sm"
                    color="grey-7"
                    @click="confirmarExclusao"
                  >
                    <q-tooltip>Excluir</q-tooltip>
                  </q-btn>
                  <q-btn flat round dense icon="info" size="sm" color="grey-7">
                    <q-tooltip>
                      <div>Criado em: {{ criacaoFormatada }}</div>
                      <div>Alterado em: {{ alteracaoFormatada }}</div>
                    </q-tooltip>
                  </q-btn>
                </q-item-label>

                <q-list class="row">
                  <q-item class="col-12 col-sm-6">
                    <q-item-section avatar>
                      <q-icon name="tag" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ formatarCodigo(sEmpresa.filial.codfilial) }}</q-item-label>
                      <q-item-label caption>Código</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6">
                    <q-item-section avatar>
                      <q-icon name="business" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>
                        <q-btn
                          flat
                          dense
                          no-caps
                          padding="0"
                          color="primary"
                          :to="'/empresa/' + sEmpresa.filial.codempresa"
                          :label="sEmpresa.filial.Empresa?.empresa || sEmpresa.filial.codempresa"
                        />
                      </q-item-label>
                      <q-item-label caption>Empresa</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.filial.codpessoa">
                    <q-item-section avatar>
                      <q-icon name="person" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>
                        <q-btn
                          flat
                          dense
                          no-caps
                          padding="0"
                          color="primary"
                          :to="'/pessoa/' + sEmpresa.filial.codpessoa"
                          :label="sEmpresa.filial.Pessoa?.pessoa || sEmpresa.filial.codpessoa"
                        />
                      </q-item-label>
                      <q-item-label caption>Pessoa</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.filial.crt">
                    <q-item-section avatar>
                      <q-icon name="gavel" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ sEmpresa.filial.crt }}</q-item-label>
                      <q-item-label caption>CRT</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.filial.nfeserie">
                    <q-item-section avatar>
                      <q-icon name="receipt" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ sEmpresa.filial.nfeserie }}</q-item-label>
                      <q-item-label caption>Série NFe</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6">
                    <q-item-section avatar>
                      <q-icon name="send" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>
                        <q-badge
                          :color="sEmpresa.filial.emitenfe ? 'green' : 'grey'"
                          :label="sEmpresa.filial.emitenfe ? 'Sim' : 'Não'"
                        />
                      </q-item-label>
                      <q-item-label caption>Emite NFe</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.filial.nfseserie">
                    <q-item-section avatar>
                      <q-icon name="receipt_long" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ sEmpresa.filial.nfseserie }}</q-item-label>
                      <q-item-label caption>Série DPS (NFS-e)</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6">
                    <q-item-section avatar>
                      <q-icon name="send" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>
                        <q-badge
                          :color="sEmpresa.filial.emitenfse ? 'green' : 'grey'"
                          :label="sEmpresa.filial.emitenfse ? 'Sim' : 'Não'"
                        />
                      </q-item-label>
                      <q-item-label caption>Emite NFS-e</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6">
                    <q-item-section avatar>
                      <q-icon name="cloud_download" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>
                        <q-badge
                          :color="sEmpresa.filial.dfe ? 'green' : 'grey'"
                          :label="sEmpresa.filial.dfe ? 'Sim' : 'Não'"
                        />
                      </q-item-label>
                      <q-item-label caption>DF-e</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.filial.empresadominio">
                    <q-item-section avatar>
                      <q-icon name="domain" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ sEmpresa.filial.empresadominio }}</q-item-label>
                      <q-item-label caption>Empresa Domínio</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.filial.ultimonsu">
                    <q-item-section avatar>
                      <q-icon name="numbers" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ sEmpresa.filial.ultimonsu }}</q-item-label>
                      <q-item-label caption>Último NSU</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.filial.criacao">
                    <q-item-section avatar>
                      <q-icon name="event" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ criacaoFormatada }}</q-item-label>
                      <q-item-label caption>Criação</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item class="col-12 col-sm-6" v-if="sEmpresa.filial.alteracao">
                    <q-item-section avatar>
                      <q-icon name="update" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ alteracaoFormatada }}</q-item-label>
                      <q-item-label caption>Última Alteração</q-item-label>
                    </q-item-section>
                  </q-item>
                </q-list>
              </q-card>
            </div>

            <!-- COLUNA LATERAL -->
            <div class="col-xs-12 col-md-4">
              <div class="row q-col-gutter-md">
                <!-- CARD SIMPLES: percentuais do mes para a nota de servico (TASK-280) -->
                <div class="col-12" v-if="sEmpresa.filial.emitenfse">
                  <CardFilialSimples :codfilial="sEmpresa.filial.codfilial" />
                </div>

                <!-- CARD TOKENS -->
                <div
                  class="col-12"
                  v-if="
                    sEmpresa.filial.tokennfce ||
                    sEmpresa.filial.idtokennfce ||
                    sEmpresa.filial.tokenibpt
                  "
                >
                  <q-card bordered flat>
                    <q-item-label header>Tokens</q-item-label>

                    <q-list>
                      <q-item v-if="sEmpresa.filial.tokennfce">
                        <q-item-section avatar>
                          <q-icon name="key" color="grey-6" />
                        </q-item-section>
                        <q-item-section>
                          <q-item-label class="ellipsis" style="font-family: monospace">
                            {{ sEmpresa.filial.tokennfce }}
                          </q-item-label>
                          <q-item-label caption>Token NFCe</q-item-label>
                        </q-item-section>
                      </q-item>

                      <q-item v-if="sEmpresa.filial.idtokennfce">
                        <q-item-section avatar>
                          <q-icon name="pin" color="grey-6" />
                        </q-item-section>
                        <q-item-section>
                          <q-item-label>{{ sEmpresa.filial.idtokennfce }}</q-item-label>
                          <q-item-label caption>ID Token NFCe</q-item-label>
                        </q-item-section>
                      </q-item>

                      <q-item v-if="sEmpresa.filial.tokenibpt">
                        <q-item-section avatar>
                          <q-icon name="token" color="grey-6" />
                        </q-item-section>
                        <q-item-section>
                          <q-item-label class="ellipsis" style="font-family: monospace">
                            {{ sEmpresa.filial.tokenibpt }}
                          </q-item-label>
                          <q-item-label caption>Token IBPT</q-item-label>
                        </q-item-section>
                      </q-item>
                    </q-list>
                  </q-card>
                </div>

                <!-- CARD ACBR -->
                <div
                  class="col-12"
                  v-if="
                    sEmpresa.filial.acbrmonitorip ||
                    sEmpresa.filial.acbrmonitorporta ||
                    sEmpresa.filial.caminhomonitoracbr ||
                    sEmpresa.filial.caminhoredeacbr
                  "
                >
                  <q-card bordered flat>
                    <q-item-label header>ACBr Monitor</q-item-label>

                    <q-list>
                      <q-item
                        v-if="sEmpresa.filial.acbrmonitorip || sEmpresa.filial.acbrmonitorporta"
                      >
                        <q-item-section avatar>
                          <q-icon name="lan" color="grey-6" />
                        </q-item-section>
                        <q-item-section>
                          <q-item-label>
                            {{
                              [sEmpresa.filial.acbrmonitorip, sEmpresa.filial.acbrmonitorporta]
                                .filter(Boolean)
                                .join(':')
                            }}
                          </q-item-label>
                          <q-item-label caption>IP : Porta</q-item-label>
                        </q-item-section>
                      </q-item>

                      <q-item v-if="sEmpresa.filial.caminhomonitoracbr">
                        <q-item-section avatar>
                          <q-icon name="folder" color="grey-6" />
                        </q-item-section>
                        <q-item-section>
                          <q-item-label>{{ sEmpresa.filial.caminhomonitoracbr }}</q-item-label>
                          <q-item-label caption>Caminho Monitor</q-item-label>
                        </q-item-section>
                      </q-item>

                      <q-item v-if="sEmpresa.filial.caminhoredeacbr">
                        <q-item-section avatar>
                          <q-icon name="folder_shared" color="grey-6" />
                        </q-item-section>
                        <q-item-section>
                          <q-item-label>{{ sEmpresa.filial.caminhoredeacbr }}</q-item-label>
                          <q-item-label caption>Caminho Rede</q-item-label>
                        </q-item-section>
                      </q-item>
                    </q-list>
                  </q-card>
                </div>
              </div>
            </div>
          </div>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
