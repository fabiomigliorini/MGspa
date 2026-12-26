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
        <!-- o tema que o cliente escolhe fica no navegador; sem escolher, segue o sistema.
             No celular o botão mostra só o ícone, para caber ao lado do logotipo; a lista tem os nomes -->
        <UColorModeSelect
          variant="none"
          size="sm"
          aria-label="Tema"
          :ui="{
            base: 'text-toned dark:text-inverted',
            value: 'hidden sm:inline',
            content: 'w-auto min-w-(--reka-combobox-trigger-width)',
            leadingIcon: 'text-toned dark:text-inverted',
            trailingIcon: 'text-toned dark:text-inverted'
          }"
        />
      </template>
    </UHeader>

    <UMain class="bg-muted">
      <slot />
    </UMain>
  </div>
</template>
