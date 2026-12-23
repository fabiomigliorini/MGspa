<script setup>
defineProps({
  title: { type: String, required: true },
})
</script>

<template>
  <div class="text-caption text-grey-7 q-mt-md q-mb-sm">{{ title }}</div>
  <slot />
</template>
