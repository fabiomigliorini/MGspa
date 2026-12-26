<script setup>
import { computed, watch } from 'vue'
import { useAvatarMarcaStore } from '@components/stores/avatarMarcaStore'
import MgAvatar from '@components/midia/MgAvatar.vue'

// Logotipo da marca (TASK-348), com vida própria como o MgAvatarGrupoEconomico: recebe só o
// codmarca e busca sozinho, uma chamada por marca, guardada até o link vencer
// (@components/stores/avatarMarcaStore). Sem imagem, o slot padrão (se veio) ou a inicial da
// marca.
const props = defineProps({
  codmarca: { type: [Number, String], default: null },
  size: { type: String, default: '40px' },
})

const store = useAvatarMarcaStore()

watch(
  () => props.codmarca,
  (cod) => store.carregar(cod),
  { immediate: true },
)

const dados = computed(() => store.marcas[props.codmarca]?.dados ?? null)

// até 80 px o thumb (160 px) cobre a tela de densidade 2; acima, o card (400 px)
const url = computed(() => {
  const u = dados.value?.url
  if (!u) return null
  return parseInt(props.size) > 80 ? u.card : u.thumb
})
</script>

<template>
  <MgAvatar :url="url" :nome="dados?.marca" :size="size">
    <template v-if="$slots.default" #default><slot /></template>
  </MgAvatar>
</template>
