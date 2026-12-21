<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import Sortable from 'sortablejs'
import { formataBytes, formataData } from '@components/formatters'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgUpload from '@components/midia/MgUpload.vue'
import MgCamera from '@components/midia/MgCamera.vue'
import { temCamera } from '@components/midia/camera'

// Galeria de fotos (TASK-82): o card com a grade de arrastar, a janela da foto (principal,
// girar ou cortar, excluir) e o editor para a foto nova. O Adicionar foto abre a câmera, com o
// Carregar foto para escolher um arquivo; sem câmera no aparelho, vai direto para o arquivo. No
// celular e no tablet, abre direto a câmera do próprio aparelho, que tira a foto inteira, de pé e
// com foco e flash (a embutida tira um quadro do vídeo deitado); a foto vai para o editor.
// Base da midia: não sabe de API nem de permissão. O componente do contexto (MgGaleriaPessoa)
// passa as fotos, o `podeEditar` e as funções que falam com a API; cada uma devolve uma Promise,
// e a galeria só fecha o editor ou a janela quando ela resolve (no erro, quem chamou avisa e a
// galeria fica como estava).
// Cada foto: { id, url: { thumb, card, detalhe, full }, principal, largura, altura, bytes, criacao,
// trava }. `trava` é o motivo de a foto não poder ser girada, cortada nem excluída: com ele, os
// botões ficam desabilitados e o motivo vai no tooltip.
// Slots, com { imagem }: `marca` (ícone no canto da miniatura, ao lado da estrela) e `acoes` (na
// janela da foto, ao lado da estrela, como o rosto; recebe também `podeEditar`). E `cabecalho`
// (botão a mais no título do card, antes do +).
// `retrato`: as fotos são 3:4 (pessoa física): a grade mostra em 3:4 e o editor corta só em 3:4.
// O app que usa precisa do `sortablejs` e do `cropperjs` no package.json e do alias no
// quasar.config.js.
const props = defineProps({
  imagens: { type: Array, default: () => [] },
  titulo: { type: String, default: 'Fotos' },
  podeEditar: { type: Boolean, default: false },
  retrato: { type: Boolean, default: false },
  carregando: { type: Boolean, default: false },
  incluir: { type: Function, default: null },
  substituir: { type: Function, default: null },
  principal: { type: Function, default: null },
  ordenar: { type: Function, default: null },
  excluir: { type: Function, default: null },
})

const $q = useQuasar()

// ===== Lista (na ordem da tela; o arrastar muda aqui antes de a API responder) =====
const lista = ref([])
watch(
  () => props.imagens,
  (imagens) => {
    lista.value = [...imagens]
  },
  { immediate: true },
)

const salvando = ref(false)

async function executar(fn) {
  salvando.value = true
  try {
    await fn()
    return true
  } catch {
    return false
  } finally {
    salvando.value = false
  }
}

// ===== Arrastar (SortableJS; no toque, segurar um instante antes de arrastar) =====
const grade = ref(null)
let sortable = null
let arrastando = false

function ligarArrastar() {
  sortable?.destroy()
  sortable = null
  if (!grade.value || !props.podeEditar || !props.ordenar) return
  sortable = Sortable.create(grade.value, {
    animation: 150,
    delay: 200,
    delayOnTouchOnly: true,
    onStart: () => {
      arrastando = true
    },
    onEnd: soltar,
  })
}

async function soltar(evt) {
  setTimeout(() => {
    arrastando = false
  })
  const { oldIndex, newIndex, item, from } = evt
  if (oldIndex === newIndex) return
  // desfaz o movimento no DOM: quem reordena é o Vue, pela lista
  from.removeChild(item)
  from.insertBefore(item, from.children[oldIndex] ?? null)
  const nova = [...lista.value]
  const [movida] = nova.splice(oldIndex, 1)
  nova.splice(newIndex, 0, movida)
  lista.value = nova
  const ok = await executar(() => props.ordenar(nova.map((i) => i.id)))
  // no erro, volta a ordem que a API tem
  if (!ok) lista.value = [...props.imagens]
}

watch(
  () => [grade.value, props.podeEditar, lista.value.length > 1],
  () => nextTick(ligarArrastar),
)

onBeforeUnmount(() => {
  sortable?.destroy()
})

