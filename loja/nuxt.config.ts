// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
  modules: [
    '@nuxt/eslint',
    '@nuxt/ui',
    '@vueuse/nuxt'
  ],

  devtools: {
    enabled: true
  },

  css: ['~/assets/css/main.css'],

  ui: {
    eslint: {
      rules: {
        'no-unknown-classes': 'error',
        'no-conflicting-classes': 'error',
        'no-palette-colors': 'error'
      }
    }
  },

  runtimeConfig: {
    public: {
      // NUXT_PUBLIC_API_URL no .env
      apiUrl: ''
    }
  },

  routeRules: {
    // temporário: enquanto a loja não tem página inicial, a entrada é a das cópias
    '/': { redirect: { to: '/copias', statusCode: 302 } },
    // as cópias dependem do celular (localização, pedidos guardados): rodam no navegador
    '/copias': { ssr: false },
    '/copias/**': { ssr: false },
    // a assinatura usa a câmera e o reconhecimento do rosto, que só existem no navegador
    '/documento/**': { ssr: false }
  },

  devServer: {
    https: true,
    host: '0.0.0.0',
    port: 8090
  },

  compatibilityDate: '2026-06-30',

  vite: {
    server: {
      allowedHosts: ['.mgpapelaria.com.br']
    },
    // carregados só quando aparece um PDF ou a selfie: o Vite junta antes, sem recarregar a
    // página no dev
    optimizeDeps: {
      include: ['pdf-lib', 'pdfjs-dist/legacy/build/pdf.mjs', 'konva', 'maxrects-packer', 'jspdf', '@vladmandic/human']
    }
  },

  eslint: {
    config: {
      stylistic: {
        commaDangle: 'never',
        braceStyle: '1tbs'
      }
    }
  },

  // os desenhos que não existem prontos (folha de sulfite, cartão, as páginas marcadas): i-copias-*
  icon: {
    customCollections: [{ prefix: 'copias', dir: './app/assets/icons' }]
  }
})
