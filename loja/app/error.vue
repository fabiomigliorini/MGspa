<script setup lang="ts">
import type { NuxtError } from '#app'
import { pt_br } from '@nuxt/ui/locale'

const props = defineProps<{ error: NuxtError }>()

// a página que não existe ganha um texto para quem chegou por um link; os outros erros não
// mostram o detalhe técnico ao cliente
const naoEncontrada = computed(() => props.error.statusCode === 404)

const erro = computed(() => ({
  statusCode: props.error.statusCode,
  statusMessage: naoEncontrada.value ? 'Página não encontrada' : 'Algo deu errado',
  message: naoEncontrada.value
    ? 'O link pode estar incompleto ou ter mudado. Confira o endereço ou comece de novo pelas cópias.'
    : 'Não foi possível abrir esta página agora. Tente de novo daqui a pouco.'
}))

useHead({
  htmlAttrs: {
    lang: 'pt-BR'
  }
})

useSeoMeta({
  title: () => `${erro.value.statusMessage} · MG Papelaria`
})
</script>

<template>
  <UApp :locale="pt_br">
    <NuxtLayout name="copias">
      <!-- div: o <main> já é o do layout -->
      <UError
        as="div"
        :error="erro"
        :icon="naoEncontrada ? 'i-lucide-search-x' : 'i-lucide-circle-alert'"
        redirect="/copias"
        :clear="{ label: 'Ir para as cópias', icon: 'i-lucide-printer', size: 'lg' }"
      />
    </NuxtLayout>
  </UApp>
</template>