// ===== Janela da foto (pela posição: a foto girada ou cortada volta no mesmo lugar) =====
const indice = ref(null)
const aberta = computed(() => (indice.value === null ? null : lista.value[indice.value] || null))

function abrir(i) {
  if (arrastando) return
  indice.value = i
}

function fecharJanela(aberto) {
  if (!aberto) indice.value = null
}

function abrirPrincipal() {
  const i = lista.value.findIndex((img) => img.principal)
  if (i >= 0) return abrir(i)
  if (lista.value.length) return abrir(0)
  if (props.podeEditar && props.incluir) adicionar()
}

const info = computed(() => {
  const img = aberta.value
  if (!img) return ''
  const partes = []
  if (img.largura && img.altura) partes.push(`${img.largura} × ${img.altura} px`)
  if (img.bytes) partes.push(formataBytes(img.bytes))
  if (img.criacao) partes.push(`incluída em ${formataData(img.criacao)}`)
  return partes.join(' · ')
})

async function marcarPrincipal() {
  if (!aberta.value || aberta.value.principal) return
  const img = aberta.value
  await executar(() => props.principal(img))
}

function confirmarExcluir() {
  const img = aberta.value
  if (!img) return
  $q.dialog({
    title: 'Excluir foto',
    message: 'A foto vai para a lixeira. Para recuperar, peça ao administrador.',
    cancel: true,
  }).onOk(async () => {
    if (await executar(() => props.excluir(img))) indice.value = null
  })
}

// ===== Foto nova: câmera ou arquivo =====
const inputArquivo = ref(null)
const inputCameraNativa = ref(null)
const camera = ref(false)
// sabido antes do clique: a escolha de arquivo só abre dentro do clique, sem esperar nada
const aparelhoTemCamera = ref(false)

onMounted(async () => {
  aparelhoTemCamera.value = await temCamera()
})

function adicionar() {
  if ($q.platform.is.mobile) inputCameraNativa.value?.click()
  else if (aparelhoTemCamera.value) camera.value = true
  else escolherArquivo()
}

function escolherArquivo() {
  inputArquivo.value?.click()
}

function carregarDaCamera() {
  camera.value = false
  escolherArquivo()
}

function fotoDaCamera(blob) {
  camera.value = false
  abrirEditor(blob, 'Nova foto', null)
}

function arquivoEscolhido(evt) {
  const arquivo = evt.target.files?.[0]
  // limpa para poder escolher o mesmo arquivo de novo
  evt.target.value = ''
  if (arquivo) abrirEditor(arquivo, 'Nova foto', null)
}

// ===== Editor (foto nova ou girar/cortar a salva) =====
const editor = ref(false)
const arquivoEditor = ref(null)
const tituloEditor = ref('')
const buscandoFull = ref(false)
let substituindo = null

function abrirEditor(arquivo, titulo, imagem) {
  substituindo = imagem
  arquivoEditor.value = arquivo
  tituloEditor.value = titulo
  editor.value = true
}

async function girarOuCortar() {
  const img = aberta.value
  if (!img) return
  buscandoFull.value = true
  let full = null
  try {
    const ret = await fetch(img.url.full)
    if (ret.ok) full = await ret.blob()
  } catch {
    full = null
  } finally {
    buscandoFull.value = false
  }
  if (!full) {
    $q.notify({ color: 'red-5', message: 'Não consegui abrir a foto para editar.' })
    return
  }
  abrirEditor(full, 'Girar ou cortar', img)
}

async function salvarEditor(blob) {
  const img = substituindo
  const ok = await executar(() => (img ? props.substituir(img, blob) : props.incluir(blob)))
  if (ok) editor.value = false
}

defineExpose({ abrirPrincipal, adicionar })
</script>

