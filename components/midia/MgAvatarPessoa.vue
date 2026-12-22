<script setup>
import { computed, watch } from 'vue'
import { useAvatarPessoaStore } from '@components/stores/avatarPessoaStore'
import MgAvatar from '@components/midia/MgAvatar.vue'

// Avatar da pessoa (a foto principal da galeria, TASK-82), com vida própria: recebe só o
// codpessoa e busca sozinho, uma chamada por pessoa, guardada até o link vencer
// (@components/stores/avatarPessoaStore). Sem foto, o slot padrão (se veio) ou a inicial da
// fantasia. Pessoa física é retrato 3:4, como a foto 3x4 de documento (TASK-361), com ou sem foto.
const props = defineProps({
  codpessoa: { type: [Number, String], default: null },
  size: { type: String, default: '40px' },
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
</script>

<template>
  <!-- foto que não carrega com o link vencido (aba aberta de um dia para o outro, como a do
       PDV): a store busca um link novo e a foto volta; com o link ainda válido, fica a inicial -->
  <MgAvatar
    :url="url"
    :nome="dados?.fantasia"
    :size="size"
    :retrato="!!dados?.fisica"
    @erro="store.carregar(codpessoa)"
  >
    <template v-if="$slots.default" #default><slot /></template>
  </MgAvatar>
</template>
