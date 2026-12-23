<script setup>
// Cabeçalho das telas da escala: setas para o período anterior e o seguinte,
// o título e, à direita, as ações da tela (no celular descem para baixo).
// Na semana e no dia, a linha de baixo do título é a trilha que sobe até o mês:
// "Janeiro de 2027 › 04 a 10/01", cada parte um link.

defineProps({
  titulo: { type: String, default: '' },
  subtitulo: { type: String, default: '' },
  // [{ label, to, sep }]: sep é o separador antes do item, › se não vier
  trilha: { type: Array, default: () => [] },
  anterior: { type: [Object, String], default: null },
  proximo: { type: [Object, String], default: null },
})
</script>

<template>
  <div class="row items-center q-mb-md">
    <div class="col-12 col-sm row items-center no-wrap">
      <q-btn
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="chevron_left"
        :to="anterior"
        :disable="!anterior"
      >
        <q-tooltip>Anterior</q-tooltip>
      </q-btn>
      <div class="col q-mx-sm overflow-hidden">
        <div class="text-h5 ellipsis">{{ titulo }}</div>
        <div class="text-caption text-grey-7 ellipsis">
          <template v-for="(t, i) in trilha" :key="i">
            <span v-if="i" class="q-mx-xs">{{ t.sep || '›' }}</span>
            <router-link v-if="t.to" :to="t.to" class="text-primary">{{ t.label }}</router-link>
            <span v-else>{{ t.label }}</span>
          </template>
          <template v-if="trilha.length && subtitulo"> · </template>
          {{ subtitulo }}
        </div>
      </div>
      <q-btn
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="chevron_right"
        :to="proximo"
        :disable="!proximo"
      >
        <q-tooltip>Seguinte</q-tooltip>
      </q-btn>
    </div>
    <div class="col-12 col-sm-auto row items-center justify-end no-wrap q-gutter-sm">
      <slot />
    </div>
  </div>
</template>
