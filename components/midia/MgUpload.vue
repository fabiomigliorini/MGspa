<script setup>
import { computed, ref, watch } from 'vue'
import Cropper from 'cropperjs'

// Editor da foto antes de subir (TASK-82): cortar, girar (90° nos botões e grau a grau na barra
// de endireitar), zoom e proporção (quadrada, 3:4 ou livre), com o Cropper.js v2. Base da midia: não sabe de API. Recebe o arquivo (o escolhido no
// aparelho ou o full de uma foto salva) e devolve a foto já cortada em `salvar(blob)`; quem
// chama sobe e fecha. A API guarda só a cortada: o que ficou fora do corte não volta.
// `proporcoes` são as que se pode escolher (com uma só, a escolha nem aparece: a foto de pessoa
// física é sempre 3:4, como a 3x4 de documento). Abre na proporção de `proporcaoInicial` (o papel
// assinado abre na livre) ou na primeira, e com o corte cobrindo `cobertura` da foto (o papel abre
// com a foto inteira, para cortar as bordas).
// O app que usa precisa do `cropperjs` no package.json e do alias no quasar.config.js.
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  arquivo: { type: Blob, default: null },
  titulo: { type: String, default: 'Girar ou cortar' },
  salvando: { type: Boolean, default: false },
  // lado maior da foto que sai; a API ainda aplica o teto do tipo
  maxLado: { type: Number, default: 2048 },
  proporcoes: { type: Array, default: () => ['quadrada', 'livre'] },
  proporcaoInicial: { type: String, default: null },
  cobertura: { type: Number, default: 0.8 },
})

const emit = defineEmits(['update:modelValue', 'salvar'])

const area = ref(null)
const PROPORCOES = { quadrada: ['Quadrada', 1], retrato: ['3:4', 3 / 4], livre: ['Livre', NaN] }
const proporcao = ref(props.proporcaoInicial || props.proporcoes[0])
const opcoesProporcao = computed(() =>
  props.proporcoes.map((p) => ({ label: PROPORCOES[p][0], value: p })),
)

let cropper = null
let src = null

// o template padrão do Cropper.js, sem inclinar (skew) e com o corte cobrindo `cobertura`
const template = (cobertura) =>
  '<cropper-canvas background style="height: 100%">' +
  '<cropper-image rotatable scalable translatable></cropper-image>' +
  '<cropper-shade hidden></cropper-shade>' +
  '<cropper-handle action="select" plain></cropper-handle>' +
  `<cropper-selection initial-coverage="${cobertura}" movable resizable>` +
  '<cropper-grid role="grid" bordered covered></cropper-grid>' +
  '<cropper-crosshair centered></cropper-crosshair>' +
  '<cropper-handle action="move" theme-color="rgba(255, 255, 255, 0.35)"></cropper-handle>' +
  '<cropper-handle action="n-resize"></cropper-handle>' +
  '<cropper-handle action="e-resize"></cropper-handle>' +
  '<cropper-handle action="s-resize"></cropper-handle>' +
  '<cropper-handle action="w-resize"></cropper-handle>' +
  '<cropper-handle action="ne-resize"></cropper-handle>' +
  '<cropper-handle action="nw-resize"></cropper-handle>' +
  '<cropper-handle action="se-resize"></cropper-handle>' +
  '<cropper-handle action="sw-resize"></cropper-handle>' +
  '</cropper-selection>' +
  '</cropper-canvas>'

function aplicarProporcao() {
  const selecao = cropper?.getCropperSelection()
  if (selecao) selecao.aspectRatio = PROPORCOES[proporcao.value][1]
}

function montar() {
  if (!props.arquivo || !area.value) return
  // foto nova começa reta, e na proporção inicial (quem usa pode ter mudado as proporções)
  endireitado = 0
  endireitar.value = 0
  proporcao.value = props.proporcaoInicial || props.proporcoes[0]
  src = URL.createObjectURL(props.arquivo)
  const img = new Image()
  img.src = src
  cropper = new Cropper(img, { container: area.value, template: template(props.cobertura) })
  aplicarProporcao()
}

function desmontar() {
  cropper?.destroy()
  cropper = null
  if (area.value) area.value.innerHTML = ''
  if (src) URL.revokeObjectURL(src)
  src = null
}

watch(proporcao, aplicarProporcao)

const girar = (graus) => cropper?.getCropperImage()?.$rotate(`${graus}deg`)

