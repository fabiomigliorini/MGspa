<script setup>
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgInput from '@components/MgInput.vue'
import { documentoStore } from 'src/stores/documento'
import { goBack } from '@components/goBack'

// Modelo de documento (TASK-337, MVP): o nome, como a pessoa assina e o texto. O botão Campo
// põe no texto um campo do cadastro (da pessoa, da filial ou a data), que a emissão preenche.
// O mesmo formulário cria e altera.

const route = useRoute()
const router = useRouter()
const sDocumento = documentoStore()
const { campos, salvando } = storeToRefs(sDocumento)

const coddocumentomodelo = computed(() =>
  route.params.coddocumentomodelo ? Number(route.params.coddocumentomodelo) : null,
)
const editando = computed(() => !!coddocumentomodelo.value)

const form = ref({ documentomodelo: null, papel: false, texto: '' })

const COMO_ASSINA = [
  { value: false, label: 'No celular, com desenho e selfie' },
  { value: true, label: 'À mão, no papel' },
]
const carregando = ref(false)
const editorRef = ref(null)
const campoRef = ref(null)

const rotaVoltar = computed(() =>
  editando.value
    ? { name: 'documentoModelo', params: { coddocumentomodelo: coddocumentomodelo.value } }
    : { name: 'documentoModeloLista' },
)

const TOOLBAR = [
  ['bold', 'italic', 'underline'],
  ['left', 'center', 'right', 'justify'],
  ['unordered', 'ordered'],
  ['undo', 'redo'],
  ['campo'],
]

// onde estava o cursor quando a lista de campos abriu: o cursor que o q-editor guarda se perde
// no clique da lista, e o campo ia para o fim do texto
let cursor = null
const guardarCursor = () => {
  const sel = document.getSelection()
  const conteudo = editorRef.value?.getContentEl()
  cursor =
    sel?.rangeCount && conteudo?.contains(sel.anchorNode) ? sel.getRangeAt(0).cloneRange() : null
}

// o campo entra como uma marca que não se edita por dentro: a emissão troca pelo valor. Entra
// pelo Range, no lugar do cursor: o insertHTML do navegador joga a marca para fora da linha
// quando o cursor está no fim dela
const inserirCampo = (fonte, c) => {
  campoRef.value?.hide()
  const conteudo = editorRef.value.getContentEl()
  conteudo.focus()
  let lugar = cursor
  if (!lugar || !conteudo.contains(lugar.startContainer)) {
    lugar = document.createRange()
    lugar.selectNodeContents(conteudo)
    lugar.collapse(false)
  }
  lugar.deleteContents()
  const marca = document.createElement('span')
  marca.dataset.campo = c.campo
  marca.className = 'bg-blue-1 text-primary'
  marca.contentEditable = 'false'
  marca.textContent = '{' + fonte + ': ' + c.rotulo + '}'
  lugar.insertNode(marca)
  // o cursor logo depois da marca, para continuar digitando (a pontuação cola no campo)
  const depois = document.createRange()
  depois.setStartAfter(marca)
  depois.collapse(true)
  const sel = document.getSelection()
  sel.removeAllRanges()
  sel.addRange(depois)
  cursor = depois.cloneRange()
  conteudo.dispatchEvent(new Event('input', { bubbles: true }))
}

// alterando, volta para o modelo; novo, ele fica no lugar do formulário
const salvar = async () => {
  const modelo = await sDocumento.salvarModelo(coddocumentomodelo.value, form.value)
  if (!modelo) return
  const detalhe = {
    name: 'documentoModelo',
    params: { coddocumentomodelo: modelo.coddocumentomodelo },
  }
  if (editando.value) goBack(router, detalhe)
  else router.replace(detalhe)
}

onMounted(async () => {
  sDocumento.carregarCampos()
  if (!editando.value) return
  carregando.value = true
  try {
    await sDocumento.carregarModelo(coddocumentomodelo.value)
    const m = sDocumento.modelo
    if (m) form.value = { documentomodelo: m.documentomodelo, papel: m.papel, texto: m.texto || '' }
  } finally {
    carregando.value = false
  }
})
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Modelos de documento</span>
    </template>

    <template #botaoVoltar>
      <MgBotaoVoltar :para="rotaVoltar" />
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 700px; margin: 0 auto">
          <q-inner-loading :showing="carregando" />

          <q-form v-if="!carregando" @submit.prevent="salvar()">
            <div class="text-h5 q-mb-md">{{ editando ? 'Editar o modelo' : 'Novo modelo' }}</div>

            <q-card flat bordered class="q-mb-md">
              <q-item-label header>Modelo</q-item-label>
              <q-card-section class="q-pt-none">
                <div class="row q-col-gutter-md">
                  <div class="col-12">
                    <MgInput
                      v-model="form.documentomodelo"
                      label="Nome"
                      maxlength="100"
                      autofocus
                      :rules="[(v) => !!(v && v.trim()) || 'Informe o nome']"
                    />
                  </div>
                  <div class="col-12">
                    <div class="text-caption text-grey-7">Como a pessoa assina</div>
                    <q-option-group v-model="form.papel" :options="COMO_ASSINA" />
                    <div class="text-caption text-grey-7 q-mt-xs">
                      À mão: o RH imprime, a pessoa assina no papel e o RH anexa o papel
                      digitalizado. Só a pessoa assina; a empresa não lacra com o A1.
                    </div>
                  </div>
                </div>
              </q-card-section>
            </q-card>

            <q-card flat bordered class="q-mb-md">
              <q-item-label header>Texto</q-item-label>
              <q-card-section class="q-pt-none">
                <q-editor
                  ref="editorRef"
                  v-model="form.texto"
                  :toolbar="TOOLBAR"
                  min-height="20rem"
                >
                  <template #campo>
                    <q-btn-dropdown
                      ref="campoRef"
                      no-refocus
                      @before-show="guardarCursor"
                      dense
                      no-caps
                      unelevated
                      no-wrap
                      size="sm"
                      color="white"
                      text-color="primary"
                      icon="data_object"
                      label="Campo"
                    >
                      <q-list>
                        <template v-for="g in campos" :key="g.fonte">
                          <q-item-label header>{{ g.fonte }}</q-item-label>
                          <q-item
                            v-for="c in g.campos"
                            :key="c.campo"
                            clickable
                            @click="inserirCampo(g.fonte, c)"
                          >
                            <q-item-section>{{ c.rotulo }}</q-item-section>
                          </q-item>
                        </template>
                      </q-list>
                    </q-btn-dropdown>
                  </template>
                </q-editor>
                <div class="text-caption text-grey-7 q-mt-sm">
                  Em azul, os campos que a emissão preenche com o cadastro.
                </div>
              </q-card-section>
            </q-card>

            <div class="q-py-xl" />

            <q-page-sticky position="bottom-right" :offset="[18, 18]">
              <q-btn fab icon="save" color="primary" type="submit" :loading="salvando">
                <q-tooltip anchor="center left" self="center right">Salvar</q-tooltip>
              </q-btn>
            </q-page-sticky>
          </q-form>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
