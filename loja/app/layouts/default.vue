<script setup lang="ts">
// O único layout da loja: todas as páginas têm o mesmo topo. Cada página diz a seção dela no
// definePageMeta({ secao }), que aparece à direita.
//
// O fundo do topo é o amarelo do logotipo no claro e o azul-marinho da paleta (o 900 do primary)
// no escuro, sem a linha de baixo; o logotipo é o mesmo nos dois, no quadro amarelo dele, que no
// escuro aparece com os cantos arredondados. O lado direito segue o UHeader do Nuxt UI: a seção e
// o claro/escuro, botões neutros sem fundo, do mesmo tamanho. O claro/escuro é o botão só com o
// ícone; a escolha fica no navegador e, sem escolher, segue o sistema.
const route = useRoute()
const secao = computed(() => route.meta.secao)
</script>

<template>
  <div class="flex flex-col min-h-screen">
    <UHeader
      :toggle="false"
      :ui="{
        root: 'bg-mg-amarelo dark:bg-primary-900 dark:border-primary-900 backdrop-blur-none'
      }"
    >
      <template #title>
        <img
          src="/mg-papelaria.svg"
          alt="MG Papelaria"
          class="h-8 w-auto rounded-md"
        >
      </template>

      <template #right>
        <template v-if="secao">
          <UButton
            v-if="secao.para"
            :label="secao.nome"
            :to="secao.para"
            color="neutral"
            variant="ghost"
          />
          <!-- a seção sem endereço próprio é só o nome, na letra do botão -->
          <span
            v-else
            class="px-2.5 text-sm font-medium text-default"
          >{{ secao.nome }}</span>
        </template>
        <UColorModeButton />
      </template>
    </UHeader>

    <UMain class="bg-muted">
      <slot />
    </UMain>

    <ClientOnly>
      <InstalarApp v-if="route.meta.instalar" />
    </ClientOnly>
  </div>
</template>
