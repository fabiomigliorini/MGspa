<script setup>
import { computed, watch } from 'vue'
import { useAvatarGrupoEconomicoStore } from '@components/stores/avatarGrupoEconomicoStore'
import MgAvatar from '@components/midia/MgAvatar.vue'

// Avatar do grupo econômico (TASK-317), com vida própria como o MgAvatarPessoa: recebe só o
// codgrupoeconomico e busca sozinho, uma chamada por grupo, guardada até o link vencer
// (@components/stores/avatarGrupoEconomicoStore). Sem imagem, o slot padrão (se veio) ou a
// inicial do grupo.
const props = defineProps({
  codgrupoeconomico: { type: [Number, String], default: null },
  size: { type: String, default: '40px' },
})

const store = useAvatarGrupoEconomicoStore()

watch(
  () => props.codgrupoeconomico,
  (cod) => store.carregar(cod),
  { immediate: true },
)

const dados = computed(() => store.grupos[props.codgrupoeconomico]?.dados ?? null)

// até 80 px o thumb (160 px) cobre a tela de densidade 2; acima, o card (400 px)
const url = computed(() => {
  const u = dados.value?.url
  if (!u) return null
  return parseInt(props.size) > 80 ? u.card : u.thumb
})
</script>

<template>
  <MgAvatar :url="url" :nome="dados?.grupoeconomico" :size="size">
    <template v-if="$slots.default" #default><slot /></template>
  </MgAvatar>
</template>
