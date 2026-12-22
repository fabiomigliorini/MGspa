<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { pessoaStore } from 'stores/pessoa'
import { useAuthStore } from 'src/stores'
import CardDetalhesPessoa from 'components/pessoa/CardDetalhesPessoa.vue'
import CardCliente from 'components/pessoa/CardCliente.vue'
import CardHistoricoCobranca from 'components/pessoa/CardHistoricoCobranca.vue'
import CardColaborador from 'components/pessoa/CardColaborador.vue'
import CardTelefone from 'components/pessoa/CardTelefone.vue'
import CardEmail from 'components/pessoa/CardEmail.vue'
import CardEndereco from 'components/pessoa/CardEndereco.vue'
import CardPessoaConta from 'components/pessoa/CardPessoaConta.vue'
import CardCartao from 'components/pessoa/CardCartao.vue'
import CardDependentes from 'components/pessoa/CardDependentes.vue'
import CardArquivos from 'components/pessoa/CardArquivos.vue'
import CardRegistroSpc from 'components/pessoa/CardRegistroSpc.vue'
import CardCertidoes from 'components/pessoa/CardCertidoes.vue'
import CardDocumentos from 'components/pessoa/CardDocumentos.vue'
import AvisoDesligamento from 'components/usuario/AvisoDesligamento.vue'
import MGLayout from 'layouts/MGLayout.vue'
import MgAvatarPessoa from '@components/midia/MgAvatarPessoa.vue'
import MgGaleriaPessoa from '@components/midia/MgGaleriaPessoa.vue'
import { tempoRelativo, formataNumero, formataData } from '@components/formatters'
import { verificaPassadoFuturo } from '@components/utils/datas'

const route = useRoute()
const sPessoa = pessoaStore()
const user = useAuthStore()

const usuariosAtivos = computed(() => (sPessoa.item?.UsuarioS || []).filter((u) => !u.inativo))

// o avatar do cabeçalho abre a principal na janela da galeria (sem foto, escolhe uma)
const galeria = ref(null)

// Quanto do limite de crédito o em aberto já usa, em %. Sem limite, não tem o que medir.
const usoCredito = computed(() => {
  const credito = Number(sPessoa.item?.credito)
  if (!(credito > 0)) return null
  return Math.round(((Number(sPessoa.item.aberto?.saldo) || 0) / credito) * 100)
})

// a pessoa aberta antes sai da tela antes de carregar a outra: sem isso o Editar abria com os
// dados dela e o Salvar gravava na nova (TASK-356)
function carregarPessoa(id) {
  if (sPessoa.item && String(sPessoa.item.codpessoa) !== String(id)) {
    sPessoa.item = null
  }
  sPessoa.get(id)
}

onMounted(() => {
  carregarPessoa(route.params.id)
})

