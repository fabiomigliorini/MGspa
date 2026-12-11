<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { formataData, formataTimestamp } from '@components/formatters'
import { textoRetrato } from 'src/utils/escala'

// Ciente da escala (doc-10): o colaborador confere a semana publicada, ou o que
// mudou nela, e assina com o dedo. A assinatura vai como SVG.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codescalaciente: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue', 'assinou'])

const sEscala = escalaStore()

const ciente = ref(null)
const canvas = ref(null)
const tracos = ref([])
let tracoAtual = null

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const prepararQuadro = async () => {
  await nextTick()
  const c = canvas.value
  if (!c) return
  c.width = c.clientWidth
  c.height = c.clientHeight
  desenhar()
}

watch(
  () => props.modelValue,
  async (v) => {
    if (!v || !props.codescalaciente) return
    ciente.value = null
    tracos.value = []
    ciente.value = await sEscala.ciente(props.codescalaciente)
    if (ciente.value && !ciente.value.assinado) prepararQuadro()
  },
)

const ponto = (e) => {
  const r = canvas.value.getBoundingClientRect()
  return [Math.round(e.clientX - r.left), Math.round(e.clientY - r.top)]
}

const desenhar = () => {
  const c = canvas.value
  if (!c) return
  const ctx = c.getContext('2d')
  ctx.clearRect(0, 0, c.width, c.height)
  ctx.lineWidth = 2
  ctx.lineCap = 'round'
  ctx.lineJoin = 'round'
  ctx.strokeStyle = '#212121'
  for (const t of tracos.value) {
    ctx.beginPath()
    t.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)))
    if (t.length === 1) ctx.lineTo(t[0][0] + 0.5, t[0][1] + 0.5)
    ctx.stroke()
  }
}

const inicio = (e) => {
  canvas.value.setPointerCapture(e.pointerId)
  tracoAtual = [ponto(e)]
  tracos.value.push(tracoAtual)
  desenhar()
}

const move = (e) => {
  if (!tracoAtual) return
  tracoAtual.push(ponto(e))
  desenhar()
}

const fim = () => {
  tracoAtual = null
}

const limpar = () => {
  tracos.value = []
  desenhar()
}

const svg = () => {
  const c = canvas.value
  const caminhos = tracos.value
    .map((t) => 'M' + t.map(([x, y]) => `${x} ${y}`).join(' L'))
    .map((d) => `<path d="${d}"/>`)
    .join('')
  return (
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${c.width} ${c.height}">` +
    `<g fill="none" stroke="#212121" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">` +
    caminhos +
    '</g></svg>'
  )
}

const assinar = async () => {
  const ret = await sEscala.assinar(props.codescalaciente, svg())
  if (ret) {
    aberto.value = false
    emit('assinou', ret)
  }
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-item-label header class="text-h6">Ciente da escala</q-item-label>
      <q-separator inset />

      <div v-if="!ciente" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>

      <template v-else>
        <q-list>
          <q-item>
            <q-item-section avatar>
              <q-icon name="person" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ ciente.nome }}</q-item-label>
              <q-item-label caption>{{ ciente.periodo }}</q-item-label>
            </q-item-section>
          </q-item>
          <q-item>
            <q-item-section avatar>
              <q-icon name="info" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label style="white-space: pre-line">{{ ciente.descricao }}</q-item-label>
              <q-item-label caption>O que está assinando</q-item-label>
            </q-item-section>
          </q-item>
          <q-item v-for="(a, i) in ciente.alteracoes" :key="i">
            <q-item-section avatar>
              <q-icon :name="a.troca ? 'swap_horiz' : 'edit'" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ a.texto }}</q-item-label>
              <q-item-label caption>
                Antes: {{ a.antestexto || textoRetrato(a.antes) }}
                <template v-if="a.troca">· troca com {{ a.troca }}</template>
                <template v-if="a.motivo"> · motivo: {{ a.motivo }}</template>
                · {{ a.usuario }}, {{ formataTimestamp(a.criacao) }}
              </q-item-label>
            </q-item-section>
          </q-item>
        </q-list>

        <q-card-section v-if="ciente.assinado">
          <div class="text-caption text-grey-7">
            Assinado em {{ formataData(ciente.assinado) }} às
            {{ ciente.assinado.substring(11, 16) }}
          </div>
          <!-- eslint-disable-next-line vue/no-v-html -->
          <div class="rounded-borders bg-grey-1 q-mt-sm" v-html="ciente.assinatura" />
        </q-card-section>

        <q-card-section v-else>
          <div class="row items-center q-mb-xs">
            <div class="text-caption text-grey-7">Assine com o dedo no quadro</div>
            <q-space />
            <q-btn flat dense round size="sm" color="grey-7" icon="backspace" @click="limpar()">
              <q-tooltip>Limpar</q-tooltip>
            </q-btn>
          </div>
          <canvas
            ref="canvas"
            class="full-width rounded-borders bg-grey-1"
            style="height: 180px; touch-action: none"
            @pointerdown.prevent="inicio"
            @pointermove.prevent="move"
            @pointerup="fim"
            @pointercancel="fim"
            @pointerleave="fim"
          />
        </q-card-section>
      </template>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
        <q-btn
          v-if="ciente && !ciente.assinado"
          flat
          label="Assinar"
          :disable="!tracos.length || sEscala.salvando"
          :loading="sEscala.salvando"
          @click="assinar()"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
