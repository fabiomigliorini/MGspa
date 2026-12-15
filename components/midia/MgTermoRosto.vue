<script setup>
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import { abrirPdf } from '@components/abrirPdf'
import { formataTimestamp } from '@components/formatters'
import MgQuadroAssinatura from '@components/MgQuadroAssinatura.vue'

// Termo da LGPD do rosto (TASK-82), com vida própria: recebe só o codpessoa e fala com a API
// (v1/pessoa/{codpessoa}/consentimento). Sem termo, mostra o texto já preenchido e o quadro
// para a pessoa assinar com o dedo na tela de quem cadastra. Com termo, mostra o texto
// assinado, a assinatura, o PDF e o Retirar (as fotos deixam de ser rosto e continuam na
// galeria). Quem pode colher ou retirar a API responde em `pode` (RH ou Financeiro).
// Quem assinou uma versão antiga do termo vê o aviso de que ele mudou e assina a nova: só a
// versão em vigor vale (TASK-320), e as fotos já marcadas voltam a valer com ela.
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codpessoa: { type: [Number, String], required: true },
})
const emit = defineEmits(['update:modelValue', 'assinou', 'retirou'])

const $q = useQuasar()

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const dados = ref(null)
const quadro = ref(null)
const vazio = ref(true)
const salvando = ref(false)

const url = (resto = '') => `v1/pessoa/${props.codpessoa}/consentimento${resto}`

watch(
  () => props.modelValue,
  async (v) => {
    if (!v) return
    dados.value = null
    vazio.value = true
    try {
      dados.value = (await api.get(url())).data
    } catch (e) {
      $q.notify({
        color: 'red-5',
        message: e.response?.data?.message || 'Não consegui abrir o termo.',
      })
      aberto.value = false
    }
  },
)

const ativo = computed(() => dados.value?.ativo || null)

// a primeira linha do texto é o título do termo
const texto = computed(() => {
  const t = ativo.value?.texto || dados.value?.previa?.texto || ''
  const quebra = t.indexOf('\n')
  return quebra < 0
    ? { titulo: t, corpo: '' }
    : { titulo: t.slice(0, quebra), corpo: t.slice(quebra + 1).trim() }
})

const imagemAssinatura = computed(() =>
  ativo.value ? 'data:image/svg+xml;utf8,' + encodeURIComponent(ativo.value.assinatura) : null,
)

const assinadoEm = computed(() => {
  if (!ativo.value) return ''
  const quem = ativo.value.usuariocriacao
  return (
    `Assinado em ${formataTimestamp(ativo.value.criacao)}` +
    (quem ? `, no cadastro feito por ${quem}` : '')
  )
})

const podeAssinar = computed(() => !ativo.value && !!dados.value?.previa && dados.value?.pode)

async function assinar() {
  if (salvando.value || vazio.value) return
  salvando.value = true
  try {
    const ret = await api.post(url(), { assinatura: quadro.value.svg() })
    $q.notify({ color: 'green-5', message: 'Termo assinado.' })
    emit('assinou', ret.data.ativo)
    aberto.value = false
  } catch (e) {
    $q.notify({
      color: 'red-5',
      message: e.response?.data?.message || 'Não consegui salvar o termo.',
    })
  } finally {
    salvando.value = false
  }
}

function pdf() {
  abrirPdf(api, url(`/${ativo.value.codpessoaconsentimento}/pdf`), {}, { title: 'Termo do rosto' })
}

function confirmarRetirar() {
  const cod = ativo.value.codpessoaconsentimento
  $q.dialog({
    title: 'Retirar o consentimento',
    message:
      'As fotos deixam de ser rosto e a assinatura do rosto é apagada. As fotos continuam na galeria.',
    cancel: true,
  }).onOk(async () => {
    salvando.value = true
    try {
      await api.post(url(`/${cod}/retirada`))
      $q.notify({ color: 'green-5', message: 'Consentimento retirado.' })
      emit('retirou')
      aberto.value = false
    } catch (e) {
      $q.notify({
        color: 'red-5',
        message: e.response?.data?.message || 'Não consegui retirar o consentimento.',
      })
    } finally {
      salvando.value = false
    }
  })
}
</script>

<template>
  <q-dialog v-model="aberto" :maximized="$q.screen.lt.sm">
    <q-card
      flat
      class="column no-wrap"
      :style="$q.screen.lt.sm ? '' : 'width: 600px; max-width: 90vw; max-height: 90vh'"
    >
      <q-item-label header class="text-h6 row items-center no-wrap">
        Termo do rosto
        <q-space />
        <template v-if="ativo">
          <q-btn flat dense round size="sm" color="grey-7" icon="picture_as_pdf" @click="pdf">
            <q-tooltip>PDF do termo</q-tooltip>
          </q-btn>
          <q-btn
            v-if="dados.pode"
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="block"
            :disable="salvando"
            @click="confirmarRetirar"
          >
            <q-tooltip>Retirar o consentimento</q-tooltip>
          </q-btn>
        </template>
      </q-item-label>
      <q-separator inset />

      <div v-if="!dados" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>

      <div v-else class="col scroll">
        <q-card-section v-if="dados.motivo" class="text-grey-7">
          {{ dados.motivo }}
        </q-card-section>

        <q-card-section v-if="!ativo && dados.anterior" class="bg-orange-1 q-ma-md rounded-borders">
          A pessoa assinou a versão {{ dados.anterior.versao }} do termo em
          {{ formataTimestamp(dados.anterior.criacao) }}. O termo mudou: até assinar esta versão, o
          rosto não confirma a identidade dela, nem no ponto.
        </q-card-section>

        <q-card-section>
          <div class="text-subtitle1 q-mb-sm">{{ texto.titulo }}</div>
          <div style="white-space: pre-line">{{ texto.corpo }}</div>
        </q-card-section>

        <q-card-section v-if="ativo">
          <img :src="imagemAssinatura" class="full-width rounded-borders bg-grey-1" />
          <div class="text-caption text-grey-7">{{ assinadoEm }}</div>
        </q-card-section>

        <q-card-section v-else-if="podeAssinar">
          <MgQuadroAssinatura ref="quadro" v-model:vazio="vazio" />
        </q-card-section>

        <q-card-section v-else-if="dados.previa" class="text-caption text-grey-7">
          Ainda não assinado. Só o RH ou o Financeiro colhem a assinatura.
        </q-card-section>
      </div>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn
          flat
          :label="podeAssinar ? 'Cancelar' : 'Fechar'"
          color="grey-8"
          v-close-popup
          tabindex="-1"
        />
        <q-btn
          v-if="podeAssinar"
          flat
          label="Assinar"
          :disable="vazio || salvando"
          :loading="salvando"
          @click="assinar"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
