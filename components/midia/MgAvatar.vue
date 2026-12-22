<script setup>
import { computed, ref, watch } from 'vue'

// Foto redonda, ou, sem foto (ou com o link vencido), o slot padrão ou a inicial do nome.
// Base da midia (TASK-82): não sabe de API. Quem sabe de onde vem a foto é o componente do
// contexto, como o MgAvatarPessoa. Clique e classes passam direto para o q-avatar.
// `retrato` (TASK-361): a foto de pessoa física, 3:4, vai inteira, de pé, com os cantos
// arredondados: a altura é o `size` e a largura, 3/4 dela. A foto que não for 3:4 é cortada.
const props = defineProps({
  url: { type: String, default: null },
  nome: { type: String, default: '' },
  size: { type: String, default: '40px' },
  retrato: { type: Boolean, default: false },
})

const slots = defineSlots()
// a foto não carregou: quem sabe de onde ela vem decide se busca um link novo
const emit = defineEmits(['erro'])

const falhou = ref(false)
watch(
  () => props.url,
  () => {
    falhou.value = false
  },
)

function falha() {
  falhou.value = true
  emit('erro')
}

const temFoto = computed(() => !!props.url && !falhou.value)
const inicial = computed(() => (props.nome || '').trim().charAt(0).toUpperCase() || '?')
// o fundo cinza é da inicial; o slot (um ícone, no select de pessoa) fica como era
const cor = computed(() => (temFoto.value || slots.default ? undefined : 'grey-4'))
// o q-avatar mede em em (o font-size é o size): o retrato fica com 3/4 da largura
const formato = computed(() =>
  props.retrato ? { width: '0.75em', borderRadius: '0.12em' } : undefined,
)
</script>

<template>
  <q-avatar :size="size" :color="cor" text-color="grey-8" :style="formato">
    <q-img
      v-if="temFoto"
      :src="url"
      :ratio="retrato ? 3 / 4 : 1"
      fit="cover"
      no-spinner
      class="full-height"
      @error="falha"
    />
    <slot v-else-if="$slots.default" />
    <template v-else>{{ inicial }}</template>
  </q-avatar>
</template>