// Barra de endireitar, de -45° a +45°: o Cropper.js gira somando ao que já girou, então a barra
// aplica só a diferença para o valor anterior
const endireitar = ref(0)
let endireitado = 0
watch(endireitar, (graus) => {
  const diferenca = graus - endireitado
  endireitado = graus
  if (diferenca) girar(diferenca)
})
const zoom = (fator) => cropper?.getCropperImage()?.$zoom(fator)

// formato de saída: png segue png (logotipo com fundo transparente), webp segue webp (o
// navegador que não grava webp devolve png) e o resto vira jpeg
function formato() {
  const tipo = props.arquivo?.type
  if (tipo === 'image/png' || tipo === 'image/webp') return tipo
  return 'image/jpeg'
}

// do clique até o blob sair, o Salvar não aceita outro clique
const gerando = ref(false)

async function salvar() {
  if (gerando.value || props.salvando) return
  const selecao = cropper?.getCropperSelection()
  const imagem = cropper?.getCropperImage()
  if (!selecao || !imagem || !selecao.width || !selecao.height) return
  gerando.value = true
  try {
    await gerar(selecao, imagem)
  } finally {
    gerando.value = false
  }
}

async function gerar(selecao, imagem) {
  // o corte na tela vale selecao.width; na foto, dividido pela escala com que ela aparece
  const [a, b] = imagem.$getTransform()
  const escala = Math.hypot(a, b) || 1
  let largura = selecao.width / escala
  let altura = selecao.height / escala
  const reducao = Math.min(1, props.maxLado / Math.max(largura, altura))
  largura = Math.round(largura * reducao)
  altura = Math.round(altura * reducao)
  const tipo = formato()
  const canvas = await selecao.$toCanvas({
    width: largura,
    height: altura,
    // jpeg não tem transparência: o que ficou fora da foto (depois de girar) sai branco
    beforeDraw: (ctx, c) => {
      if (tipo !== 'image/jpeg') return
      ctx.fillStyle = '#fff'
      ctx.fillRect(0, 0, c.width, c.height)
    },
  })
  const blob = await new Promise((resolve) => canvas.toBlob(resolve, tipo, 0.92))
  if (blob) emit('salvar', blob)
}
</script>

<template>
  <q-dialog
    :model-value="modelValue"
    @update:model-value="emit('update:modelValue', $event)"
    @show="montar"
    @hide="desmontar"
  >
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-item-label header class="text-h6">{{ titulo }}</q-item-label>
      <q-separator inset />
      <q-card-section class="col scroll">
        <div
          ref="area"
          class="relative-position bg-grey-10 overflow-hidden rounded-borders"
          style="height: min(380px, 55vh)"
        />
        <div class="row items-center no-wrap q-mt-sm">
          <q-icon name="straighten" color="grey-7" size="sm" class="q-mr-md">
            <q-tooltip>Endireitar</q-tooltip>
          </q-icon>
          <q-slider
            v-model="endireitar"
            class="col"
            :min="-45"
            :max="45"
            :step="1"
            label
            :label-value="`${endireitar}°`"
            color="grey-7"
          />
          <div class="text-caption text-grey-7 q-ml-md">{{ endireitar }}°</div>
        </div>
        <div class="row items-center justify-between q-mt-sm">
          <div class="row items-center no-wrap">
            <q-btn flat dense round size="sm" color="grey-7" icon="rotate_left" @click="girar(-90)">
              <q-tooltip>Girar à esquerda</q-tooltip>
            </q-btn>
            <q-btn flat dense round size="sm" color="grey-7" icon="rotate_right" @click="girar(90)">
              <q-tooltip>Girar à direita</q-tooltip>
            </q-btn>
            <q-btn flat dense round size="sm" color="grey-7" icon="zoom_out" @click="zoom(-0.1)">
              <q-tooltip>Diminuir</q-tooltip>
            </q-btn>
            <q-btn flat dense round size="sm" color="grey-7" icon="zoom_in" @click="zoom(0.1)">
              <q-tooltip>Aumentar</q-tooltip>
            </q-btn>
          </div>
          <q-option-group
            v-if="opcoesProporcao.length > 1"
            v-model="proporcao"
            inline
            :options="opcoesProporcao"
          />
        </div>
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn
          flat
          label="Cancelar"
          color="grey-8"
          v-close-popup
          tabindex="-1"
          :disable="salvando"
        />
        <q-btn flat label="Salvar" color="primary" :loading="salvando || gerando" @click="salvar" />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
