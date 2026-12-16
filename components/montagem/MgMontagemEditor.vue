<script setup>
// Editor da montagem de fotos (TASK-324): mostra as folhas montadas, uma por vez. Abre no
// encaixe automático, onde o cliente ajusta na vaga: arrasta uma foto sobre a outra para trocar
// de lugar (ou para uma vaga vazia), e com a foto tocada gira, enquadra ou tira. O botão "Mover à
// vontade" passa para o modo livre: mover e mudar o tamanho de cada foto (sempre na proporção
// dela, sem distorcer). Voltar ao encaixe pede a quem usa para montar de novo (evento reencaixar).
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useQuasar } from 'quasar'
import Konva from 'konva'
import MgMontagemCorte from './MgMontagemCorte.vue'
import {
  MARGEM,
  DPI_MINIMO,
  desenho,
  dpi,
  folhaDaPagina,
  girar,
  mover,
  podeTrocar,
  proporcaoDaVaga,
  soltar,
  tirar,
  trocar,
} from './encaixe'

const props = defineProps({
  // { tamanho, largura, altura } em mm
  folha: { type: Object, required: true },
})
const paginas = defineModel('paginas', { type: Array, required: true })
const livre = defineModel('livre', { type: Boolean, default: false })
const emit = defineEmits(['reencaixar'])

const $q = useQuasar()

const indice = ref(0)
const pagina = computed(() => paginas.value[indice.value] || null)
// a folha da vez: a do mosaico é deitada
const folhaDaVez = computed(() => folhaDaPagina(pagina.value, props.folha))
const selecionado = ref(null)
const borradas = computed(() => paginas.value.flatMap((p) => p.itens).filter(borrada).length)

const borrada = (item) => dpi(item) < DPI_MINIMO

// ---- o palco: a folha inteira cabendo na tela, em mm com a escala do palco ----
const caixa = ref(null)
const palco = ref(null)
let stage = null
let layer = null
let escala = 1
let observador = null

const medir = () => {
  const largura = caixa.value.clientWidth - 16
  // a folha inteira na tela, com folga para os botões
  const alturaMaxima = Math.max(240, $q.screen.height - 300)
  const { largura: fl, altura: fa } = folhaDaVez.value
  const w = Math.max(200, Math.min(largura, (alturaMaxima * fl) / fa))
  escala = w / fl
  return { width: w, height: fa * escala }
}

const limitarNaFolha = (item) => (pos) => ({
  x: Math.min((folhaDaVez.value.largura - item.w) * escala, Math.max(0, pos.x)),
  y: Math.min((folhaDaVez.value.altura - item.h) * escala, Math.max(0, pos.y)),
})

const contem = (r, x, y) => x >= r.x && x <= r.x + r.w && y >= r.y && y <= r.y + r.h

// arrastou para cima de outra foto do mesmo tamanho: trocam; para uma vaga vazia: muda para lá
const soltarNaVaga = (item, grupo) => {
  const x = grupo.x() + item.w / 2
  const y = grupo.y() + item.h / 2
  const alvo = pagina.value.itens.find((i) => i !== item && contem(i, x, y))
  if (alvo && podeTrocar(pagina.value, item, alvo)) {
    trocar(item, alvo)
    selecionado.value = alvo
  } else {
    const vazia = pagina.value.vazias.find(
      (v) => contem(v, x, y) && podeTrocar(pagina.value, item, v),
    )
    if (vazia) mover(pagina.value, item, vazia)
  }
  desenhar()
}

const fimDaTransformacao = (item, grupo) => {
  const proporcao = item.w / item.h
  item.w = item.w * grupo.scaleX()
  item.h = item.w / proporcao
  item.x = grupo.x()
  item.y = grupo.y()
  desenhar()
}

