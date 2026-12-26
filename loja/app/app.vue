<script setup lang="ts">
import { pt_br } from '@nuxt/ui/locale'

// a barra do celular na cor do topo: o amarelo do logotipo no claro, o azul-marinho no escuro
const colorMode = useColorMode()
const corDaBarra = computed(() => colorMode.value === 'dark' ? '#002269' : '#FFEC00')

// splash do iPhone e do iPad, em pé: pixels da imagem, largura e altura em pontos e a densidade
// da tela (a mesma lista do icones/gerar.py, que gera as imagens)
const splashes = [
  [1320, 2868, 440, 956, 3], [1206, 2622, 402, 874, 3], [1260, 2736, 420, 912, 3],
  [1290, 2796, 430, 932, 3], [1179, 2556, 393, 852, 3], [1284, 2778, 428, 926, 3],
  [1170, 2532, 390, 844, 3], [1125, 2436, 375, 812, 3], [1242, 2688, 414, 896, 3],
  [828, 1792, 414, 896, 2], [1242, 2208, 414, 736, 3], [750, 1334, 375, 667, 2],
  [2064, 2752, 1032, 1376, 2], [2048, 2732, 1024, 1366, 2], [1668, 2420, 834, 1210, 2],
  [1668, 2388, 834, 1194, 2], [1640, 2360, 820, 1180, 2], [1620, 2160, 810, 1080, 2],
  [1488, 2266, 744, 1133, 2]
].map(([w, h, wpt, hpt, dpr]) => ({
  rel: 'apple-touch-startup-image',
  media: `(device-width: ${wpt}px) and (device-height: ${hpt}px) and (-webkit-device-pixel-ratio: ${dpr}) and (orientation: portrait)`,
  href: `/icons/apple-splash-${w}x${h}.jpg`
}))

// ícone e nome: padrão no doc-18; os arquivos saem do icones/gerar.py. O loja leva o MG
// inclinado do logotipo, sem nome.
useHead({
  meta: [
    { name: 'viewport', content: 'width=device-width, initial-scale=1' },
    // o iPhone não transforma em telefone os números do texto (CPF, CNPJ, valores)
    { name: 'format-detection', content: 'telephone=no' },
    { name: 'theme-color', content: corDaBarra },
    { name: 'mobile-web-app-capable', content: 'yes' },
    // sem ele o iPhone não mostra a splash
    { name: 'apple-mobile-web-app-capable', content: 'yes' },
    // o nome embaixo do ícone na tela inicial do iPhone, no lugar do título da página
    { name: 'apple-mobile-web-app-title', content: 'MG Papelaria' },
    { name: 'msapplication-TileImage', content: '/icons/ms-icon-144x144.png' },
    { name: 'msapplication-TileColor', content: '#FFEC00' }
  ],
  // instalar na tela inicial: o nome e o MG; sem service worker, nada fica guardado no celular
  link: [
    { rel: 'icon', type: 'image/svg+xml', href: '/favicon.svg' },
    { rel: 'alternate icon', type: 'image/png', sizes: '128x128', href: '/icons/favicon-128x128.png' },
    { rel: 'alternate icon', type: 'image/png', sizes: '96x96', href: '/icons/favicon-96x96.png' },
    { rel: 'alternate icon', type: 'image/png', sizes: '32x32', href: '/icons/favicon-32x32.png' },
    { rel: 'alternate icon', type: 'image/png', sizes: '16x16', href: '/icons/favicon-16x16.png' },
    { rel: 'alternate icon', type: 'image/x-icon', href: '/favicon.ico' },
    { rel: 'manifest', href: '/manifest.webmanifest' },
    { rel: 'apple-touch-icon', href: '/icons/apple-icon-120x120.png' },
    { rel: 'apple-touch-icon', sizes: '152x152', href: '/icons/apple-icon-152x152.png' },
    { rel: 'apple-touch-icon', sizes: '167x167', href: '/icons/apple-icon-167x167.png' },
    { rel: 'apple-touch-icon', sizes: '180x180', href: '/icons/apple-icon-180x180.png' },
    { rel: 'mask-icon', color: '#FF0000', href: '/icons/safari-pinned-tab.svg' },
    ...splashes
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
