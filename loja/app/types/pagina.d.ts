// O que cada página diz ao layout (layouts/default.vue) pelo definePageMeta.
declare module '#app' {
  interface PageMeta {
    // a seção da página, à direita no topo; com para, o nome leva até ela
    secao?: { nome: string, para?: string }
    // a página do cliente que convida a instalar o app (o cartão InstalarApp, TASK-382)
    instalar?: boolean
  }
}

export {}
