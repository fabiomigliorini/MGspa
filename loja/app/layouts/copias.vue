<template>
  <div class="flex flex-col min-h-screen">
    <!-- o topo é o amarelo do logotipo também no modo escuro, e o texto em cima dele fica escuro nos dois -->
    <UHeader
      to="/copias"
      :toggle="false"
      :ui="{ root: 'bg-mg-amarelo backdrop-blur-none' }"
    >
      <template #title>
        <img
          src="/mg-papelaria.svg"
          alt="MG Papelaria"
          class="h-8 w-auto"
        >
      </template>

      <template #right>
        <span class="text-sm text-toned dark:text-inverted">Cópias</span>
      </template>
    </UHeader>

    <UMain class="bg-muted">
      <slot />
    </UMain>
  </div>
</template>
