<script setup>
import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataCodigo, tempoRelativo } from '@components/formatters'
import { notifySuccess, notifyWarning } from '@components/notify'
import { useAuthStore } from '@components/auth/authStore'
import { destinoDaVolta } from '@components/auth/instalarAuth'
import { useDispositivoStore } from 'src/stores/dispositivo'

// Meu Dispositivo (TASK-383): o aparelho do pátio no mesmo cadastro de dispositivo do PDV do
// negocios. Aqui ele se cadastra (nasce inativo) e mostra a situação; quem ativa é um
// Administrador, na tela Dispositivos do negocios. O pátio manda para cá quem está sem login num
// aparelho que não está ativo ou não tem a função Pátio do Agro (TASK-400).

const route = useRoute()
const auth = useAuthStore()
const disp = useDispositivoStore()

// a tela que mandou para cá (?volta=) ou o pátio
const destino = computed(() =>
  route.query.volta ? destinoDaVolta(route.query.volta) : { name: 'carga' },
)
const podeAbrir = computed(() => disp.ativo || auth.logado)
const linkNegocios = computed(() => `${process.env.NEGOCIOS_URL}/dispositivo/${disp.codpdv}`)
const status = computed(() =>
  disp.inativo
    ? { label: 'Inativo', icone: 'pause', cor: 'grey-6' }
    : { label: 'Ativo', icone: 'check', cor: 'green-7' },
)

// cadastrar exige usuário logado, como no PDV do negocios
async function cadastrar() {
  if (!auth.logado) {
    notifyWarning('Entre com seu usuário para cadastrar o aparelho.')
    auth.abrirLogin()
    return
  }
  if (await disp.cadastrar()) {
    notifySuccess(
      disp.ativo
        ? 'Aparelho cadastrado e ativo.'
        : 'Aparelho cadastrado. Peça a um administrador para ativá-lo no Negócios.',
    )
  }
}

onMounted(() => disp.conferir())
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <template v-if="!disp.cadastrado">
        <MgEmptyState icon="devices" class="q-mb-md">
          Este aparelho ainda não está cadastrado. Sem login, o pátio de cargas só abre num aparelho
          cadastrado e ativado por um administrador, com a função Pátio do Agro.
          <div class="q-mt-md">
            <q-btn
              flat
              color="primary"
              icon="add"
              label="Cadastrar"
              :loading="disp.trabalhando"
              @click="cadastrar"
            />
          </div>
        </MgEmptyState>
      </template>

      <template v-else>
        <!-- Cabeçalho: situação, apelido e código; conferir e abrir no Negócios à direita -->
        <div class="row items-center no-wrap q-mb-md">
          <q-avatar :icon="status.icone" :color="status.cor" text-color="white" />
          <div class="col q-ml-md overflow-hidden">
            <div class="text-h5 ellipsis" :class="{ 'text-strike text-grey-6': disp.inativo }">
              {{ disp.apelido || 'Sem apelido' }}
            </div>
            <div class="text-caption text-grey-7 ellipsis">
              <q-badge :color="status.cor" :label="status.label" />
              · {{ formataCodigo(disp.codpdv) }}
              <template v-if="disp.setor"> · {{ disp.setor }}</template>
              <template v-if="disp.conferido">
                · conferido {{ tempoRelativo(new Date(disp.conferido)) }}
              </template>
            </div>
          </div>
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="refresh"
            :loading="disp.trabalhando"
            @click="disp.conferir()"
          >
            <q-tooltip>Conferir com o servidor</q-tooltip>
          </q-btn>
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="open_in_new"
            :href="linkNegocios"
            target="_blank"
          >
            <q-tooltip>Abrir no Negócios, onde o administrador ativa</q-tooltip>
          </q-btn>
        </div>

        <q-banner v-if="disp.inativo" rounded class="bg-orange-1 text-orange-10 q-mb-md">
          <template #avatar>
            <q-icon name="hourglass_empty" color="orange-8" />
          </template>
          Este aparelho está inativo: sem login, o pátio não abre nele. Peça a um administrador para
          marcar a função Pátio do Agro e ativá-lo no Negócios, em Dispositivos.
        </q-banner>
        <q-banner
          v-else-if="disp.patio === false"
          rounded
          class="bg-orange-1 text-orange-10 q-mb-md"
        >
          <template #avatar>
            <q-icon name="local_shipping" color="orange-8" />
          </template>
          Este aparelho não tem a função Pátio do Agro: sem login, o pátio não abre nele. Peça a um
          administrador para marcá-la no Negócios, em Dispositivos.
        </q-banner>
      </template>

      <q-banner v-if="disp.erro" rounded class="bg-red-1 text-red-10 q-mb-md">
        <template #avatar>
          <q-icon name="error_outline" color="red-8" />
        </template>
        {{ disp.erro }}
      </q-banner>

      <q-card flat bordered class="q-mb-md">
        <q-item-label header>Sem login</q-item-label>
        <q-item>
          <q-item-section avatar>
            <q-icon name="local_shipping" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>
              Num aparelho ativo com a função Pátio do Agro, o pátio abre sem login. As cargas
              lançadas ficam guardadas aqui e sobem em nome de quem entrar depois.
            </q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section avatar>
            <q-icon name="cloud_download" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>
              Safras, contratos e veículos só descem com alguém logado: entre ao menos uma vez com
              internet antes de usar o pátio sem login.
            </q-item-label>
          </q-item-section>
        </q-item>
        <q-card-actions v-if="podeAbrir" align="right">
          <q-btn flat color="primary" icon="local_shipping" label="Abrir o pátio" :to="destino" />
        </q-card-actions>
      </q-card>
    </div>
  </q-page>
</template>
