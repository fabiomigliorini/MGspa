<script setup>
import { formataNumero, formataTimestampCompleto, tempoRelativo } from '@components/formatters'
import { onMounted, ref } from 'vue'
import { Notify } from 'quasar'
import { pagarMeStore } from '@components/stores/pagarMeStore'

const sPagarMe = pagarMeStore()
// qual botão está rodando: só ele gira, os outros esperam
const rodando = ref(null)

const consultar = async (ped) => {
  rodando.value = 'consultar' + ped.codpagarmepedido
  try {
    sPagarMe.pedido = ped
    await sPagarMe.consultarPedido()
    await sPagarMe.consultarPedidosPendentes()
  } catch (error) {
    Notify.create({
      type: 'negative',
      message: error.response.data.message,
      timeout: 3000, // 3 segundos
      actions: [{ icon: 'close', color: 'white' }],
    })
  }
  rodando.value = null
}

const cancelar = async (ped) => {
  rodando.value = 'cancelar' + ped.codpagarmepedido
  try {
    sPagarMe.pedido = ped
    await sPagarMe.cancelarPedido()
    await sPagarMe.consultarPedidosPendentes()
  } catch (error) {
    Notify.create({
      type: 'negative',
      message: error.response.data.message,
      timeout: 3000, // 3 segundos
      actions: [{ icon: 'close', color: 'white' }],
    })
  }
  rodando.value = null
}

const atualizar = async () => {
  rodando.value = 'atualizar'
  try {
    await sPagarMe.consultarPedidosPendentes()
  } catch (error) {
    Notify.create({
      type: 'negative',
      message: error.response.data.message,
      timeout: 3000, // 3 segundos
      actions: [{ icon: 'close', color: 'white' }],
    })
  }
  rodando.value = null
}

const importar = async () => {
  rodando.value = 'importar'
  try {
    await sPagarMe.importarPedidosPendentes()
  } catch (error) {
    Notify.create({
      type: 'negative',
      message: error.response.data.message,
      timeout: 3000, // 3 segundos
      actions: [{ icon: 'close', color: 'white' }],
    })
  }
  rodando.value = null
}

onMounted(() => {
  atualizar()
})
</script>
<template>
  <q-page>
    <q-page-sticky position="bottom-right" :offset="[18, 18]">
      <q-btn
        @click="atualizar()"
        fab
        icon="refresh"
        color="secondary"
        :loading="rodando === 'atualizar'"
        :disable="!!rodando && rodando !== 'atualizar'"
      >
        <q-tooltip class="" :offset="[10, 10]"> Atualizar Listagem </q-tooltip>
      </q-btn>
      &nbsp;
      <q-btn
        @click="importar()"
        fab
        icon="cloud_sync"
        color="accent"
        :loading="rodando === 'importar'"
        :disable="!!rodando && rodando !== 'importar'"
      >
        <q-tooltip class="" :offset="[10, 10]"> Buscar Listagem da PagarMe </q-tooltip>
      </q-btn>
    </q-page-sticky>
    <div class="row q-pa-md q-pb-xl justify-center">
      <q-card flat bordered class="full-width" style="max-width: 650px">
        <q-list separator>
          <q-item v-for="ped in sPagarMe.pedidosPendentes" :key="ped.codpagarmepedido">
            <q-item-section avatar>
              <q-avatar color="primary" text-color="white">
                {{ ped.apelido?.charAt(0) }}
              </q-avatar>
            </q-item-section>

            <q-item-section>
              <q-item-label>
                R$
                <span class="text-weight-bold">
                  {{ formataNumero(ped.valor) }}
                </span>
                {{ ped.tipodescricao }}
                <template v-if="ped.parcelas > 1">
                  {{ ped.parcelas }}
                  parcelas
                </template>
              </q-item-label>
              <q-item-label caption>
                {{ ped.idpedido }}
              </q-item-label>
              <q-item-label caption>
                POS {{ ped.pos }} ({{ ped.codfilial }} - {{ ped.apelido }})
              </q-item-label>
              <q-item-label caption v-if="ped.codnegocio">
                Negócio {{ ped.codnegocio }}
              </q-item-label>
              <q-item-label caption>
                {{ tempoRelativo(ped.criacao) }}
                {{ formataTimestampCompleto(ped.criacao) }}
              </q-item-label>
            </q-item-section>

            <q-item-section side>
              <div class="text-grey-8">
                <q-btn
                  dense
                  size="15px"
                  flat
                  round
                  color="grey-7"
                  icon="point_of_sale"
                  :to="'/negocio/' + ped.codnegocio"
                  v-if="ped.codnegocio"
                />
                <q-btn
                  dense
                  size="15px"
                  flat
                  round
                  color="grey-7"
                  icon="refresh"
                  @click="consultar(ped)"
                  :loading="rodando === 'consultar' + ped.codpagarmepedido"
                  :disable="!!rodando && rodando !== 'consultar' + ped.codpagarmepedido"
                />
                <q-btn
                  dense
                  size="15px"
                  flat
                  round
                  color="grey-7"
                  icon="cancel"
                  @click="cancelar(ped)"
                  :loading="rodando === 'cancelar' + ped.codpagarmepedido"
                  :disable="!!rodando && rodando !== 'cancelar' + ped.codpagarmepedido"
                />
              </div>
            </q-item-section>
          </q-item>
        </q-list>
      </q-card>
    </div>
  </q-page>
</template>
