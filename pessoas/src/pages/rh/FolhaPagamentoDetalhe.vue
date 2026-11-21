<script setup>
import { computed, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataCnpjCpf, formataData, formataNumero } from '@components/formatters'
import { folhaPagamentoStore } from 'src/stores/folhaPagamento'

// Detalhe do lote da folha (TASK-291). O título é do Financeiro: a baixa é no
// app de contas, e no contas ele fica travado (só o lote altera ou inativa).

const $q = useQuasar()
const route = useRoute()
const sFolha = folhaPagamentoStore()
const { lote } = storeToRefs(sFolha)

const codfolhapagamento = computed(() => Number(route.params.codfolhapagamento))

const urlTitulo = computed(() =>
  lote.value?.codtitulo ? `${process.env.CONTAS_URL}/titulo/${lote.value.codtitulo}` : null,
)

const corSituacao = computed(() => {
  if (!lote.value) return 'grey'
  if (lote.value.inativo) return 'grey'
  if (lote.value.titulo_situacao === 'Baixado') return 'green'
  if (lote.value.titulo_situacao === 'Aberto') return 'orange'
  return 'blue-grey'
})

const inativar = () => {
  $q.dialog({
    title: 'Inativar lote',
    message: 'O título do lote será estornado no contas. Continuar?',
    cancel: true,
  }).onOk(() => sFolha.inativarLote(codfolhapagamento.value))
}

const carregar = () => sFolha.carregarLote(codfolhapagamento.value)

watch(codfolhapagamento, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Lote da folha</span>
    </template>

    <template #botaoVoltar>
      <q-btn
        flat
        dense
        round
        :to="{ name: 'rhFolhaPagamentoLista' }"
        icon="arrow_back"
        aria-label="Voltar"
      />
    </template>

    <template #content>
      <q-page>
        <div
          v-if="lote && lote.codfolhapagamento === codfolhapagamento"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- CABEÇALHO -->
          <q-card flat bordered class="q-mb-md" :class="lote.inativo ? 'bg-grey-3' : ''">
            <q-item class="q-py-md">
              <q-item-section avatar>
                <q-avatar color="amber" text-color="white" size="80px" icon="request_quote" />
              </q-item-section>
              <q-item-section>
                <div class="text-h4 text-grey-9">{{ lote.tipo_descricao }}</div>
                <div class="text-subtitle1 text-grey-7">{{ lote.filial }}</div>
                <div class="text-caption text-grey-7">
                  Pagar em {{ formataData(lote.pagamento) }}
                  <template v-if="lote.observacao"> · {{ lote.observacao }}</template>
                </div>
              </q-item-section>
              <q-item-section side top>
                <div class="row items-center no-wrap">
                  <q-btn
                    v-if="!lote.inativo"
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="download"
                    @click="sFolha.baixarArquivoBb(lote.codfolhapagamento)"
                  >
                    <q-tooltip
                      >Arquivo BB — importar em Folhas de Pagamento (CPF e valor)</q-tooltip
                    >
                  </q-btn>
                  <q-btn
                    v-if="lote.editavel"
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    :to="{
                      name: 'rhFolhaPagamentoEditar',
                      params: { codfolhapagamento: lote.codfolhapagamento },
                    }"
                  >
                    <q-tooltip>Alterar (o título acompanha)</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-if="lote.editavel"
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="pause"
                    @click="inativar()"
                  >
                    <q-tooltip>Inativar e estornar o título</q-tooltip>
                  </q-btn>
                  <MgInfoCriacao :registro="lote" />
                </div>
              </q-item-section>
            </q-item>

            <q-separator />

            <q-card-section class="row q-col-gutter-md">
              <div class="col-6 col-sm-3">
                <div class="text-caption text-grey-7">Total</div>
                <div class="text-h6 text-grey-9">R$ {{ formataNumero(lote.valor) }}</div>
              </div>
              <div class="col-6 col-sm-3">
                <div class="text-caption text-grey-7">Colaboradores</div>
                <div class="text-h6 text-grey-9">{{ lote.quantidade }}</div>
              </div>
              <div class="col-12 col-sm-6">
                <div class="text-caption text-grey-7">Título no contas</div>
                <div class="row items-center q-gutter-sm">
                  <a :href="urlTitulo" target="_blank" class="text-primary text-h6">
                    {{ lote.titulo }}
                    <q-tooltip>Abrir o título no app de Contas</q-tooltip>
                  </a>
                  <q-badge
                    :color="corSituacao"
                    :label="lote.inativo ? 'Lote inativo' : lote.titulo_situacao"
                  />
                </div>
              </div>
            </q-card-section>
          </q-card>

          <!-- COLABORADORES -->
          <q-card flat bordered>
            <q-card-section class="text-grey-9 text-overline">COLABORADORES</q-card-section>
            <q-markup-table v-if="lote.colaboradores.length" flat separator="horizontal" wrap-cells>
              <thead>
                <tr class="text-left">
                  <th>Código</th>
                  <th>Colaborador</th>
                  <th class="gt-xs">CPF</th>
                  <th class="text-right">Líquido</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="c in lote.colaboradores" :key="c.codfolhapagamentocolaborador">
                  <td class="text-grey-7">{{ c.numerocontabilidade || '—' }}</td>
                  <td>{{ c.nome }}</td>
                  <td class="text-grey-7 gt-xs">{{ formataCnpjCpf(c.cpf, c.fisica) }}</td>
                  <td class="text-right">{{ formataNumero(c.valor) }}</td>
                </tr>
              </tbody>
            </q-markup-table>
            <MgEmptyState v-else icon="groups">Nenhum colaborador no lote.</MgEmptyState>
          </q-card>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