const desenharItem = (item) => {
  const grupo = new Konva.Group({
    x: item.x,
    y: item.y,
    draggable: true,
    clipX: 0,
    clipY: 0,
    clipWidth: item.w,
    clipHeight: item.h,
  })
  // a vaga (e o toque nela, mesmo onde a foto inteira não cobre): branca como sai no papel, com
  // o contorno tracejado para ver a sobra
  grupo.add(
    new Konva.Rect({
      width: item.w,
      height: item.h,
      fill: 'white',
      stroke: item.conter ? '#bdbdbd' : null,
      strokeWidth: 0.5,
      dash: [3, 2],
    }),
  )

  const d = desenho(item)
  const img = item.foto.previa
  const [w, h] = item.rot ? [d.h, d.w] : [d.w, d.h]
  grupo.add(
    new Konva.Image({
      image: img,
      x: d.x - item.x + d.w / 2,
      y: d.y - item.y + d.h / 2,
      width: w,
      height: h,
      offsetX: w / 2,
      offsetY: h / 2,
      rotation: item.rot,
      crop: {
        x: item.corte.x * img.naturalWidth,
        y: item.corte.y * img.naturalHeight,
        width: item.corte.w * img.naturalWidth,
        height: item.corte.h * img.naturalHeight,
      },
    }),
  )
  if (item.linha) {
    grupo.add(
      new Konva.Rect({
        width: item.w,
        height: item.h,
        stroke: '#bdbdbd',
        strokeWidth: 0.4,
        listening: false,
      }),
    )
  }
  if (borrada(item)) {
    const r = Math.min(5, item.w / 8)
    grupo.add(
      new Konva.Circle({
        x: item.w - r - 2,
        y: r + 2,
        radius: r,
        fill: '#ef6c00',
        listening: false,
      }),
    )
    grupo.add(
      new Konva.Text({
        x: item.w - 2 * r - 2,
        y: 2,
        width: 2 * r,
        height: 2 * r,
        text: '!',
        fontSize: r * 1.6,
        fontStyle: 'bold',
        fill: 'white',
        align: 'center',
        verticalAlign: 'middle',
        listening: false,
      }),
    )
  }
  grupo.on('click tap', () => {
    selecionado.value = item
  })
  if (livre.value) {
    grupo.dragBoundFunc(limitarNaFolha(item))
    // seleciona só no fim: redesenhar no meio do arrasto solta a foto
    grupo.on('dragend', () => {
      item.x = grupo.x()
      item.y = grupo.y()
      selecionado.value = item
    })
    grupo.on('transformend', () => fimDaTransformacao(item, grupo))
  } else {
    grupo.on('dragstart', () => grupo.moveToTop())
    grupo.on('dragend', () => soltarNaVaga(item, grupo))
  }
  layer.add(grupo)
  return grupo
}

const desenhar = () => {
  if (!stage || !pagina.value) return
  layer.destroyChildren()
  const { largura, altura } = folhaDaVez.value
  layer.add(new Konva.Rect({ width: largura, height: altura, fill: 'white', name: 'folha' }))
  // a margem que a copiadora não imprime
  layer.add(
    new Konva.Rect({
      x: MARGEM,
      y: MARGEM,
      width: largura - 2 * MARGEM,
      height: altura - 2 * MARGEM,
      stroke: '#e0e0e0',
      strokeWidth: 0.4,
      dash: [2, 2],
      listening: false,
    }),
  )
  for (const v of pagina.value.vazias) {
    layer.add(
      new Konva.Rect({
        x: v.x,
        y: v.y,
        width: v.w,
        height: v.h,
        fill: '#fafafa',
        stroke: '#bdbdbd',
        strokeWidth: 0.5,
        dash: [3, 2],
        listening: false,
      }),
    )
  }
  let grupoSelecionado = null
  for (const item of pagina.value.itens) {
    const g = desenharItem(item)
    if (item === selecionado.value) grupoSelecionado = g
  }
  // a foto tocada: a borda por dentro, por cima de tudo (no modo livre, quem marca são os cantos)
  const s = selecionado.value
  if (!livre.value && grupoSelecionado) {
    layer.add(
      new Konva.Rect({
        x: s.x + 0.9,
        y: s.y + 0.9,
        width: s.w - 1.8,
        height: s.h - 1.8,
        stroke: '#1976d2',
        strokeWidth: 1.8,
        listening: false,
      }),
    )
  }
  if (livre.value && grupoSelecionado) {
    const W = largura * escala
    const H = altura * escala
    grupoSelecionado.moveToTop()
    layer.add(
      new Konva.Transformer({
        nodes: [grupoSelecionado],
        keepRatio: true,
        rotateEnabled: false,
        enabledAnchors: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
        anchorSize: 14,
        boundBoxFunc: (antes, depois) =>
          depois.width < 15 * escala ||
          depois.x < -0.5 ||
          depois.y < -0.5 ||
          depois.x + depois.width > W + 0.5 ||
          depois.y + depois.height > H + 0.5
            ? antes
            : depois,
      }),
    )
  }
  layer.batchDraw()
}

const montarPalco = () => {
  if (!caixa.value) return
  const tamanho = medir()
  if (!stage) {
    stage = new Konva.Stage({ container: palco.value, ...tamanho })
    layer = new Konva.Layer()
    stage.add(layer)
    // tocar fora das fotos tira a seleção
    stage.on('click tap', (e) => {
      if (e.target === stage || e.target.name() === 'folha') selecionado.value = null
    })
  } else {
    stage.size(tamanho)
  }
  layer.scale({ x: escala, y: escala })
  desenhar()
}

// ---- as ações da foto tocada ----
const girarSelecionado = () => {
  const item = selecionado.value
  if (livre.value) {
    // no modo livre a foto é a vaga: gira inteira, no mesmo lugar, sem recortar de novo
    const cx = item.x + item.w / 2
    const cy = item.y + item.h / 2
    ;[item.w, item.h] = [item.h, item.w]
    item.x = Math.min(folhaDaVez.value.largura - item.w, Math.max(0, cx - item.w / 2))
    item.y = Math.min(folhaDaVez.value.altura - item.h, Math.max(0, cy - item.h / 2))
    item.rot = item.rot ? 0 : 90
  } else {
    girar(item)
  }
}

const tirarSelecionado = () => {
  tirar(pagina.value, selecionado.value, livre.value)
  selecionado.value = null
  if (!pagina.value.itens.length) {
    paginas.value.splice(indice.value, 1)
    indice.value = Math.max(0, Math.min(indice.value, paginas.value.length - 1))
  }
}

