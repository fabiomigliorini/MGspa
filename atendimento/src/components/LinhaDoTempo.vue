<script setup>
import { formataHora, formataTimestamp } from '@components/formatters'

// O andamento do atendimento, para o cliente (TASK-331): os eventos um a um, do mais antigo ao
// mais novo, com o vai e volta, e embaixo, em cinza, as etapas que faltam. O ponto grande, com o
// ícone, é a mudança de situação; o pequeno, o que aconteceu sem mudar a situação (os arquivos
// que ele mandou, a venda aberta). Só leitura, sem quem fez nem o número do negócio.
const props = defineProps({
  // [{ tipo: 'situacao' | 'evento' | 'falta', nome, icone, descricao, hora }]
  pontos: { type: Array, required: true },
})

// a hora; o primeiro ponto e o que muda de dia levam a data junto
const quando = (i) => {
  const p = props.pontos[i]
  if (!p.hora) return ''
  const antes = props.pontos[i - 1]?.hora
  if (!antes || antes.slice(0, 10) !== p.hora.slice(0, 10)) return formataTimestamp(p.hora, 0)
  return formataHora(p.hora)
}

// o meio do ponto, onde o trilho chega e de onde sai
const centro = (p) => (p.tipo === 'evento' ? 13 : 20)
</script>

<template>
  <q-card flat bordered class="q-mb-md">
    <q-item-label header>Andamento</q-item-label>
    <div class="q-px-md q-pb-md">
      <div
        v-for="(p, i) in pontos"
        :key="i"
        class="row no-wrap"
        :style="`min-height: ${p.tipo === 'evento' ? 26 : 40}px`"
      >
        <!-- a hora -->
        <div
          class="text-caption text-grey-7 text-right q-pr-sm"
          :style="`width: 46px; flex: none; line-height: 1.2; padding-top: ${p.tipo === 'evento' ? 4 : 11}px`"
        >
          {{ quando(i) }}
        </div>

        <!-- o trilho e o ponto -->
        <div class="relative-position" style="width: 36px; flex: none">
          <div
            v-if="i > 0"
            class="absolute"
            :class="p.tipo === 'falta' ? 'bg-grey-4' : 'bg-primary'"
            :style="`left: 17px; width: 2px; top: 0; height: ${centro(p)}px`"
          />
          <div
            v-if="i < pontos.length - 1"
            class="absolute"
            :class="pontos[i + 1].tipo === 'falta' ? 'bg-grey-4' : 'bg-primary'"
            :style="`left: 17px; width: 2px; bottom: 0; top: ${centro(p)}px`"
          />
          <div
            class="absolute row justify-center"
            :style="`left: 0; right: 0; top: ${p.tipo === 'evento' ? 8 : 5}px`"
          >
            <q-avatar
              v-if="p.tipo === 'situacao'"
              size="30px"
              font-size="17px"
              :icon="p.icone"
              color="primary"
              text-color="white"
            />
            <q-avatar
              v-else-if="p.tipo === 'falta'"
              size="30px"
              font-size="17px"
              :icon="p.icone"
              color="grey-2"
              text-color="grey-5"
              style="border: 2px solid #e0e0e0"
            />
            <div v-else class="bg-primary" style="width: 10px; height: 10px; border-radius: 50%" />
          </div>
        </div>

        <!-- o que aconteceu -->
        <div
          class="col q-pl-sm q-pb-xs"
          :style="`min-width: 0; padding-top: ${p.tipo === 'evento' ? 2 : 9}px`"
        >
          <span v-if="p.tipo === 'evento'" class="text-body2 text-grey-8">{{ p.descricao }}</span>
          <template v-else>
            <span class="text-weight-medium" :class="{ 'text-grey-6': p.tipo === 'falta' }">{{
              p.nome
            }}</span>
            <span v-if="p.descricao" class="text-grey-7"> · {{ p.descricao }}</span>
          </template>
        </div>
      </div>
    </div>
  </q-card>
</template>
