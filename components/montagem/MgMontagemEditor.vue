<script setup>
// Editor de uma folha da montagem de fotos (TASK-324), em tela cheia: a folha ocupa o espaço que
// sobra, as ações dela ficam no alto e as da foto tocada embaixo, sem rolar. No encaixe nas vagas,
// o cliente arrasta uma foto sobre a outra para trocar de lugar (ou para uma vaga vazia), toca na
// vaga vazia para pôr uma foto, e com a foto tocada troca o tamanho, gira, enquadra, deixa inteira
// ou preenchendo, põe mais uma cópia ou tira. A folha troca de layout, sai ou passa para o modo
// livre ("Mover à vontade"): mover e mudar o tamanho de cada foto (sempre na proporção dela, sem
// distorcer). O que se escolhe fora da folha (o tamanho, o layout, a foto da vaga), o modo livre,
// o Tirar folha, o Cancelar e o Confirmar vão para quem usa, pelos eventos.
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useQuasar } from 'quasar'
import Konva from 'konva'
import MgMontagemCorte from './MgMontagemCorte.vue'
import {
  MARGEM,
  DPI_MINIMO,
  alternarInteira,
  desenho,
  dpi,
  girar,
  mover,
  podeTrocar,
  proporcaoDaVaga,
  tirar,
  trocar,
} from './encaixe'

const props = defineProps({
  // { tamanho, largura, altura } em mm
  folha: { type: Object, required: true },
  // a folha que está aberta, nas paginas
  indice: { type: Number, required: true },
})
const paginas = defineModel('paginas', { type: Array, required: true })
const selecionado = defineModel('selecionado', { type: Object, default: null })
// a foto que foi para outra folha: quem usa avisa, e o próximo toque aqui apaga
const aviso = defineModel('aviso', { type: String, default: '' })
const emit = defineEmits([
  'tamanho',
  'copia',
  'layout',
  'vaga',
  'soltar',
  'reencaixar',
  'tirarFolha',
  'cancelar',
  'confirmar',
])

const $q = useQuasar()

const pagina = computed(() => paginas.value[props.indice] || null)
const livre = computed(() => !!pagina.value?.livre)
const borradas = computed(() => (pagina.value?.itens || []).filter(borrada).length)

const borrada = (item) => dpi(item) < DPI_MINIMO

// ---- o palco: a folha inteira cabendo no espaço que sobra, em mm com a escala do palco ----
const caixa = ref(null)
const palco = ref(null)
let stage = null
let layer = null
let escala = 1
let observador = null

const medir = () => {
  // a caixa cresce até onde começam os botões; a folha cabe inteira dentro dela
  const largura = Math.max(100, caixa.value.clientWidth - 16)
  const altura = Math.max(100, caixa.value.clientHeight - 16)
  const { largura: fl, altura: fa } = props.folha
  const w = Math.min(largura, (altura * fl) / fa)
  escala = w / fl
  return { width: w, height: fa * escala }
}

