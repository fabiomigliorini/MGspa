<script setup>
// O item do caixa e quanto tem dele em cada caixa que já mexeu com ele (a contagem final do último
// período fechado de cada um mais as entradas e saídas depois dele, como o saldo do dinheiro; com
// o total): só os com saldo, ou também os zerados. Clicar no caixa abre os períodos dele em que o
// item mexeu, com as entradas e saídas. Embaixo, os tipos (descrição + preço) com saldo em algum
// caixa, cada um com o editar da descrição, que muda em tudo. Criação, editar, inativar e excluir no cabeçalho. A
// maquineta de parceiro não tem saldo nos caixas: mostra a conta corrente (o que devemos ao
// parceiro).
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import CaixaItemDialog from 'components/caixaItem/CaixaItemDialog.vue'
import CaixaItemFechamentosDialog from 'components/caixaItem/CaixaItemFechamentosDialog.vue'
import CaixaItemTipoDialog from 'components/caixaItem/CaixaItemTipoDialog.vue'
import CaixaItemContaCorrente from 'components/caixaItem/CaixaItemContaCorrente.vue'
import CaixaItemTituloDialog from 'components/caixaItem/CaixaItemTituloDialog.vue'
import CaixaItemAjusteDialog from 'components/caixaItem/CaixaItemAjusteDialog.vue'
import { formataNumero, formataTimestamp } from '@components/formatters'
import { useCaixaItemStore } from 'src/stores/caixaItemStore'

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const store = useCaixaItemStore()
const { item, saldos, tipos, conta, contaCorte, loading, salvando } = storeToRefs(store)

const codcaixaitem = computed(() => Number(route.params.codcaixaitem))
// o período da conta corrente da maquineta na URL (o corte do fim; sem ele, o em aberto)
const codcorte = computed(() =>
  route.params.codcaixaitemcorte ? Number(route.params.codcaixaitemcorte) : null,
)
const maquineta = computed(() => item.value?.modo === 'M')
const semSaldo = ref(false)
const caixas = computed(() =>
  semSaldo.value ? saldos.value : saldos.value.filter((s) => s.quantidade > 0),
)
// Resumo: em quantos caixas o item está, e o total de todos (com ou sem o filtro de baixo)
const caixasComSaldo = computed(() => saldos.value.filter((s) => s.quantidade > 0))
const totalGeral = computed(() => ({
  quantidade: caixasComSaldo.value.reduce((t, s) => t + s.quantidade, 0),
  total: caixasComSaldo.value.reduce((t, s) => t + s.total, 0),
}))

const excluir = () => {
  $q.dialog({
    title: 'Excluir',
    message: `Confirma excluir o item "${item.value.item}"?`,
    ok: { label: 'Excluir', color: 'red-5', flat: true },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
  }).onOk(async () => {
    if (await store.excluir(item.value)) router.push({ name: 'caixa-item' })
  })
}

onMounted(() => store.carregar(codcaixaitem.value, codcorte.value))
watch(codcaixaitem, (cod) => cod && store.carregar(cod, codcorte.value))
// a aba trocou a URL: carrega o período; uma ação levou a outro período (dividir, juntar): a URL
// acompanha
watch(codcorte, (corte) => {
  if (maquineta.value && conta.value && corte !== contaCorte.value) store.carregarConta(corte)
})
// (vigia o extrato, que é trocado a cada carga: o corte inválido na URL cai no em aberto e o
// contaCorte continua null)
watch(conta, () => {
  const corte = contaCorte.value
  if (!conta.value || corte === codcorte.value) return
  router.replace({
    name: 'caixa-item-detalhe',
    params: { codcaixaitem: codcaixaitem.value, codcaixaitemcorte: corte ?? undefined },
  })
})
</script>

