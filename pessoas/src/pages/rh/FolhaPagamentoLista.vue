<script setup>
import { onMounted } from 'vue'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataNumero } from '@components/formatters'
import { folhaPagamentoStore, TIPOS_FOLHA } from 'src/stores/folhaPagamento'

const sFolha = folhaPagamentoStore()
const { lotes, filtro } = storeToRefs(sFolha)

const STATUS = [
  { label: 'Ativos', value: 1 },
  { label: 'Inativos', value: 2 },
  { label: 'Todos', value: 9 },
]

const corSituacao = (lote) => {
  if (lote.inativo) return 'grey'
  if (lote.titulo_situacao === 'Baixado') return 'green'
  if (lote.titulo_situacao === 'Aberto') return 'orange'
  return 'blue-grey'
}

const rotuloSituacao = (lote) => (lote.inativo ? 'Inativo' : 'Título ' + lote.titulo_situacao)

onMounted(() => sFolha.carregarLotes())
</script>

<template>
  <MGLayout drawer>
    <template #tituloPagina>
      <span class="q-pl-sm">Folha de Pagamento</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <q-card flat bordered>
            <q-list separator v-if="lotes.length">
              <q-item
                v-for="l in lotes"
                :key="l.codfolhapagamento"
                clickable
                :to="{
                  name: 'rhFolhaPagamento',
                  params: { codfolhapagamento: l.codfolhapagamento },
                }"
                :class="l.inativo ? 'text-grey-6' : ''"
              >
                <q-item-section>
                  <q-item-label class="ellipsis text-weight-medium">
                    {{ l.tipo_descricao }} · {{ l.filial }}
                  </q-item-label>
                  <q-item-label caption class="ellipsis">
                    Pagar em {{ formataData(l.pagamento) }}
                    <template v-if="l.observacao"> · {{ l.observacao }}</template>
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-item-label class="text-weight-medium text-grey-9">
                    R$ {{ formataNumero(l.valor) }}
                  </q-item-label>
                  <q-item-label caption>{{ l.quantidade }} colaboradores</q-item-label>
                  <q-badge :color="corSituacao(l)" :label="rotuloSituacao(l)" />
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey-7" />
                </q-item-section>
              </q-item>
            </q-list>
            <MgEmptyState v-else icon="request_quote"
              >Nenhum lote da folha encontrado.</MgEmptyState
            >
          </q-card>
        </div>

        <q-page-sticky position="bottom-right" :offset="[18, 18]">
          <q-btn fab icon="add" color="primary" :to="{ name: 'rhFolhaPagamentoNovo' }">
            <q-tooltip anchor="center left" self="center right">Novo lote da folha</q-tooltip>
          </q-btn>
        </q-page-sticky>
      </q-page>
    </template>

    <template #drawer>
      <q-list>
        <q-item-label header>
          Filtros
          <q-btn icon="replay" flat round size="sm" color="grey-7" @click="sFolha.carregarLotes()">
            <q-tooltip>Atualizar</q-tooltip>
          </q-btn>
        </q-item-label>
      </q-list>
      <div class="q-px-md row q-col-gutter-md">
        <div class="col-12">
          <MgSelectFilial
            v-model="filtro.codfilial"
            clearable
            @update:model-value="sFolha.carregarLotes()"
          />
        </div>
        <div class="col-12">
          <MgSelect
            v-model="filtro.tipo"
            :options="TIPOS_FOLHA"
            label="Tipo"
            emit-value
            map-options
            clearable
            @update:model-value="sFolha.carregarLotes()"
          />
        </div>
        <div class="col-12">
          <MgInput
            v-model.number="filtro.ano"
            type="number"
            label="Ano do pagamento"
            clearable
            @change="sFolha.carregarLotes()"
            @clear="sFolha.carregarLotes()"
          />
        </div>
        <div class="col-12">
          <MgSelect
            v-model="filtro.inativo"
            :options="STATUS"
            label="Situação"
            emit-value
            map-options
            @update:model-value="sFolha.carregarLotes()"
          />
        </div>
      </div>
    </template>
  </MGLayout>
</template>