const limitarNaFolha = (item) => (pos) => ({
  x: Math.min((props.folha.largura - item.w) * escala, Math.max(0, pos.x)),
  y: Math.min((props.folha.altura - item.h) * escala, Math.max(0, pos.y)),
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
  const { largura, altura } = props.folha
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
  // a vaga vazia: tocar põe uma foto nela
  for (const v of pagina.value.vazias) {
    const vaga = new Konva.Group({ x: v.x, y: v.y })
    vaga.add(
      new Konva.Rect({
        width: v.w,
        height: v.h,
        fill: '#fafafa',
        stroke: '#bdbdbd',
        strokeWidth: 0.5,
        dash: [3, 2],
      }),
    )
    const lado = Math.min(14, v.w / 3, v.h / 3)
    vaga.add(
      new Konva.Text({
        x: (v.w - lado) / 2,
        y: (v.h - lado) / 2,
        width: lado,
        height: lado,
        text: '+',
        fontSize: lado,
        fill: '#9e9e9e',
        align: 'center',
        verticalAlign: 'middle',
        listening: false,
      }),
    )
    vaga.on('click tap', () => {
      selecionado.value = null
      emit('vaga', v)
    })
    layer.add(vaga)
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
    item.x = Math.min(props.folha.largura - item.w, Math.max(0, cx - item.w / 2))
    item.y = Math.min(props.folha.altura - item.h, Math.max(0, cy - item.h / 2))
    item.rot = item.rot ? 0 : 90
  } else {
    girar(item)
  }
}

// a folha que fica sem foto nenhuma sai no Confirmar (menos a única folha da montagem)
const tirarSelecionado = () => {
  tirar(pagina.value, selecionado.value, livre.value)
  selecionado.value = null
}

const inteiraSelecionado = () => alternarInteira(selecionado.value)

// ---- as perguntas por cima da folha: o voltar do celular fecha a que estiver aberta ----
let pergunta = null
const perguntar = (opcoes, aoConfirmar) => {
  pergunta = $q
    .dialog({ ...opcoes, cancel: true })
    .onOk(aoConfirmar)
    .onDismiss(() => {
      pergunta = null
    })
}

// ---- as ações da folha ----
const confirmarTirarFolha = () => {
  if (!pagina.value.itens.length) {
    emit('tirarFolha')
    return
  }
  const n = pagina.value.itens.length
  perguntar(
    {
      title: 'Tirar esta folha?',
      message: `${n == 1 ? 'A foto dela sai' : `As ${n} fotos dela saem`} da montagem.`,
    },
    () => emit('tirarFolha'),
  )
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
const entrarLivre = () => emit('soltar')
const voltarAoEncaixe = () => {
  perguntar(
    {
      title: 'Voltar ao encaixe automático?',
      message:
        'As fotos desta folha voltam para as vagas e o que foi mudado no modo livre se perde.',
    },
    () => emit('reencaixar'),
  )
}

// o voltar do celular, para quem usa: fecha o Enquadrar ou a pergunta aberta por cima da folha e
// diz se fechou alguma
const fecharJanela = () => {
  if (enquadrando.value) {
    enquadrando.value = false
    return true
  }
  if (pergunta) {
    pergunta.hide()
    return true
  }
  return false
}
defineExpose({ fecharJanela })

watch(() => [pagina.value, selecionado.value], desenhar, { deep: true })

onMounted(() => {
  montarPalco()
  observador = new ResizeObserver(() => {
    if (!stage) return
    const { width, height } = medir()
    if (width !== stage.width() || height !== stage.height()) montarPalco()
  })
  observador.observe(caixa.value)
})

onBeforeUnmount(() => {
  observador?.disconnect()
  stage?.destroy()
})
</script>

<template>
  <div class="column no-wrap">
    <!-- a folha: o título e as ações dela, sempre à vista, com o nome embaixo como as da foto -->
    <div class="col-auto row items-center no-wrap q-pr-sm">
      <q-item-label header class="text-h6 col ellipsis">
        Folha {{ indice + 1 }} de {{ paginas.length }}
      </q-item-label>
      <q-btn
        v-if="!livre"
        flat
        no-caps
        stack
        size="12px"
        padding="xs"
        color="primary"
        icon="dashboard"
        label="Layout"
        @click="emit('layout')"
      >
        <q-tooltip>Layout desta folha</q-tooltip>
      </q-btn>
      <q-btn
        v-if="!livre"
        flat
        no-caps
        stack
        size="12px"
        padding="xs"
        color="primary"
        icon="open_with"
        label="Mover"
        @click="entrarLivre"
      >
        <q-tooltip>Mover à vontade</q-tooltip>
      </q-btn>
      <q-btn
        v-else
        flat
        no-caps
        stack
        size="12px"
        padding="xs"
        color="primary"
        icon="grid_view"
        label="Encaixar"
        @click="voltarAoEncaixe"
      >
        <q-tooltip>Voltar ao encaixe</q-tooltip>
      </q-btn>
      <q-btn
        v-if="paginas.length > 1"
        flat
        no-caps
        stack
        size="12px"
        padding="xs"
        color="red-5"
        icon="delete"
        label="Tirar folha"
        @click="confirmarTirarFolha"
      />
    </div>
    <q-separator inset class="col-auto" />

    <!-- a folha: cresce até os botões; tocar ou arrastar apaga o aviso, e tocar no cinza em volta
         solta a foto, como no branco da folha -->
    <div
      ref="caixa"
      class="col row flex-center bg-grey-4 q-pa-sm overflow-hidden"
      style="min-height: 0"
      @pointerdown.capture="aviso = ''"
      @click.self="selecionado = null"
    >
      <div ref="palco" style="touch-action: none" />
    </div>

    <!-- no computador, os botões juntos no meio, na largura do celular -->
    <div
      class="col-auto q-px-sm q-pt-sm self-center"
      style="width: 100%; max-width: 600px"
      @pointerdown.capture="aviso = ''"
    >
      <!-- o aviso e as fotos borradas -->
      <div class="column flex-center text-center" style="min-height: 24px">
        <div v-if="aviso" class="text-body2 text-primary">
          <q-icon name="info" />
          {{ aviso }}
        </div>
        <div v-else-if="selecionado && borrada(selecionado)" class="text-caption text-orange-9">
          Esta foto é pequena para este tamanho: vai sair borrada.
        </div>
        <div v-else-if="!selecionado && borradas" class="text-caption text-orange-9">
          <q-icon name="warning" />
          {{ borradas == 1 ? '1 foto vai sair borrada' : `${borradas} fotos vão sair borradas` }}
          (marcadas com !): a foto é pequena para o tamanho.
        </div>
      </div>

      <!-- a foto tocada, ou como mexer: a mesma altura, para a folha não mudar de tamanho -->
      <div class="column justify-center" style="min-height: 60px">
        <div v-if="selecionado" class="row justify-around">
          <q-btn
            v-if="!livre"
            flat
            no-caps
            stack
            size="12px"
            padding="xs"
            color="primary"
            icon="photo_size_select_large"
            label="Tamanho"
            @click="emit('tamanho', selecionado)"
          />
          <q-btn
            flat
            no-caps
            stack
            size="12px"
            padding="xs"
            color="primary"
            icon="rotate_90_degrees_cw"
            label="Girar"
            @click="girarSelecionado"
          />
          <q-btn
            v-if="!selecionado.conter"
            flat
            no-caps
            stack
            size="12px"
            padding="xs"
            color="primary"
            icon="crop"
            label="Enquadrar"
            @click="enquadrar"
          />
          <q-btn
            v-if="!livre"
            flat
            no-caps
            stack
            size="12px"
            padding="xs"
            color="primary"
            :icon="selecionado.conter ? 'fit_screen' : 'zoom_out_map'"
            :label="selecionado.conter ? 'Preencher' : 'Inteira'"
            @click="inteiraSelecionado"
          />
          <q-btn
            v-if="!livre"
            flat
            no-caps
            stack
            size="12px"
            padding="xs"
            color="primary"
            icon="library_add"
            label="Cópia"
            @click="emit('copia', selecionado)"
          >
            <q-tooltip>Mais uma cópia</q-tooltip>
          </q-btn>
          <q-btn
            flat
            no-caps
            stack
            size="12px"
            padding="xs"
            color="red-5"
            icon="delete"
            label="Tirar"
            @click="tirarSelecionado"
          />
        </div>
        <div v-else class="text-caption text-grey-7 text-center">
          <template v-if="livre">
            Toque numa foto para mover e puxe os cantos para mudar o tamanho.
          </template>
          <template v-else>
            Toque numa foto para mexer nela. Arraste uma sobre a outra para trocar de lugar; toque
            no + da vaga vazia para pôr uma foto.
          </template>
        </div>
      </div>

      <!-- como o Voltar e o Continuar das etapas -->
      <div class="row items-center no-wrap q-py-sm">
        <q-btn
          flat
          no-caps
          color="grey-7"
          label="Cancelar"
          tabindex="-1"
          @click="emit('cancelar')"
        />
        <q-btn
          unelevated
          color="primary"
          size="lg"
          label="Confirmar"
          class="col q-ml-sm"
          @click="emit('confirmar')"
        />
      </div>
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
