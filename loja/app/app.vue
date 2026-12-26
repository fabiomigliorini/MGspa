<script setup lang="ts">
import { pt_br } from '@nuxt/ui/locale'

// a barra do celular na cor do topo: o amarelo do logotipo no claro, o azul-marinho no escuro
const colorMode = useColorMode()
const corDaBarra = computed(() => colorMode.value === 'dark' ? '#002269' : '#FFEC00')

useHead({
  meta: [
    { name: 'viewport', content: 'width=device-width, initial-scale=1' },
    // o iPhone não transforma em telefone os números do texto (CPF, CNPJ, valores)
    { name: 'format-detection', content: 'telephone=no' },
    { name: 'theme-color', content: corDaBarra },
    // o nome embaixo do ícone na tela inicial do iPhone, no lugar do título da página
    { name: 'apple-mobile-web-app-title', content: 'MG Papelaria' }
  ],
  // instalar na tela inicial: o nome e o selo da MG; sem service worker, nada fica guardado no celular
  link: [
    { rel: 'icon', href: '/favicon.ico' },
    { rel: 'manifest', href: '/manifest.webmanifest' },
    { rel: 'apple-touch-icon', href: '/apple-touch-icon.png' }
  ],
  htmlAttrs: {
    lang: 'pt-BR'
  }
})
</script>

<template>
  <UApp :locale="pt_br">
    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>
  </UApp>
</template>