<template>
  <q-page>
    <div v-if="item" class="q-pa-md" style="max-width: 1086px; margin: auto">
      <!-- Cabeçalho: inicial, nome e resumo; a maquineta mostra o saldo a pagar ao parceiro. No
           celular o saldo e as ações descem para a linha de baixo -->
      <div class="row items-center q-mb-md">
        <div class="col-12 col-sm row items-center no-wrap">
          <q-avatar color="grey-8" text-color="grey-4">{{ item.item.slice(0, 1) }}</q-avatar>
          <div class="col q-ml-md overflow-hidden">
            <div class="text-h5 ellipsis">{{ item.item }}</div>
            <div v-if="maquineta" class="text-caption text-grey-7 ellipsis">
              <q-badge
                v-if="item.inativo"
                color="orange-7"
                :label="`Inativa desde ${formataTimestamp(item.inativo)}`"
                class="q-mr-xs"
              />
              Maquineta de {{ item.pessoa }} · {{ item.filial }} · {{ item.contacontabil }}
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
          <q-space />
          <MgInfoCriacao :registro="item" />
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="refresh"
            :loading="salvando"
            @click="store.recalcularSaldo"
          >
            <q-tooltip>Recalcular saldo</q-tooltip>
          </q-btn>
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="edit"
            @click="store.abrirEditar(item)"
          >
            <q-tooltip>Editar</q-tooltip>
          </q-btn>
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            :icon="item.inativo ? 'play_arrow' : 'pause'"
            @click="store.alternarInativo(item)"
          >
            <q-tooltip>{{ item.inativo ? 'Reativar' : 'Inativar' }}</q-tooltip>
          </q-btn>
          <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluir">
            <q-tooltip>Excluir</q-tooltip>
          </q-btn>
        </div>
      </div>

      <!-- Resumo -->
      <div class="row q-col-gutter-md q-mb-md">
        <template v-if="maquineta">
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Filial</div>
              <div class="text-h6 text-grey-8 ellipsis q-px-sm">{{ item.filial }}</div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Comissão</div>
              <div class="text-h6 text-grey-8">
                {{ item.comissao !== null ? `${formataNumero(item.comissao)} %` : '—' }}
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Prazo de Vencimento</div>
              <div class="text-h6 text-grey-8">
                {{
                  item.prazo !== null ? `${item.prazo} ${item.prazo === 1 ? 'dia' : 'dias'}` : '—'
                }}
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Saldo a Pagar ao Parceiro</div>
              <div
                class="text-h6 text-weight-bold"
                :class="conta?.saldo < 0 ? 'text-red-8' : 'text-primary'"
              >
                R$ {{ formataNumero(conta?.saldo || 0) }}
              </div>
            </q-card>
          </div>
        </template>
        <template v-else>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Situação</div>
              <div class="q-my-xs">
                <q-badge
                  :color="item.inativo ? 'orange-7' : 'green-6'"
                  :label="item.inativo ? 'Inativo' : 'Ativo'"
                  class="text-subtitle2"
                />
              </div>
              <div v-if="item.inativo" class="text-caption text-grey-7">
                desde {{ formataTimestamp(item.inativo) }}
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Quantidade</div>
              <div class="text-h6 text-grey-8">{{ totalGeral.quantidade }} un.</div>
              <div class="text-caption text-grey-7">em todos os caixas</div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Total</div>
              <div class="text-h6 text-primary text-weight-bold">
                {{ formataNumero(totalGeral.total) }}
              </div>
            </q-card>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Caixas com Saldo</div>
              <div class="text-h6 text-grey-8">{{ caixasComSaldo.length }}</div>
              <div class="text-caption text-grey-7">de {{ saldos.length }} caixa(s)</div>
            </q-card>
          </div>
        </template>
      </div>

      <CaixaItemContaCorrente v-if="maquineta" class="q-mb-md" />

      <q-card v-else-if="saldos.length" flat bordered class="q-mb-md">
        <q-item-label header class="row items-center no-wrap">
          Saldo nos caixas
          <q-space />
          <q-btn
            flat
            dense
            round
            size="sm"
            :color="semSaldo ? 'primary' : 'grey-7'"
            :icon="semSaldo ? 'visibility' : 'visibility_off'"
            @click="semSaldo = !semSaldo"
          >
            <q-tooltip>
              {{ semSaldo ? 'Mostrar só os caixas com saldo' : 'Mostrar caixas sem saldo' }}
            </q-tooltip>
          </q-btn>
        </q-item-label>
        <q-list v-if="caixas.length" separator>
          <q-item
            v-for="s in caixas"
            :key="s.codportador"
            clickable
            @click="store.abrirFechamentos(s)"
          >
            <q-item-section>
              <q-item-label>{{ s.portador }}</q-item-label>
              <q-item-label caption>{{ s.detalhe || 'Nenhum' }}</q-item-label>
              <q-item-label caption>
                <template v-if="s.contado">
                  Contado no fechamento de {{ formataTimestamp(s.fim) }}
                  <template v-if="s.entradas"> + entradas e saídas depois</template>
                </template>
                <template v-else-if="s.fim && s.entradas">
                  Entradas e saídas depois do fechamento de {{ formataTimestamp(s.fim) }}
                </template>
                <template v-else-if="s.entradas">
                  Entradas e saídas desde a abertura, ainda sem fechamento
                </template>
                <template v-else-if="s.fim">
                  Zerado no fechamento de {{ formataTimestamp(s.fim) }}
                </template>
              </q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-item-label>{{ formataNumero(s.total) }}</q-item-label>
              <q-item-label caption>{{ s.quantidade }} un.</q-item-label>
            </q-item-section>
          </q-item>
        </q-list>
        <q-card-section v-else class="text-grey-7">Nenhum caixa com saldo.</q-card-section>
      </q-card>
      <MgEmptyState v-else-if="!loading" icon="inventory_2" class="q-mb-md">
        Nenhum caixa mexeu com este item.
      </MgEmptyState>

      <q-card v-if="tipos.length" flat bordered class="q-mb-md">
        <q-item-label header>Descrições</q-item-label>
        <q-list separator>
          <q-item v-for="t in tipos" :key="`${t.preco}|${t.descricao}`">
            <q-item-section>
              <q-item-label :class="t.descricao ? '' : 'text-grey-6'">
                {{ t.descricao || '(sem descrição)' }}
              </q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-item-label>{{ formataNumero(t.preco) }}</q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="edit"
                @click="store.abrirTipo(t)"
              >
                <q-tooltip>Editar descrição</q-tooltip>
              </q-btn>
            </q-item-section>
          </q-item>
        </q-list>
      </q-card>
    </div>

    <q-inner-loading :showing="loading" color="primary" />
    <CaixaItemDialog />
    <CaixaItemFechamentosDialog />
    <CaixaItemTipoDialog />
    <CaixaItemTituloDialog />
    <CaixaItemAjusteDialog />
  </q-page>
</template>
