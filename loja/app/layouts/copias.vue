<template>
  <div class="flex flex-col min-h-screen">
    <!-- o topo é o amarelo do logotipo no claro e o azul-marinho da paleta (o 900 do primary) no escuro, sem a linha de baixo;
         o logotipo é o mesmo nos dois, no quadro amarelo dele, que no escuro aparece com os cantos arredondados -->
    <UHeader
      to="/copias"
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
        <span class="text-sm text-toned">Cópias</span>
        <!-- o tema que o cliente escolhe fica no navegador; sem escolher, segue o sistema.
             No celular o botão mostra só o ícone, para caber ao lado do logotipo; a lista tem os nomes -->
        <UColorModeSelect
          variant="none"
          size="sm"
          aria-label="Tema"
          :ui="{
            base: 'text-toned',
            value: 'hidden sm:inline',
            content: 'w-auto min-w-(--reka-combobox-trigger-width)',
            leadingIcon: 'text-toned',
            trailingIcon: 'text-toned'
          }"
        />
      </template>
    </UHeader>

    <UMain class="bg-muted">
      <slot />
    </UMain>
  </div>
</template>
