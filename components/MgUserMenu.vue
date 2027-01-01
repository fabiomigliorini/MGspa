<script setup>
import { computed, ref, unref } from 'vue'
import { Dialog, Notify } from 'quasar'
import { tempoRelativo } from './formatters'
import { forcarAtualizacao } from './pwaAtualizacao'
import { useAvatarPessoaStore } from './stores/avatarPessoaStore'
import MgAvatarPessoa from './midia/MgAvatarPessoa.vue'

const props = defineProps({
  auth: { type: Object, required: true },
})

// A tarja de nova versão mora no MgBannerNovaVersao, montado no App.vue de cada
// app — aqui fica só o escape hatch manual do menu.

const usuario = computed(() => unref(props.auth.usuario))
const permissoes = computed(() => unref(props.auth.permissoes) || [])
const ehAdmin = computed(() => !!unref(props.auth.ehAdmin))
const expiresAt = computed(() => unref(props.auth.expiresAt))
const pdv = computed(() => unref(props.auth.pdv))
const permiteLogin = computed(() => !!unref(props.auth.permiteLogin))

const nome = computed(() => usuario.value?.usuario || '')
const inicial = computed(() => nome.value.charAt(0).toUpperCase())
const pessoa = computed(
  () => usuario.value?.Pessoa?.pessoa || usuario.value?.pessoa?.pessoa || null,
)
// o avatar do usuário é a foto principal da pessoa dele (TASK-82)
const codpessoa = computed(
  () => usuario.value?.codpessoa || usuario.value?.Pessoa?.codpessoa || null,
)

// no menu, a foto vai grande no topo, na largura do card; quem busca é o MgAvatarPessoa do
// botão, e aqui só se lê a mesma resposta guardada na store
const avatarStore = useAvatarPessoaStore()
const fotoQueFalhou = ref(null)
const foto = computed(() => {
  const url = avatarStore.pessoas[codpessoa.value]?.dados?.url?.card || null
  return url === fotoQueFalhou.value ? null : url
})
// a foto de pessoa física é 3:4 e vai inteira, de pé (TASK-361)
const retrato = computed(() => !!avatarStore.pessoas[codpessoa.value]?.dados?.fisica)
// a janela cabe na altura do q-menu (65vh) sem rolar: tirando ~190 px dos grupos e dos botões,
// em tela baixa a foto encolhe na proporção e a janela estreita junto (TASK-361)
const largura = computed(() => {
  if (!foto.value) return '320px'
  const proporcao = retrato.value ? '3 / 4' : '1'
  return `clamp(160px, calc((65vh - 190px) * ${proporcao}), 320px)`
})
// a foto não carregou: fica a inicial e, se o link venceu (aba aberta de um dia para o outro),
// a store busca um novo e a foto volta
function fotoNaoCarregou() {
  fotoQueFalhou.value = foto.value
  avatarStore.carregar(codpessoa.value)
}

function confirmarLogout() {
  Dialog.create({
    title: 'Confirmar',
    message: 'Deseja realmente sair do sistema?',
    cancel: { label: 'Cancelar', flat: true },
    ok: { label: 'Sair', color: 'negative', flat: true },
  }).onOk(() => {
    props.auth.logout?.()
    Notify.create({
      type: 'positive',
      message: 'Logout realizado!',
      timeout: 1000, // 1 segundo
      actions: [{ icon: 'close', color: 'white' }],
    })
  })
}

async function renovar() {
  try {
    await props.auth.renovarToken?.()
    Notify.create({ message: 'Sessão renovada', color: 'green-5', icon: 'done', timeout: 1500 })
  } catch {
    Notify.create({ message: 'Falha ao renovar sessão', color: 'red-5', icon: 'error' })
  }
}

// Vite/Quasar substitui textualmente `process.env.PESSOAS_URL` por um literal
// em build. NÃO envolver em `typeof process !== 'undefined'`: esse guard
// referencia o global `process` (inexistente no browser em prod), curto-circuita
// ANTES de chegar no literal já inlined e cai no fallback `/perfil` — foi o que
// quebrava em produção. Mesmo padrão (bare) usado no MgAppsMenu e nas demais telas.
const PESSOAS_URL = process.env.PESSOAS_URL || ''
const perfilUrl = computed(() => (PESSOAS_URL ? `${PESSOAS_URL}/perfil` : '/perfil'))
</script>

<template>
  <q-btn v-if="usuario" flat dense round aria-label="Usuário">
    <MgAvatarPessoa v-if="codpessoa" :codpessoa="codpessoa" size="28px" sem-janela>
      <q-icon name="person" size="24px" />
    </MgAvatarPessoa>
    <q-icon v-else name="person" size="24px" />
    <q-menu>
      <q-card flat bordered :style="{ width: largura, maxWidth: '65vw' }">
        <!-- FOTO, COM O NOME POR CIMA -->
        <a v-if="foto" :href="perfilUrl" class="block q-link">
          <q-img
            :src="foto"
            :ratio="retrato ? 3 / 4 : 1"
            fit="cover"
            no-spinner
            @error="fotoNaoCarregou"
          >
            <div class="absolute-bottom">
              <div class="text-subtitle1 text-weight-bold">{{ nome }}</div>
              <div v-if="pessoa" class="text-caption">{{ pessoa }}</div>
              <div v-if="ehAdmin" class="text-caption">
                Administrador
                <q-icon name="star" size="xs" color="amber" />
              </div>
            </div>
          </q-img>
        </a>

        <!-- NOME, SEM FOTO -->
        <q-item v-else :href="perfilUrl">
          <q-item-section avatar>
            <q-avatar color="primary" text-color="white" size="50px">
              {{ inicial }}
            </q-avatar>
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-bold text-primary">{{ nome }}</q-item-label>
            <q-item-label v-if="pessoa" caption>{{ pessoa }}</q-item-label>
            <q-item-label v-if="ehAdmin" caption>
              Administrador
              <q-icon name="star" size="xs" color="amber" />
            </q-item-label>
          </q-item-section>
        </q-item>

        <!-- GRUPOS E DISPOSITIVO (negocios), numa linha de texto para não dar rolagem -->
        <template v-if="permissoes.length || pdv">
          <q-separator />
          <q-card-section class="q-pa-sm">
            <q-chip
              v-for="perm in permissoes"
              :key="perm"
              size="sm"
              color="primary"
              text-color="white"
            >
              {{ perm }}
            </q-chip>
            <div v-if="pdv" class="text-caption text-grey-7 ellipsis q-px-xs">
              Dispositivo {{ pdv }}
            </div>
          </q-card-section>
        </template>

        <!-- AÇÕES -->
        <q-separator />
        <q-card-actions align="around">
          <q-btn v-if="expiresAt" flat round color="positive" icon="refresh" @click="renovar">
            <q-tooltip>Renovar a sessão (expira {{ tempoRelativo(expiresAt) }})</q-tooltip>
          </q-btn>
          <q-btn
            flat
            round
            color="primary"
            icon="system_update"
            v-close-popup
            @click="forcarAtualizacao"
          >
            <q-tooltip>Forçar atualização</q-tooltip>
          </q-btn>
          <q-btn flat round color="negative" icon="logout" v-close-popup @click="confirmarLogout">
            <q-tooltip>Sair</q-tooltip>
          </q-btn>
        </q-card-actions>
      </q-card>
    </q-menu>
  </q-btn>

  <!-- BOTAO LOGIN -->
  <q-btn
    v-else-if="permiteLogin"
    flat
    dense
    round
    icon="login"
    aria-label="Conectar"
    @click="auth.login?.()"
  />
</template>