watch(
  () => route.params.id,
  (novoId) => {
    if (novoId) {
      carregarPessoa(novoId)
    }
  },
)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Pessoa - Detalhes</span>
    </template>

    <template #botaoVoltar>
      <q-btn flat dense round :to="{ name: 'pessoa' }" icon="arrow_back" aria-label="Voltar" />
    </template>

    <template #content>
      <q-page>
        <div v-if="sPessoa.item" class="q-pa-md" style="max-width: 1086px; margin: auto">
          <!-- Cabeçalho: avatar (a foto principal), nome e razão social -->
          <div class="row items-center no-wrap q-mb-md">
            <MgAvatarPessoa
              :codpessoa="sPessoa.item.codpessoa"
              :size="$q.screen.lt.sm ? '72px' : '96px'"
              class="cursor-pointer"
              @click="galeria?.abrirPrincipal()"
            />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">{{ sPessoa.item.fantasia }}</div>
              <div class="text-caption text-grey-7 ellipsis">
                <q-badge v-if="sPessoa.item.inativo" color="orange-7" label="Inativo" />
                {{ sPessoa.item.pessoa }}
                <template v-if="sPessoa.item.inativo">
                  · inativo {{ tempoRelativo(sPessoa.item.inativo) }}
                </template>
              </div>
            </div>
          </div>

          <!-- Desligado ou inativo com usuário ativo: só avisa o RH (TASK-99) -->
          <AvisoDesligamento
            v-if="
              user.temPermissao('Recursos Humanos') &&
              sPessoa.item.desligamento &&
              usuariosAtivos.length
            "
            :desligamento="sPessoa.item.desligamento"
            :usuarios="usuariosAtivos"
            class="q-mb-md"
          />

          <!-- Resumo do cliente (financeiro) -->
          <div v-if="sPessoa.item.permissaoFinanceiro" class="row q-col-gutter-md q-mb-md">
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Em Aberto</div>
                <div
                  class="text-h6"
                  :class="
                    sPessoa.item.aberto.quantidade > 0 &&
                    verificaPassadoFuturo(sPessoa.item.aberto.vencimento)
                      ? 'text-red'
                      : 'text-grey-8'
                  "
                >
                  R$ {{ formataNumero(sPessoa.item.aberto.saldo || 0) }}
                </div>
                <div class="text-caption text-grey-7">
                  {{ sPessoa.item.aberto.quantidade || 0 }} título(s)
                </div>
              </q-card>
            </div>
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Vencimento</div>
                <template v-if="sPessoa.item.aberto.quantidade > 0">
                  <div
                    class="text-h6"
                    :class="
                      verificaPassadoFuturo(sPessoa.item.aberto.vencimento)
                        ? 'text-red'
                        : 'text-grey-8'
                    "
                  >
                    {{ formataData(sPessoa.item.aberto.vencimento) }}
                  </div>
                  <div class="text-caption text-grey-7">
                    {{
                      verificaPassadoFuturo(sPessoa.item.aberto.vencimento)
                        ? 'Mais atrasado'
                        : 'Primeiro vencimento'
                    }}
                    {{ tempoRelativo(sPessoa.item.aberto.vencimento) }}
                  </div>
                </template>
                <div v-else class="text-h6 text-grey-8">-</div>
              </q-card>
            </div>
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Limite de Crédito</div>
                <div class="row items-center justify-center no-wrap">
                  <q-circular-progress
                    v-if="usoCredito !== null"
                    :value="usoCredito"
                    size="40px"
                    :thickness="0.2"
                    :color="usoCredito > 100 ? 'red' : 'primary'"
                    track-color="grey-3"
                    show-value
                    class="text-grey-8 q-mr-sm"
                  >
                    {{ usoCredito }}%
                  </q-circular-progress>
                  <div class="text-h6 text-grey-8">
                    R$ {{ formataNumero(sPessoa.item.credito || 0) }}
                  </div>
                </div>
                <div v-if="sPessoa.item.creditobloqueado" class="text-caption text-red">
                  Crédito bloqueado
                </div>
                <div v-else class="text-caption text-grey-7">
                  Tolerância {{ sPessoa.item.toleranciaatraso || 0 }} dia(s)
                </div>
              </q-card>
            </div>
            <div class="col-xs-6 col-sm-3">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Desconto</div>
                <div class="text-h6 text-grey-8">{{ sPessoa.item.desconto || 0 }}%</div>
                <div class="text-caption text-grey-7 ellipsis">
                  {{ sPessoa.item.FormaPagamento?.formapagamento }}
                </div>
              </q-card>
            </div>
          </div>

          <div class="row q-col-gutter-md">
            <div class="col-xs-12 col-md-8">
              <div class="row q-col-gutter-md">
                <!-- CARD PESSOA -->
                <div class="col-12">
                  <card-detalhes-pessoa />
                </div>

                <!-- FOTOS -->
                <div class="col-12">
                  <MgGaleriaPessoa ref="galeria" :codpessoa="sPessoa.item.codpessoa" />
                </div>

                <!-- CLIENTE -->
                <div class="col-12" v-if="sPessoa.item?.permissaoFinanceiro">
                  <card-cliente />
                </div>

                <!-- COBRANCA -->
                <div class="col-12" v-if="sPessoa.item?.permissaoFinanceiro">
                  <card-historico-cobranca />
                </div>

                <!-- COLABORADOR -->
                <div class="col-12" v-if="sPessoa.item?.permissaoRH">
                  <card-colaborador />
                </div>
              </div>
            </div>
            <div class="col-xs-12 col-md-4">
              <div class="row q-col-gutter-md">
                <!-- TELEFONE -->
                <div class="col-12">
                  <card-telefone />
                </div>

                <!-- EMAIL -->
                <div class="col-12">
                  <card-email />
                </div>

                <!-- ENDERECO -->
                <div class="col-12">
                  <card-endereco />
                </div>

                <!-- DOCUMENTOS (assinatura eletrônica, TASK-337) -->
                <div
                  class="col-12"
                  v-if="user.temAlgumaPermissao(['Recursos Humanos', 'Gerente', 'Financeiro'])"
                >
                  <!-- a data de nascimento muda o alerta do menor: o card carrega de novo -->
                  <card-documentos
                    :codpessoa="sPessoa.item.codpessoa"
                    :key="sPessoa.item.nascimento"
                  />
                </div>

                <!-- CONTA -->
                <div class="col-12" v-if="sPessoa.item?.permissaoFinanceiro">
                  <card-pessoa-conta />
                </div>

                <!-- CARTOES (beneficio/corporativo) -->
                <div class="col-12" v-if="sPessoa.item?.permissaoRH && sPessoa.item?.permiteCartao">
                  <card-cartao />
                </div>

                <!-- DEPENDENTES -->
                <div class="col-12" v-if="sPessoa.item?.permissaoRH">
                  <card-dependentes />
                </div>

                <!-- ARQUIVOS -->
                <div class="col-12" v-if="sPessoa.item?.permissaoFinanceiro">
                  <card-arquivos />
                </div>

                <!-- SPC -->
                <div class="col-12" v-if="sPessoa.item?.permissaoFinanceiro">
                  <card-registro-spc />
                </div>

                <!-- CERT -->
                <div class="col-12" v-if="sPessoa.item?.permissaoRH">
                  <card-certidoes />
                </div>
              </div>
            </div>
          </div>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>

<style scoped></style>
