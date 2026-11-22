<script setup>
import { ref } from 'vue'
import { negocioStore } from 'stores/negocio'
import MgSlim from '@components/MgSlim.vue'
import MgAnexoImagem from './MgAnexoImagem.vue'
import { api } from 'src/services/api'
import { abrirPdf } from '@components/abrirPdf'
import { Dialog, Notify } from 'quasar'

const sNegocio = negocioStore()

const arquivosPdf = ref([])
const dialogConfissao = ref(false)
const dialogImagem = ref(false)
const dialogPdf = ref(false)

const abrirAnexoPdf = async (anexo) => {
  await abrirPdf(
    api,
    `/v1/negocio/${sNegocio.negocio.codnegocio}/anexo/pdf/${anexo}`,
    {},
    { title: 'PDF', size: 'a4' },
  )
}

const anexarImagem = async (pasta, ratio, base64) => {
  if (await sNegocio.uploadAnexo(pasta, ratio, base64)) {
    dialogConfissao.value = false
    dialogImagem.value = false
  }
}

const excluirAnexo = (pasta, anexo) => {
  Dialog.create({
    title: 'Excluir',
    message: 'Tem certeza que você deseja excluir esse anexo?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(() => {
    sNegocio.deleteAnexo(pasta, anexo)
  })
}

const getBase64 = (file) => {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.readAsDataURL(file)
    reader.onload = () => resolve(reader.result)
    reader.onerror = (error) => reject(error)
  })
}

const anexarPdf = async () => {
  if (arquivosPdf.value.length <= 0) {
    return
  }
  dialogPdf.value = false
  arquivosPdf.value.forEach(async (arquivo) => {
    const base64 = await getBase64(arquivo)
    await sNegocio.uploadAnexo('pdf', '', base64)
  })
  arquivosPdf.value = []
}

const onRejected = (rejectedEntries) => {
  Notify.create({
    type: 'negative',
    message: `${rejectedEntries.length} file(s) did not pass validation constraints`,
  })
}

const ratioOptions = ref([
  { value: '1:2', label: 'Confissão Impressora Térmica' },
  { value: 'free', label: 'Livre' },
])

const confissaoRatio = ref('1:2')

const anexar = (pasta) => {
  if (pasta == 'confissao') dialogConfissao.value = true
  if (pasta == 'imagem') dialogImagem.value = true
  if (pasta == 'pdf') dialogPdf.value = true
}

defineExpose({ anexar })
</script>
<template>
  <!-- dialogs de anexar: abertos pelo botao de clipe no cabecalho (IndexPage) -->
  <q-dialog v-model="dialogConfissao">
    <q-card>
      <q-item-label header class="text-h6">Anexar Foto da Confissão de Dívida</q-item-label>
      <q-separator inset />
      <q-card-section>
        <q-select
          outlined
          class="q-mb-md"
          :options="ratioOptions"
          v-model="confissaoRatio"
          label="Tamanho"
          map-options
          emit-value
        />
        <mg-slim
          :ratio="confissaoRatio"
          @imagem="(b64) => anexarImagem('confissao', confissaoRatio, b64)"
        />
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <q-dialog v-model="dialogImagem">
    <q-card>
      <q-item-label header class="text-h6">Anexar Imagem</q-item-label>
      <q-separator inset />
      <q-card-section>
        <mg-slim ratio="free" @imagem="(b64) => anexarImagem('imagem', 'free', b64)" />
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <q-dialog v-model="dialogPdf">
    <q-card>
      <q-item-label header class="text-h6">Anexar PDF</q-item-label>
      <q-separator inset />
      <q-card-section>
        <q-file
          style="min-width: 250px"
          v-model="arquivosPdf"
          outlined
          label="Selecione os arquivos PDF"
          multiple
          use-chips
          accept=".pdf"
          max-file-size="1024000"
          @rejected="onRejected"
          @update:model-value="anexarPdf"
          counter
        />
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <!-- ASSINATURA CONFISSAO DE DIVIDA -->
  <MgAnexoImagem
    v-for="anexo in sNegocio.negocio.anexos?.confissao"
    :key="anexo"
    pasta="confissao"
    :anexo="anexo"
    icon="mdi-file-sign"
    label="Anexo"
    caption="Assinatura"
    @excluir="excluirAnexo('confissao', anexo)"
  />

  <!-- OUTRAS IMAGENS -->
  <MgAnexoImagem
    v-for="anexo in sNegocio.negocio.anexos?.imagem"
    :key="anexo"
    pasta="imagem"
    :anexo="anexo"
    icon="image"
    label="Anexo"
    caption="Imagem"
    @excluir="excluirAnexo('imagem', anexo)"
  />

  <!-- PDF -->
  <div
    v-for="anexo in sNegocio.negocio.anexos?.pdf"
    :key="anexo"
    class="col-xs-6 col-sm-4 col-md-4 col-lg-3 col-xl-2"
  >
    <q-card flat bordered class="full-height column no-wrap">
      <q-item clickable v-ripple @click="abrirAnexoPdf(anexo)">
        <q-item-section avatar>
          <q-avatar icon="mdi-file-pdf-box" color="secondary" text-color="white" />
        </q-item-section>

        <q-item-section>
          <q-item-label class="ellipsis">PDF</q-item-label>
        </q-item-section>
      </q-item>
      <q-separator inset />
      <q-item
        clickable
        v-ripple
        @click="abrirAnexoPdf(anexo)"
        style="height: 250px"
        class="q-pa-none"
      >
        <q-icon name="picture_as_pdf" color="grey-7" size="150px" style="margin: auto" />
      </q-item>
      <q-space />
      <q-card-actions align="right">
        <q-btn
          flat
          dense
          round
          size="sm"
          icon="delete"
          color="grey-7"
          @click="excluirAnexo('pdf', anexo)"
        >
          <q-tooltip class="bg-accent">Excluir</q-tooltip>
        </q-btn>
      </q-card-actions>
    </q-card>
  </div>
</template>
