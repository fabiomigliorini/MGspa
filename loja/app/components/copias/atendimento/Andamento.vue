<script setup lang="ts">
// O histórico do atendimento, do mais antigo ao mais novo, e no fim, em cinza, as etapas que
// faltam. O servidor já manda montado: aqui só se desenha, sem conta nenhuma.
import type { TimelineItem } from '@nuxt/ui'

const props = defineProps<{ linha: PontoLinha[] }>()

// a hora leva o dia no primeiro ponto e quando o dia muda; o que falta não tem hora
function quando(p: PontoLinha, anterior: PontoLinha | undefined): string | undefined {
  if (p.tipo === 'falta') return undefined
  const { data, hora } = dataEHora(p.hora)
  const mesmoDia = anterior && anterior.tipo !== 'falta' && anterior.hora.slice(0, 10) === p.hora.slice(0, 10)
  return mesmoDia ? hora : `${data.slice(0, 5)} ${hora}`
}

const itens = computed<TimelineItem[]>(() => props.linha.map((p, i) => {
  const hora = quando(p, props.linha[i - 1])

  if (p.tipo === 'evento') {
    // o acontecimento sem etapa: uma bolinha, sem ícone, e a linha mais baixa
    return {
      date: hora,
      title: p.descricao,
      ui: {
        indicator: 'size-2.5 mt-2.5',
        wrapper: 'pb-3',
        title: 'font-normal text-toned'
      }
    }
  }
  return {
    date: hora,
    title: p.nome,
    description: p.tipo === 'situacao' ? (p.descricao ?? undefined) : undefined,
    icon: iconeDaEtapa(p.etapa),
    ui: p.tipo === 'falta'
      ? { indicator: 'ring ring-accented text-dimmed', title: 'text-muted' }
      : undefined
  }
}))

// o último ponto que já aconteceu é o de agora: o trilho até ele fica na cor, o que sai dele
// para o que falta fica cinza
const agora = computed(() => props.linha.map(p => p.tipo !== 'falta').lastIndexOf(true))
</script>

<template>
  <UCard :ui="{ header: 'py-3 sm:py-3' }">
    <template #header>
      <h2 class="text-sm text-muted">
        Andamento
      </h2>
    </template>

    <UTimeline
      :items="itens"
      :model-value="agora"
      size="sm"
      :ui="{ container: 'w-7', wrapper: 'group-last:pb-0' }"
    />
  </UCard>
</template>
