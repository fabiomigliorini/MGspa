<template>
  <div class="flex flex-col min-h-screen">
    <UHeader
      title="MG Papelaria"
      to="/copias"
      :toggle="false"
    >
      <template #right>
        <span class="text-sm text-muted">Cópias</span>
      </template>
    </UHeader>

    <UMain class="bg-muted">
      <slot />
    </UMain>
  </div>
</template>
