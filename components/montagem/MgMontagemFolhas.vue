<script setup>
// As folhas da montagem de fotos numa lista corrida (TASK-324): duas por linha no celular, quatro no
// computador, com o número embaixo e o ! na folha que tem foto que vai sair borrada. A lista só
// mostra: tocar numa folha a abre no editor (evento abrir), e o Mais uma folha põe uma no fim.
import { ref, watch, onBeforeUnmount } from 'vue'
import { DPI_MINIMO, dpi } from './encaixe'
import { desenharItem } from './imagens'

const props = defineProps({
  // { tamanho, largura, altura } em mm
  folha: { type: Object, required: true },
  paginas: { type: Array, required: true },
})
const emit = defineEmits(['abrir', 'adicionar'])

const temBorrada = (p) => p.itens.some((item) => dpi(item) < DPI_MINIMO)

// a folha em JPEG, com as prévias das fotos; a vaga vazia em cinza
const LARGURA_MINIATURA = 240
const miniaturaDa = (p) => {
  const f = props.folha
  const pxPorMm = (LARGURA_MINIATURA * Math.min(2, window.devicePixelRatio || 1)) / f.largura
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(f.largura * pxPorMm)
  canvas.height = Math.round(f.altura * pxPorMm)
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.scale(pxPorMm, pxPorMm)
  ctx.fillStyle = '#e0e0e0'
  for (const v of p.vazias) ctx.fillRect(v.x, v.y, v.w, v.h)
  for (const item of p.itens) {
    if (item.foto.previa?.complete) desenharItem(ctx, item, item.foto.previa)
  }
  const src = canvas.toDataURL('image/jpeg', 0.8)
  canvas.width = 0
  canvas.height = 0
  return src
}

// redesenha só a folha que mudou: a assinatura é o que aparece na miniatura
const feitas = new WeakMap() // folha → { assinatura, src }
const assinatura = (p) =>
  JSON.stringify([
    p.vazias,
    p.itens.map((i) => [
      i.foto.id,
      !!i.foto.previa?.complete,
      i.x,
      i.y,
      i.w,
      i.h,
      i.rot,
      i.corte,
      i.conter,
      i.linha,
    ]),
  ])
const miniaturaGuardada = (p) => {
  const a = assinatura(p)
  const feita = feitas.get(p)
  if (feita?.assinatura === a) return feita.src
  const src = miniaturaDa(p)
  feitas.set(p, { assinatura: a, src })
  return src
}

const miniaturas = ref([])
let timer = null
watch(
  () => props.paginas,
  () => {
    clearTimeout(timer)
    timer = setTimeout(() => {
      miniaturas.value = props.paginas.map(miniaturaGuardada)
    }, 150)
  },
  { deep: true, immediate: true },
)
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div class="row q-col-gutter-md">
    <!-- a folha inteira, com o número embaixo, é o toque -->
    <div v-for="(p, i) in paginas" :key="i" class="col-6 col-sm-3">
      <div class="cursor-pointer" @click="emit('abrir', i)">
        <div v-ripple class="relative-position">
          <q-responsive :ratio="folha.largura / folha.altura" class="bg-white shadow-2">
            <img v-if="miniaturas[i]" :src="miniaturas[i]" :alt="`Folha ${i + 1}`" class="fit" />
          </q-responsive>
          <q-badge v-if="temBorrada(p)" color="orange-9" label="!" floating>
            <q-tooltip>Tem foto que vai sair borrada</q-tooltip>
          </q-badge>
        </div>
        <div class="text-caption text-grey-8 text-center q-mt-xs">Folha {{ i + 1 }}</div>
      </div>
    </div>

    <div class="col-6 col-sm-3">
      <div class="cursor-pointer" @click="emit('adicionar')">
        <q-card v-ripple flat bordered class="text-primary relative-position">
          <q-responsive :ratio="folha.largura / folha.altura">
            <div class="column flex-center">
              <q-icon name="add" size="40px" />
            </div>
          </q-responsive>
        </q-card>
        <div class="text-caption text-grey-8 text-center q-mt-xs">Mais uma folha</div>
      </div>
    </div>
  </div>
</template>
