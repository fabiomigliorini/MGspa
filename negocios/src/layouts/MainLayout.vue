<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import MgAppFooter from '@components/MgAppFooter.vue'
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import MgAppsMenu from '@components/MgAppsMenu.vue'
import MgPageTitle from '@components/MgPageTitle.vue'
import BtnSincronizacao from 'components/offline/BtnSincronizacao.vue'
import DialogEnvioVendas from 'components/offline/DialogEnvioVendas.vue'
import UsuarioConectado from 'components/UsuarioConectado.vue'
import { sincronizacaoStore } from 'stores/sincronizacao'
import { rotaPermitida } from 'src/utils/dispositivo'

const route = useRoute()
const sSinc = sincronizacaoStore()

// Agrupado pelo setor que usa (TASK-338). O grupo Totem só mostra o que o Administrador
// habilitou no cadastro do dispositivo; sem nenhum, o MgAppsMenu esconde o grupo. Quem não é PDV
// só vê o que o aparelho abre (TASK-400)
const grupos = computed(() => [
  {
    label: 'Caixa',
    items: [
      {
        label: sSinc.vende ? 'PDV' : 'Orçamento',
        icon: 'point_of_sale',
        color: 'secondary',
        to: '/',
      },
      { label: 'Pagamentos', icon: 'payments', color: 'indigo', to: '/pagamento' },
      { label: 'Meu Caixa', icon: 'savings', color: 'green-8', to: '/caixa' },
      { label: 'Listagem de Negócios', icon: 'list', color: 'blue-8', to: '/listagem' },
      {
        label: 'Comandas de Vendedores',
        icon: 'mdi-barcode',
        color: 'indigo',
        to: '/comanda-vendedor',
      },
    ],
  },
  {
    label: 'Cópias',
    items: [
      { label: 'Fila de Senhas', icon: 'campaign', color: 'orange-8', to: '/fila' },
      { label: 'Atendimentos', icon: 'history', color: 'orange-8', to: '/atendimento' },
    ],
  },
  {
    label: 'Cobrança',
    items: [
      { label: 'Escanear Confissão', icon: 'photo_camera', color: 'negative', to: '/confissao' },
      { label: 'PagarMe', icon: 'mdi-printer-pos-outline', color: 'primary', to: '/pagar-me' },
    ],
  },
  {
    label: 'Depósito',
    items: [
      { label: 'Requisições', icon: 'move_down', color: 'brown', to: '/requisicao/painel' },
      { label: 'Entregas', icon: 'local_shipping', color: 'orange-8', to: '/entrega' },
      // { label: 'WOO', icon: 'mdi-list-box-outline', color: 'purple', to: '/woo/painel' },
    ],
  },
  {
    label: 'Totem',
    items: [
      {
        label: 'Senhas',
        icon: 'confirmation_number',
        color: 'brown',
        to: '/totem',
        hide: !sSinc.pdv.totem,
      },
      {
        label: 'Bater o Ponto',
        icon: 'how_to_reg',
        color: 'deep-purple',
        to: '/ponto',
        hide: !sSinc.pdv.ponto,
      },
      { label: 'Consulta de Preços', icon: 'price_check', color: 'teal', to: '/quiosque' },
    ],
  },
  {
    label: 'Configurações',
    items: [
      {
        label: 'Prancheta',
        icon: 'mdi-clipboard-text-outline',
        color: 'primary',
        to: '/prancheta',
      },
      {
        label: 'Modelos de Vale Compras',
        icon: 'card_giftcard',
        color: 'pink',
        to: '/vale-modelo',
      },
      {
        label: 'Meu Dispositivo',
        icon: 'phonelink_setup',
        color: 'blue-grey',
        to: '/dispositivo/meu',
      },
      { label: 'Outros Dispositivos', icon: 'devices', color: 'blue-grey', to: '/dispositivo' },
      { label: 'Impressoras', icon: 'print', color: 'blue-grey', to: '/impressora' },
    ],
  },
])

const menuGroups = computed(() =>
  grupos.value.map((grupo) => ({
    ...grupo,
    items: grupo.items.map((item) => ({
      ...item,
      hide: item.hide || !rotaPermitida(item.to, sSinc),
    })),
  })),
)

const leftDrawerOpen = ref(false)
const rightDrawerOpen = ref(false)

// Voltar: a seta volta pelo histórico; o meta.voltar da rota é o destino padrão, para quando
// não há página anterior do app (função quando depende do registro) (TASK-383)
const voltar = computed(() => {
  const v = route.meta.voltar
  return typeof v === 'function' ? v(route) : v
})
</script>

<template>
  <q-layout view="hHh lpr fFf">
    <q-header reveal bordered height-hint="98">
      <q-toolbar>
        <!-- HAMBURQUER ESQUERDO -->
        <q-btn
          v-if="$route.meta.leftDrawer"
          dense
          flat
          round
          icon="menu"
          @click="leftDrawerOpen = !leftDrawerOpen"
        />
        <MgBotaoVoltar v-if="voltar" :para="voltar" />

        <!-- TITULO -->
        <MgPageTitle app-name="Negócios" home-route="/" />

        <!-- SINCRONIZACAO: em todas as telas, de quem faz negócio (TASK-400) -->
        <btn-sincronizacao v-if="sSinc.fazNegocio" />

        <!-- USUARIO  -->
        <usuario-conectado />
        <dialog-envio-vendas />

        <MgAppsMenu :groups="menuGroups" />

        <!-- HAMBURGER DIREITO -->
        <q-btn
          v-if="$route.meta.rightDrawer"
          dense
          flat
          round
          icon="menu"
          @click="rightDrawerOpen = !rightDrawerOpen"
        />
      </q-toolbar>
    </q-header>

    <q-drawer v-model="leftDrawerOpen" bordered show-if-above v-if="$route.meta.leftDrawer">
      <component :is="$route.meta.leftDrawer" />
    </q-drawer>

    <q-drawer
      v-model="rightDrawerOpen"
      show-if-above
      bordered
      side="right"
      v-if="$route.meta.rightDrawer"
    >
      <component :is="$route.meta.rightDrawer" />
    </q-drawer>

    <q-page-container class="bg-grey-2">
      <router-view :key="$route.fullPath" />
    </q-page-container>

    <q-footer bordered reveal class="bg-primary text-blue-3 text-caption">
      <MgAppFooter app-name="Negócios" />
    </q-footer>
  </q-layout>
</template>
