<template>
  <div class="flex flex-col min-h-screen">
    <UHeader
      title="MG Papelaria"
      :toggle="false"
    >
      <template #right>
        <span class="text-sm text-muted">Documentos</span>
      </template>
    </UHeader>

    <UMain class="bg-muted">
      <slot />
    </UMain>
  </div>
</template>
