<script setup>
// Uma aba por unidade nas telas da escala (mês, semana e dia).

defineProps({
  modelValue: { type: Number, default: null },
  unidades: { type: Array, default: () => [] },
})
defineEmits(['update:modelValue'])
</script>

<template>
  <q-tabs
    :model-value="modelValue"
    align="left"
    active-color="primary"
    indicator-color="primary"
    class="text-grey-7"
    no-caps
    outside-arrows
    mobile-arrows
    @update:model-value="(v) => $emit('update:modelValue', v)"
  >
    <q-tab
      v-for="u in unidades"
      :key="u.codunidadenegocio"
      :name="u.codunidadenegocio"
      :label="u.descricao"
    />
  </q-tabs>
  <q-separator class="q-mb-md" />
</template>