<template>
  <q-card bordered flat>
    <q-item-label header class="row items-center no-wrap">
      {{ titulo }}
      <q-badge v-if="lista.length" rounded color="grey-6" :label="lista.length" class="q-ml-xs" />
      <q-space />
      <slot name="cabecalho" />
      <q-btn
        v-if="podeEditar && incluir"
        flat
        dense
        round
        size="sm"
        color="primary"
        icon="add_a_photo"
        :disable="salvando"
        @click="adicionar"
      >
        <q-tooltip>Adicionar foto</q-tooltip>
      </q-btn>
    </q-item-label>

    <q-card-section class="q-pt-none">
      <div v-if="carregando && !lista.length" class="row justify-center q-py-md">
        <q-spinner color="grey-6" size="md" />
      </div>
      <MgEmptyState v-else-if="!lista.length" plain icon="photo_library">
        Nenhuma foto.
      </MgEmptyState>
      <template v-else>
        <div ref="grade" class="row q-col-gutter-sm">
          <div v-for="(img, i) in lista" :key="img.id" class="col-4 col-sm-2">
            <q-img
              :src="img.url.card"
              :ratio="retrato ? 3 / 4 : 1"
              class="rounded-borders cursor-pointer bg-grey-3"
              @click="abrir(i)"
            >
              <div class="absolute-top-left bg-transparent q-pa-xs row q-gutter-xs">
                <q-avatar
                  v-if="img.principal"
                  size="22px"
                  color="white"
                  text-color="amber-8"
                  icon="star"
                />
                <slot name="marca" :imagem="img" />
              </div>
            </q-img>
          </div>
        </div>
        <div
          v-if="podeEditar && ordenar && lista.length > 1"
          class="text-caption text-grey-7 q-mt-sm"
        >
          Arraste para mudar a ordem.
        </div>
      </template>
    </q-card-section>

    <input
      ref="inputArquivo"
      type="file"
      accept="image/jpeg,image/png,image/webp"
      class="hidden"
      @change="arquivoEscolhido"
    />
    <!-- no celular: a câmera do aparelho, a de trás -->
    <input
      ref="inputCameraNativa"
      type="file"
      accept="image/*"
      capture="environment"
      class="hidden"
      @change="arquivoEscolhido"
    />
  </q-card>

  <!-- Janela da foto -->
  <q-dialog :model-value="indice !== null" @update:model-value="fecharJanela">
    <q-card v-if="aberta" flat style="width: 600px; max-width: 90vw">
      <q-item-label header class="text-h6 row items-center no-wrap">
        Foto {{ indice + 1 }} de {{ lista.length }}
        <q-space />
        <template v-if="podeEditar">
          <q-btn
            v-if="principal"
            flat
            dense
            round
            size="sm"
            :color="aberta.principal ? 'amber-8' : 'grey-7'"
            :icon="aberta.principal ? 'star' : 'star_outline'"
            :disable="salvando"
            @click="marcarPrincipal"
          >
            <q-tooltip>{{
              aberta.principal ? 'É a principal' : 'Marcar como principal'
            }}</q-tooltip>
          </q-btn>
        </template>
        <q-icon v-else-if="aberta.principal" name="star" color="amber-8" size="sm">
          <q-tooltip>É a principal</q-tooltip>
        </q-icon>
        <slot name="acoes" :imagem="aberta" :pode-editar="podeEditar" />
        <template v-if="podeEditar">
          <!-- o span leva o tooltip: o botão desabilitado não recebe o mouse -->
          <span v-if="substituir">
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="crop_rotate"
              :loading="buscandoFull"
              :disable="salvando || !!aberta.trava"
              @click="girarOuCortar"
            />
            <q-tooltip>{{ aberta.trava || 'Girar ou cortar' }}</q-tooltip>
          </span>
          <span v-if="excluir">
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="delete"
              :disable="salvando || !!aberta.trava"
              @click="confirmarExcluir"
            />
            <q-tooltip>{{ aberta.trava || 'Excluir' }}</q-tooltip>
          </span>
        </template>
      </q-item-label>
      <q-separator inset />
      <q-card-section>
        <q-img
          :src="aberta.url.detalhe"
          fit="contain"
          class="rounded-borders bg-grey-3"
          height="min(60vh, 600px)"
        />
        <div class="text-caption text-grey-7 q-mt-sm">{{ info }}</div>
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <MgCamera v-model="camera" @foto="fotoDaCamera" @carregar="carregarDaCamera" />

  <MgUpload
    v-model="editor"
    :arquivo="arquivoEditor"
    :titulo="tituloEditor"
    :salvando="salvando"
    :proporcoes="retrato ? ['retrato'] : undefined"
    @salvar="salvarEditor"
  />
</template>
