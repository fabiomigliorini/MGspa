<script setup>
import { computed, ref, watch } from 'vue'
import { useAvatarPessoaStore } from '@components/stores/avatarPessoaStore'
import MgAvatar from '@components/midia/MgAvatar.vue'

// Avatar da pessoa (a foto principal da galeria, TASK-82), com vida própria: recebe só o
// codpessoa e busca sozinho, uma chamada por pessoa, guardada até o link vencer
// (@components/stores/avatarPessoaStore). Sem foto, o slot padrão (se veio) ou a inicial da
// fantasia. Pessoa física é retrato 3:4, como a foto 3x4 de documento (TASK-361), com ou sem foto.
//
// Clicar na foto abre a janela com a foto grande e o nome, que é o link para a pessoa (TASK-393),
// em toda tela, mesmo dentro de uma linha que leva a outro lugar: o clique na foto não chega na
// linha. `sem-janela` só onde a foto é o próprio botão de outra coisa (o menu do usuário).
// A janela é o segundo elemento da raiz: classe e atributos de quem usa vão para o avatar.
defineOptions({ inheritAttrs: false })

const props = defineProps({
  codpessoa: { type: [Number, String], default: null },
  size: { type: String, default: '40px' },
  semJanela: { type: Boolean, default: false },
})

const store = useAvatarPessoaStore()

watch(
  () => props.codpessoa,
  (cod) => store.carregar(cod),
  { immediate: true },
)

const dados = computed(() => store.pessoas[props.codpessoa]?.dados ?? null)

// até 80 px o thumb (160 px) cobre a tela de densidade 2; acima, o card (400 px)
const url = computed(() => {
  const u = dados.value?.url
  if (!u) return null
  return parseInt(props.size) > 80 ? u.card : u.thumb
})

// O cadastro da pessoa mora no app Pessoas: lá dentro o link é de rota, nos outros apps vai
// pelo PESSOAS_URL (como na MgDialogUsuario).
const NO_PESSOAS = (process.env.APP_NAME || '').toLowerCase() === 'pessoas'
const PESSOAS_URL = process.env.PESSOAS_URL || ''
const caminho = computed(() => '/pessoa/' + props.codpessoa)
const link = computed(() =>
  NO_PESSOAS ? { to: caminho.value } : { href: PESSOAS_URL + caminho.value },
)

const janela = ref(false)

// Na janela, a foto cobre o cartão inteiro com o nome na faixa de baixo, como no menu do
// usuário (MgUserMenu). Foto que não carrega: fica o nome com a inicial e a store busca um
// link novo.
const fotoQueFalhou = ref(null)
const foto = computed(() => {
  const u = dados.value?.url?.card || null
  return u === fotoQueFalhou.value ? null : u
})
const retrato = computed(() => !!dados.value?.fisica)
// a janela cabe na altura da tela sem rolar: em tela baixa a foto encolhe na proporção
const largura = computed(() => {
  if (!foto.value) return '320px'
  const proporcao = retrato.value ? '3 / 4' : '1'
  return `min(400px, 90vw, calc(85vh * ${proporcao}))`
})
function fotoNaoCarregou() {
  fotoQueFalhou.value = foto.value
  store.carregar(props.codpessoa)
}

function abrirJanela(evento) {
  if (props.semJanela) return
  evento.preventDefault()
  evento.stopPropagation()
  janela.value = true
}
</script>

<template>
  <!-- foto que não carrega com o link vencido (aba aberta de um dia para o outro, como a do
       PDV): a store busca um link novo e a foto volta; com o link ainda válido, fica a inicial -->
  <MgAvatar
    v-bind="$attrs"
    :url="url"
    :nome="dados?.fantasia"
    :size="size"
    :retrato="!!dados?.fisica"
    :class="{ 'cursor-pointer': !semJanela }"
    @click="abrirJanela"
    @erro="store.carregar(codpessoa)"
  >
    <template v-if="$slots.default" #default><slot /></template>
  </MgAvatar>

  <q-dialog v-if="!semJanela" v-model="janela">
    <q-card flat :style="{ width: largura, maxWidth: '90vw' }">
      <!-- FOTO, COM O NOME POR CIMA -->
      <q-img
        v-if="foto"
        :src="foto"
        :ratio="retrato ? 3 / 4 : 1"
        fit="cover"
        no-spinner
        @error="fotoNaoCarregou"
      >
        <div class="absolute-bottom">
          <router-link
            v-if="NO_PESSOAS"
            v-close-popup
            :to="caminho"
            class="text-h6 text-white"
            style="text-decoration: none"
          >
            {{ dados?.fantasia }}
          </router-link>
          <a
            v-else
            v-close-popup
            :href="PESSOAS_URL + caminho"
            class="text-h6 text-white"
            style="text-decoration: none"
          >
            {{ dados?.fantasia }}
          </a>
        </div>
      </q-img>

      <!-- NOME, SEM FOTO -->
      <q-item v-else v-bind="link" v-close-popup>
        <q-item-section avatar>
          <MgAvatar :nome="dados?.fantasia" size="50px" :retrato="retrato" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="text-weight-bold text-primary">{{ dados?.fantasia }}</q-item-label>
        </q-item-section>
      </q-item>
    </q-card>
  </q-dialog>
</template>