const enquadrando = ref(false)
const corteEdicao = ref(null)
const enquadrar = () => {
  corteEdicao.value = { ...selecionado.value.corte }
  enquadrando.value = true
}
const confirmarEnquadramento = () => {
  selecionado.value.corte = corteEdicao.value
  enquadrando.value = false
}

// ---- os modos ----
const entrarLivre = () => {
  soltar(paginas.value)
  livre.value = true
}
const voltarAoEncaixe = () => {
  $q.dialog({
    title: 'Voltar ao encaixe automático?',
    message: 'As fotos voltam para as vagas e o que foi mudado no modo livre se perde.',
    cancel: true,
  }).onOk(() => emit('reencaixar'))
}

// montou de novo: começa da primeira folha
watch(
  () => paginas.value,
  () => {
    indice.value = 0
    selecionado.value = null
  },
)
watch(indice, () => {
  selecionado.value = null
})
watch(() => [paginas.value, selecionado.value, livre.value, indice.value], desenhar, {
  deep: true,
})
// a folha deitada (mosaico) e a em pé têm palcos de tamanhos diferentes
watch(() => pagina.value?.deitada, montarPalco)

onMounted(() => {
  montarPalco()
  observador = new ResizeObserver(() => {
    if (stage && medir().width !== stage.width()) montarPalco()
  })
  observador.observe(caixa.value)
})

onBeforeUnmount(() => {
  observador?.disconnect()
  stage?.destroy()
})
</script>

<template>
  <div>
    <div class="row items-center justify-between q-mb-sm">
      <q-btn
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="chevron_left"
        :disable="indice === 0"
        aria-label="Folha anterior"
        @click="indice--"
      >
        <q-tooltip>Folha anterior</q-tooltip>
      </q-btn>
      <div class="text-subtitle1">
        Folha {{ indice + 1 }} de {{ paginas.length }} · {{ folha.tamanho }}
      </div>
      <q-btn
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="chevron_right"
        :disable="indice >= paginas.length - 1"
        aria-label="Próxima folha"
        @click="indice++"
      >
        <q-tooltip>Próxima folha</q-tooltip>
      </q-btn>
    </div>

    <div ref="caixa" class="row justify-center bg-grey-4 rounded-borders q-pa-sm">
      <div ref="palco" style="touch-action: none" />
    </div>

    <div v-if="selecionado" class="q-mt-sm">
      <div class="row justify-center q-gutter-sm">
        <q-btn
          outline
          no-caps
          color="primary"
          icon="rotate_90_degrees_cw"
          label="Girar"
          @click="girarSelecionado"
        />
        <q-btn
          v-if="!selecionado.conter"
          outline
          no-caps
          color="primary"
          icon="crop"
          label="Enquadrar"
          @click="enquadrar"
        />
        <q-btn
          outline
          no-caps
          color="red-5"
          icon="delete"
          label="Tirar"
          @click="tirarSelecionado"
        />
      </div>
      <div v-if="borrada(selecionado)" class="text-caption text-orange-9 text-center q-mt-xs">
        Esta foto é pequena para este tamanho: vai sair borrada.
      </div>
    </div>
    <div v-else class="text-caption text-grey-7 text-center q-mt-sm">
      <template v-if="livre">
        Toque numa foto para mover e puxe os cantos para mudar o tamanho.
      </template>
      <template v-else>
        Toque numa foto para girar, enquadrar ou tirar. Arraste uma foto sobre outra do mesmo
        tamanho para trocar de lugar.
      </template>
    </div>

    <div v-if="borradas && !selecionado" class="text-caption text-orange-9 text-center q-mt-xs">
      <q-icon name="warning" />
      {{ borradas == 1 ? '1 foto vai sair borrada' : `${borradas} fotos vão sair borradas` }}
      (marcadas com !): a foto é pequena para o tamanho.
    </div>

    <div class="row justify-center q-mt-sm">
      <q-btn
        v-if="!livre"
        flat
        no-caps
        color="primary"
        icon="open_with"
        label="Mover à vontade"
        @click="entrarLivre"
      />
      <q-btn
        v-else
        flat
        no-caps
        color="primary"
        icon="grid_view"
        label="Voltar ao encaixe automático"
        @click="voltarAoEncaixe"
      />
    </div>

    <q-dialog v-model="enquadrando">
      <q-card flat style="width: 600px; max-width: 100vw">
        <q-card-section>
          <div class="text-h6">Enquadrar</div>
        </q-card-section>
        <q-card-section v-if="enquadrando && selecionado" class="q-pt-none">
          <MgMontagemCorte
            v-model:corte="corteEdicao"
            :imagem="selecionado.foto.previa"
            :proporcao="proporcaoDaVaga(selecionado)"
            :altura="Math.round(Math.min(420, $q.screen.height * 0.55))"
          />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn v-close-popup flat label="Cancelar" color="grey-8" tabindex="-1" />
          <q-btn flat label="Pronto" color="primary" @click="confirmarEnquadramento" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </div>
</template>
