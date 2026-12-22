<script setup>
import { ref, computed, onMounted } from 'vue'
import { useAuthStore } from 'src/stores'
import MgAppFooter from '@components/MgAppFooter.vue'
import MgUserMenu from '@components/MgUserMenu.vue'
import MgAppsMenu from '@components/MgAppsMenu.vue'
import MgPageTitle from '@components/MgPageTitle.vue'
import { useAuth } from 'src/composables/useAuth'

const auth = useAuth()
const user = useAuthStore()
const leftDrawerOpen = ref(false)

defineProps({
  drawer: {
    type: Boolean,
    default: false,
  },
  backButton: {
    type: Boolean,
    default: false,
  },
})

onMounted(() => {
  if (!auth.usuario.value) auth.validarToken()
})

const toggleLeftDrawer = () => {
  leftDrawerOpen.value = !leftDrawerOpen.value
}

const menuGroups = computed(() => {
  const groups = [
    {
      label: 'Pessoas',
      items: [
        { label: 'Pessoas', icon: 'person', color: 'teal-7', to: { name: 'pessoa' } },
        {
          label: 'Grupo Econômico',
          icon: 'apartment',
          color: 'indigo-7',
          to: { name: 'grupoeconomicoindex' },
        },
        {
          label: 'Aniversários',
          icon: 'celebration',
          color: 'pink-6',
          to: { name: 'aniversariosindex' },
        },
      ],
    },
    {
      label: 'Metas',
      items: [
        { label: 'Metas', icon: 'trending_up', color: 'green-7', to: { name: 'metaIndex' } },
        {
          label: 'Meu Painel',
          icon: 'assignment_ind',
          color: 'deep-purple-6',
          to: { name: 'rhMeuPainelIndex' },
        },
        {
          label: 'Minha Escala',
          icon: 'event_available',
          color: 'deep-purple-6',
          to: { name: 'minhaEscala' },
        },
        {
          label: 'Meus documentos',
          icon: 'draw',
          color: 'deep-purple-6',
          to: { name: 'meusDocumentos' },
        },
      ],
    },
    {
      label: 'Administração',
      items: [
        {
          label: 'Usuários',
          icon: 'admin_panel_settings',
          color: 'indigo-7',
          to: { name: 'usuarios' },
          // o RH tambem cuida dos usuarios (TASK-99)
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Grupo Usuários',
          icon: 'groups',
          color: 'indigo-7',
          to: { name: 'grupousuarios' },
          hide: !user.temPermissao('Administrador'),
        },
        {
          label: 'Lixeira de Fotos',
          icon: 'delete_outline',
          color: 'indigo-7',
          to: { name: 'midiaLixeira' },
          hide: !user.temPermissao('Administrador'),
        },
        {
          label: 'Empresas e Setores',
          icon: 'business',
          color: 'indigo-7',
          to: { name: 'empresa' },
          // unidades e setores moram na tela Empresas: RH e Meta também cadastram (TASK-298)
          hide: !user.temAlgumaPermissao(['Recursos Humanos', 'Meta']),
        },
      ],
    },
    {
      label: 'Recursos Humanos',
      items: [
        {
          // escala e ponto numa entrada só, que abre no dia de hoje (TASK-316, TASK-362)
          label: 'Escala e ponto',
          icon: 'calendar_month',
          color: 'amber-8',
          to: { name: 'escala' },
          hide: !user.temAlgumaPermissao(['Recursos Humanos', 'Gerente']),
        },
        {
          label: 'Horário Padrão',
          icon: 'view_timeline',
          color: 'amber-8',
          to: { name: 'escalaHorario' },
          hide: !user.temAlgumaPermissao(['Recursos Humanos', 'Gerente']),
        },
        {
          label: 'Convenção Coletiva',
          icon: 'gavel',
          color: 'amber-8',
          to: { name: 'pontoConvencao' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Relógios de Ponto',
          icon: 'fingerprint',
          color: 'amber-8',
          to: { name: 'relogioPontoDia' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Ocorrências do Ponto',
          icon: 'how_to_reg',
          color: 'amber-8',
          to: { name: 'pontoOcorrencias' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Férias',
          icon: 'hotel',
          color: 'amber-8',
          to: '/ferias/' + new Date().getFullYear(),
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Cargos',
          icon: 'work',
          color: 'amber-8',
          to: { name: 'cargosindex' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Metas RH',
          icon: 'paid',
          color: 'amber-8',
          to: { name: 'rhIndex' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Folha de Pagamento',
          icon: 'request_quote',
          color: 'amber-8',
          to: { name: 'rhFolhaPagamentoLista' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Recarga Bee',
          icon: 'credit_card',
          color: 'amber-8',
          to: { name: 'rhRecargaIndex' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Rubricas',
          icon: 'receipt_long',
          color: 'amber-8',
          to: { name: 'rhRubricaCatalogo' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Feriados',
          icon: 'event_busy',
          color: 'amber-8',
          to: { name: 'feriadoIndex' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
        {
          label: 'Emissores de Certidões',
          icon: 'description',
          color: 'amber-8',
          to: { name: 'certidaoemissor' },
          hide: !user.temPermissao('Recursos Humanos'),
        },
      ],
    },
    {
      // assinatura eletrônica de documentos (TASK-337)
      label: 'Documentos',
      items: [
        {
          label: 'Documentos',
          icon: 'draw',
          color: 'blue-grey-7',
          to: { name: 'documentoLista' },
          hide: !user.temAlgumaPermissao(['Recursos Humanos', 'Gerente', 'Financeiro']),
        },
        {
          label: 'Modelos de documento',
          icon: 'article',
          color: 'blue-grey-7',
          to: { name: 'documentoModeloLista' },
          hide: !user.temAlgumaPermissao(['Recursos Humanos', 'Gerente', 'Financeiro']),
        },
        {
          label: 'Integrações',
          icon: 'hub',
          color: 'blue-grey-7',
          to: { name: 'documentoIntegracoes' },
          hide: !user.temAlgumaPermissao(['Recursos Humanos', 'Gerente', 'Financeiro']),
        },
        {
          label: 'Acordo 5x2',
          icon: 'handshake',
          color: 'blue-grey-7',
          to: { name: 'documentoAcordo' },
          hide: !user.temAlgumaPermissao(['Recursos Humanos', 'Gerente', 'Financeiro']),
        },
      ],
    },
    {
      label: 'Cadastros',
      items: [
        { label: 'Etnia', icon: 'diversity_1', color: 'grey-8', to: { name: 'etnia' } },
        {
          label: 'Grau Instrução',
          icon: 'school',
          color: 'grey-8',
          to: { name: 'grauinstrucao' },
        },
        {
          label: 'Estado Civil',
          icon: 'favorite',
          color: 'grey-8',
          to: { name: 'estadocivil' },
        },
        {
          label: 'Grupo Cliente',
          icon: 'groups',
          color: 'grey-8',
          to: { name: 'grupocliente' },
        },
      ],
    },
  ]
  return groups
})
</script>

<template>
  <q-layout view="Hhh lpR fff">
    <!-- CABECALHO -->
    <q-header reveal bordered class="bg-primary text-white">
      <q-toolbar>
        <q-btn
          flat
          dense
          round
          @click="toggleLeftDrawer"
          icon="menu"
          aria-label="Menu"
          v-if="drawer"
        />

        <q-btn flat dense round v-if="backButton">
          <slot name="botaoVoltar"></slot>
        </q-btn>

        <MgPageTitle app-name="Pessoas" :home-route="{ name: 'inicio' }">
          <template v-if="$slots.tituloPagina" #default>
            <slot name="tituloPagina"></slot>
          </template>
        </MgPageTitle>

        <!-- Usuario logout -->
        <MgUserMenu :auth="auth" />

        <MgAppsMenu :groups="menuGroups" />
      </q-toolbar>
    </q-header>

    <!-- DRAWER -->
    <q-drawer show-if-above v-model="leftDrawerOpen" side="left" bordered v-if="drawer">
      <slot name="drawer"></slot>
    </q-drawer>

    <!-- CONTEUDO -->
    <q-page-container class="bg-grey-2">
      <router-view v-if="!$slots.content" />
      <slot name="content"></slot>
    </q-page-container>

    <!-- RODAPE -->
    <q-footer bordered reveal class="bg-primary text-blue-3 text-caption">
      <MgAppFooter app-name="Pessoas" />
    </q-footer>
  </q-layout>
</template>

<style>
/* FONT AWESOME GENERIC BEAT */
.fa-beat {
  animation: fa-beat 5s ease infinite;
}

@keyframes fa-beat {
  0% {
    transform: scale(1);
  }

  5% {
    transform: scale(1.25);
  }

  20% {
    transform: scale(1);
  }

  30% {
    transform: scale(1);
  }

  35% {
    transform: scale(1.25);
  }

  50% {
    transform: scale(1);
  }

  55% {
    transform: scale(1.25);
  }

  70% {
    transform: scale(1);
  }
}
</style>
