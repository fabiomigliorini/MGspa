<script setup>
import { ref, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { formataHora } from '@components/formatters'
import MgUserMenu from '@components/MgUserMenu.vue'
import MgAppFooter from '@components/MgAppFooter.vue'
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import MgAppsMenu from '@components/MgAppsMenu.vue'
import MgPageTitle from '@components/MgPageTitle.vue'
import { useAuth } from '@components/auth/useAuth'
import { useAuthStore } from '@components/auth/authStore'
import { useSincronizacaoAutomatica } from 'src/composables/useSincronizacaoAutomatica'
import { useCargaStore } from 'src/stores/carga'
import { useSincronizacaoStore } from 'src/stores/sincronizacao'
import { useDispositivoStore } from 'src/stores/dispositivo'

const leftDrawerOpen = ref(false)
const rightDrawerOpen = ref(false)

// Drawers estreitos (300px): por padrão o conteúdo do q-scroll-area cresce até a
// largura NATURAL (um número grande, uma fila de chips) e o que passa disso é
// cortado pelo drawer, sem barra visível pra rolar. Prender em 100% obriga o
// conteúdo a caber e quebrar linha. Vale para os dois lados.
const scrollAreaFit = {
  contentStyle: { overflowX: 'hidden', width: '100%' },
  contentActiveStyle: { overflowX: 'hidden', width: '100%' },
  horizontalThumbStyle: { display: 'none' },
  horizontalBarStyle: { display: 'none' },
}

const auth = useAuth()
const sAuth = useAuthStore()
const dispositivo = useDispositivoStore()
const route = useRoute()
const router = useRouter()

// Sem login o pátio só abre em aparelho ativo (TASK-383): saiu do login no pátio, ou o servidor
// disse que o aparelho foi inativado, vai para o Meu Dispositivo
watch(
  () => !sAuth.logado && !dispositivo.ativo && route.meta.dispositivo,
  (barrado) => {
    if (barrado) router.replace({ name: 'dispositivo', query: { volta: route.fullPath } })
  },
  { immediate: true },
)

// Voltar: a seta volta pelo histórico; o meta.voltar da rota é o destino padrão, para quando
// não há página anterior do app (função quando depende do registro) (TASK-383)
const voltar = computed(() => {
  const v = route.meta.voltar
  return typeof v === 'function' ? v(route) : v
})

// Sincronização do pátio: roda sozinha (a cada minuto e quando a rede volta) e o
// estado fica sempre à vista aqui no header. Clique = sincronizar agora,
// ignorando o cache dos cadastros.
useSincronizacaoAutomatica()
const carga = useCargaStore()
const sinc = useSincronizacaoStore()
const estadoSync = computed(() => {
  const hora = sinc.ultimoCiclo ? ` Última: ${formataHora(sinc.ultimoCiclo)}.` : ''
  if (sinc.sincronizando) return { icon: 'cloud_sync', color: 'white', dica: 'Sincronizando…' }
  if (!sAuth.logado) {
    return {
      icon: 'no_accounts',
      color: 'orange-4',
      dica: 'Sem login: as cargas ficam no aparelho e sobem em nome de quem entrar. Clique para entrar.',
    }
  }
  if (!sinc.online) {
    return {
      icon: 'cloud_off',
      color: 'orange-4',
      dica: `Sem conexão: as cargas ficam no aparelho e sobem sozinhas quando a internet voltar.${hora}`,
    }
  }
  if (sinc.erro) {
    return {
      icon: 'sync_problem',
      color: 'amber-4',
      dica: `Falha ao sincronizar: ${sinc.erro}. A tela mostra os cadastros já baixados.${hora}`,
    }
  }
  return { icon: 'cloud_done', color: 'white', dica: `Sincronizado.${hora}` }
})

// Menu de telas internas do app (padrão do contas/estoque).
const menuGroups = [
  {
    label: 'Operação',
    items: [
      { label: 'Pátio de Cargas', icon: 'local_shipping', color: 'green-7', to: { name: 'carga' } },
      {
        label: 'Meu Dispositivo',
        icon: 'devices',
        color: 'blue-grey-7',
        to: { name: 'dispositivo' },
      },
      { label: 'Romaneios', icon: 'fact_check', color: 'blue-grey-7', to: { name: 'cargas' } },
      {
        label: 'Estoque & Extrato',
        icon: 'inventory_2',
        color: 'amber-8',
        to: { name: 'extrato' },
      },
    ],
  },
  {
    label: 'Safra',
    items: [
      { label: 'Safras', icon: 'eco', color: 'light-green-8', to: { name: 'safras' } },
      { label: 'Fazendas', icon: 'agriculture', color: 'green-7', to: { name: 'fazendas' } },
    ],
  },
  {
    label: 'Cadastros',
    items: [
      { label: 'Culturas', icon: 'category', color: 'blue-grey-7', to: { name: 'culturas' } },
      {
        label: 'Unidades Armazenadoras',
        icon: 'warehouse',
        color: 'amber-8',
        to: { name: 'unidades-armazenadoras' },
      },
    ],
  },
]
</script>

<template>
  <q-layout view="hHh lpr fFf">
    <q-header reveal bordered class="bg-primary text-white">
      <q-toolbar>
        <q-btn
          v-if="$route.meta.leftDrawer"
          dense
          flat
          round
          icon="menu"
          @click="leftDrawerOpen = !leftDrawerOpen"
        />

        <MgBotaoVoltar v-if="voltar" :para="voltar" />

        <MgPageTitle app-name="Agro" :home-route="{ name: 'home' }" />

        <q-btn
          dense
          flat
          round
          :icon="estadoSync.icon"
          :color="estadoSync.color"
          @click="sAuth.logado ? carga.sincronizar({ force: true }) : sAuth.abrirLogin()"
        >
          <q-tooltip>{{ estadoSync.dica }}</q-tooltip>
        </q-btn>

        <MgUserMenu :auth="auth" />
        <MgAppsMenu :groups="menuGroups" />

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

    <q-drawer
      v-if="$route.meta.leftDrawer"
      v-model="leftDrawerOpen"
      show-if-above
      bordered
      class="bg-white"
      :width="300"
    >
      <q-scroll-area class="fit" v-bind="scrollAreaFit">
        <component :is="$route.meta.leftDrawer" />
      </q-scroll-area>
    </q-drawer>

    <q-drawer
      v-if="$route.meta.rightDrawer"
      v-model="rightDrawerOpen"
      side="right"
      show-if-above
      bordered
      class="bg-white"
      :width="300"
    >
      <q-scroll-area class="fit" v-bind="scrollAreaFit">
        <component :is="$route.meta.rightDrawer" />
      </q-scroll-area>
    </q-drawer>

    <q-page-container class="bg-grey-2">
      <router-view />
    </q-page-container>

    <q-footer bordered reveal class="bg-primary text-blue-3 text-caption">
      <MgAppFooter app-name="Agro" />
    </q-footer>
  </q-layout>
</template>
