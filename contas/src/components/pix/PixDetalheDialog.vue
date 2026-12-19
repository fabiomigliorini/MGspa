<script setup>
// Detalhes de um PIX recebido ou de uma cobrança PIX pendente (tela de PIX). As ações do PIX
// novo ficam aqui (baixar títulos, adiantamento, marcar como utilizado); o marcado à mão
// desmarca.
import { computed } from 'vue'
import LogoPagamento from '@components/cobranca/LogoPagamento.vue'
import { logo } from '@components/cobranca/logos.js'
import {
  formataCodigo,
  formataCpf,
  formataCnpj,
  formataNumero,
  formataTimestamp,
} from '@components/formatters'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // linha da lista: PIX recebido (com codpix) ou cobrança pendente (sem codpix)
  item: { type: Object, default: null },
})

const emit = defineEmits(['update:modelValue', 'adiantamento', 'marcar', 'desmarcar'])

const pendente = computed(() => props.item?.codpix == null)
const logoBanco = (item) => logo(`/bancos/${item.codbanco}.svg`) ?? logo('/bancos/pix.svg')
const urlNegocio = (codnegocio) => `${process.env.NEGOCIOS_URL}/negocio/${codnegocio}`
const origemQr = (item) => [item.usuariocobranca, item.pdv].filter(Boolean).join(' · ')
</script>

<template>
  <q-dialog :model-value="modelValue" @update:model-value="emit('update:modelValue', $event)">
    <q-card v-if="item" flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-item-label header class="text-h6">
        <template v-if="pendente">Cobrança PIX aguardando pagamento</template>
        <template v-else>PIX recebido</template>
      </q-item-label>
      <q-separator inset />

      <q-list class="row col scroll">
        <q-item class="col-12 col-sm-6">
          <q-item-section avatar>
            <q-icon name="payments" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label :class="pendente ? 'text-red-9 text-weight-bold' : 'text-weight-bold'">
              {{ formataNumero(item.valor) }}
            </q-item-label>
            <q-item-label caption>Valor</q-item-label>
          </q-item-section>
        </q-item>

        <q-item class="col-12 col-sm-6">
          <q-item-section avatar>
            <q-icon name="schedule" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ formataTimestamp(item.horario) }}</q-item-label>
            <q-item-label caption>
              <template v-if="pendente">Cobrança criada em</template>
              <template v-else>Recebido em</template>
            </q-item-label>
          </q-item-section>
        </q-item>

        <q-item v-if="pendente && item.vencimento" class="col-12 col-sm-6">
          <q-item-section avatar>
            <q-icon name="event" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ formataTimestamp(item.vencimento) }}</q-item-label>
            <q-item-label caption>Vence em</q-item-label>
          </q-item-section>
        </q-item>

        <q-item v-if="item.nome || !pendente" class="col-12 col-sm-6">
          <q-item-section avatar>
            <q-icon name="person" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label v-if="item.nome">{{ item.nome }}</q-item-label>
            <q-item-label v-else class="text-grey-6">Cliente não identificado</q-item-label>
            <q-item-label caption>
              <template v-if="pendente">Quem vai pagar</template>
              <template v-else>Pagador</template>
            </q-item-label>
          </q-item-section>
        </q-item>

        <q-item v-if="item.cpf || item.cnpj" class="col-12 col-sm-6">
          <q-item-section avatar>
            <q-icon name="badge" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ formataCpf(item.cpf) }} {{ formataCnpj(item.cnpj) }}</q-item-label>
            <q-item-label caption>CPF/CNPJ</q-item-label>
          </q-item-section>
        </q-item>

        <q-item v-if="item.infopagador" class="col-12">
          <q-item-section avatar>
            <q-icon name="chat" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ item.infopagador }}</q-item-label>
            <q-item-label caption>Mensagem do pagador</q-item-label>
          </q-item-section>
        </q-item>

        <q-item class="col-12 col-sm-6">
          <q-item-section avatar>
            <LogoPagamento :logo="logoBanco(item)" size="24px" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ item.portador }}</q-item-label>
            <q-item-label caption>Portador</q-item-label>
          </q-item-section>
        </q-item>

        <q-item v-if="item.codpixcob" class="col-12 col-sm-6">
          <q-item-section avatar>
            <q-icon name="qr_code" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ origemQr(item) || 'QR Code' }}</q-item-label>
            <q-item-label caption>
              QR Code gerado por
              <template v-if="!pendente && item.cobrancacriacao">
                em {{ formataTimestamp(item.cobrancacriacao) }}
              </template>
            </q-item-label>
          </q-item-section>
        </q-item>

        <q-item v-if="item.codnegocio" class="col-12 col-sm-6">
          <q-item-section avatar>
            <q-icon name="shopping_cart" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>
              <a
                :href="urlNegocio(item.codnegocio)"
                target="_blank"
                class="text-primary"
                style="text-decoration: none"
              >
                Negocio #{{ String(item.codnegocio).padStart(8, '0') }}
              </a>
            </q-item-label>
            <q-item-label caption>Negócio</q-item-label>
          </q-item-section>
        </q-item>

        <template v-if="!pendente">
          <q-item v-if="item.codpagamento" class="col-12 col-sm-6">
            <q-item-section avatar>
              <q-icon name="receipt" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>
                <router-link
                  :to="{ name: 'pagamento-detalhe', params: { id: item.codpagamento } }"
                  class="text-primary"
                  style="text-decoration: none"
                >
                  Pagamento {{ formataCodigo(item.codpagamento) }}
                </router-link>
              </q-item-label>
              <q-item-label caption>Utilizado no pagamento</q-item-label>
            </q-item-section>
          </q-item>
          <q-item v-else-if="item.utilizacao" class="col-12 col-sm-6">
            <q-item-section avatar>
              <q-icon name="done" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>
                <template v-if="item.usuarioutilizacao">{{ item.usuarioutilizacao }}, </template>
                {{ formataTimestamp(item.utilizacao) }}
              </q-item-label>
              <q-item-label caption>Marcado como utilizado</q-item-label>
            </q-item-section>
          </q-item>
          <q-item v-else class="col-12 col-sm-6">
            <q-item-section avatar>
              <q-icon name="hourglass_empty" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label class="text-blue-9">Novo</q-item-label>
              <q-item-label caption>Situação</q-item-label>
            </q-item-section>
          </q-item>
        </template>

        <q-item v-if="item.txid" class="col-12">
          <q-item-section avatar>
            <q-icon name="tag" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="ellipsis">{{ item.txid }}</q-item-label>
            <q-item-label caption>TXID</q-item-label>
          </q-item-section>
        </q-item>

        <q-item v-if="item.e2eid" class="col-12">
          <q-item-section avatar>
            <q-icon name="fingerprint" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="ellipsis">{{ item.e2eid }}</q-item-label>
            <q-item-label caption>E2EID</q-item-label>
          </q-item-section>
        </q-item>
      </q-list>

      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
        <template v-if="!pendente && !item.utilizacao">
          <q-btn
            flat
            label="Baixar títulos"
            color="primary"
            :to="{ name: 'pagamento-novo', query: { codpix: item.codpix } }"
          />
          <q-btn flat label="Adiantamento" color="primary" @click="emit('adiantamento', item)" />
          <q-btn flat label="Marcar como utilizado" color="primary" @click="emit('marcar', item)" />
        </template>
        <q-btn
          v-else-if="!pendente && !item.codpagamento"
          flat
          label="Desmarcar"
          color="primary"
          @click="emit('desmarcar', item)"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
