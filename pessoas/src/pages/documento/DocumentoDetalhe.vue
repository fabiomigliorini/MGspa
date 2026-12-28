<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { copyToClipboard, Notify, useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgInput from '@components/MgInput.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgUpload from '@components/midia/MgUpload.vue'
import { formataData, formataHora, formataTimestamp, formataCodigo } from '@components/formatters'
import { MODELO, lerRosto } from '@components/midia/rosto'
import {
  documentoStore,
  copiarMensagemAssinatura,
  COR_SITUACAO,
  ICONE_SITUACAO,
  ROTULO_SITUACAO,
} from 'src/stores/documento'

// O documento emitido (TASK-337): quem assina, com o link e o QR code de quem falta, o texto
// congelado na emissão, o PDF e o cancelar. À mão: imprimir e anexar o papel assinado; a foto do
// papel passa antes pelo editor da galeria, para cortar as bordas e endireitar (o PDF vai
// direto). No termo de adesão, anexar lê o rosto da foto impressa, que vira o rosto da pessoa;
// sem conseguir ler, o papel não entra e avisa para tentar de novo (a galeria não marca rosto).

const $q = useQuasar()
const route = useRoute()
const sDocumento = documentoStore()
const { documento, salvando } = storeToRefs(sDocumento)

const coddocumento = computed(() => Number(route.params.coddocumento))

const pessoas = computed(() => (documento.value?.assinaturas || []).filter((a) => a.codpessoa))
const assinaram = computed(() => pessoas.value.filter((a) => a.assinado).length)
const empresa = computed(() => (documento.value?.assinaturas || []).find((a) => a.codfilial))
const faltam = computed(() =>
  pessoas.value.filter((a) => !a.assinado).map((a) => a.nome.split(' ')[0]),
)

const legendaSituacao = computed(() => {
  const d = documento.value
  if (d.situacao === 'cancelado') return formataTimestamp(d.cancelado)
  if (d.situacao === 'concluido') return formataTimestamp(d.concluido)
  if (faltam.value.length) return 'falta ' + faltam.value.join(', ')
  return 'falta a empresa assinar'
})

// --- QUEM ASSINA ---

const copiarMensagem = (a) => copiarMensagemAssinatura(a.nome, documento.value.titulo, a.link)

const qr = ref(null)

// --- À MÃO: O PAPEL ASSINADO ---

const seletor = ref(null)
const arquivoPapel = ref(null)
const conferindo = ref(false)

const escolherPapel = () => seletor.value.pickFiles()

// a foto abre no editor, que fica aberto até o papel entrar: cancelar a confirmação volta ao corte
const editorPapel = ref(false)
const fotoPapel = ref(null)

const papelEscolhido = (f) => {
  arquivoPapel.value = null
  if (!f) return
  if (!f.type.startsWith('image/')) return anexarPapel(f)
  fotoPapel.value = f
  editorPapel.value = true
}

const papelCortado = (blob) =>
  anexarPapel(new File([blob], fotoPapel.value.name, { type: blob.type }))

const anexarPapel = (f) => {
  $q.dialog({
    title: 'Anexar o papel assinado',
    message:
      f.name +
      '. Confira o papel antes: anexado, o documento conclui e o arquivo não se troca. ' +
      'Se estiver errado, cancele e emita outro.',
    cancel: true,
  }).onOk(async () => {
    // o termo sem a foto (emitido antes dela) vai sem o rosto, e a API diz o que fazer
    const foto = pessoas.value.find((a) => a.foto)?.foto
    let rosto = null
    if (documento.value.integracao === 'termo-adesao' && foto) {
      conferindo.value = true
      try {
        const r = await lerRosto(foto)
        if (r.motivo) {
          $q.notify({ color: 'red-5', message: `${r.motivo} Tente anexar de novo.` })
          return
        }
        rosto = { assinatura: r.assinatura, modelo: MODELO }
      } finally {
        conferindo.value = false
      }
    }
    if (await sDocumento.anexarPapel(coddocumento.value, f, rosto)) editorPapel.value = false
  })
}

const copiarHashPapel = () =>
  copyToClipboard(documento.value.hasharquivo).then(() =>
    Notify.create({ type: 'positive', color: 'green-5', message: 'Hash copiado' }),
  )

// --- CANCELAR ---

const dialogCancelar = ref(false)
const motivo = ref(null)

const abrirCancelar = () => {
  motivo.value = null
  dialogCancelar.value = true
}

const cancelar = async () => {
  if (await sDocumento.cancelar(coddocumento.value, motivo.value)) {
    dialogCancelar.value = false
  }
}

const copiarHash = () =>
  copyToClipboard(documento.value.hash).then(() =>
    Notify.create({ type: 'positive', color: 'green-5', message: 'Hash copiado' }),
  )

const carregar = () => sDocumento.carregarDocumento(coddocumento.value)

watch(coddocumento, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Documento</span>
    </template>

    <template #botaoVoltar>
      <q-btn
        flat
        dense
        round
        :to="{ name: 'documentoLista' }"
        icon="arrow_back"
        aria-label="Voltar"
      />
    </template>

    <template #content>
      <q-page>
        <div
          v-if="documento && documento.coddocumento === coddocumento"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- CABEÇALHO -->
          <div class="row items-center q-mb-md">
            <div class="col-12 col-sm row items-center no-wrap">
              <q-avatar
                :icon="ICONE_SITUACAO[documento.situacao]"
                :color="COR_SITUACAO[documento.situacao]"
                text-color="white"
              />
              <div class="col q-ml-md overflow-hidden">
                <div class="text-h5 ellipsis">{{ documento.titulo }}</div>
                <div class="text-caption text-grey-7 ellipsis">
                  <q-badge
                    :color="COR_SITUACAO[documento.situacao]"
                    :label="ROTULO_SITUACAO[documento.situacao]"
                  />
                  <template v-for="a in pessoas" :key="a.coddocumentoassinatura">
                    · {{ a.nome }}
                  </template>
                  · {{ documento.filial }}
                </div>
              </div>
            </div>
            <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
              <MgInfoCriacao :registro="documento" />
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="picture_as_pdf"
                @click="sDocumento.abrirPdf(documento.coddocumento)"
              >
                <q-tooltip v-if="documento.papel">
                  {{
                    documento.situacao === 'concluido'
                      ? 'Ver o papel assinado'
                      : 'Ver o PDF para imprimir'
                  }}
                </q-tooltip>
                <q-tooltip v-else>
                  {{
                    documento.situacao === 'concluido'
                      ? 'Ver o PDF assinado'
                      : 'Ver a prévia do PDF'
                  }}
                </q-tooltip>
              </q-btn>
              <q-btn
                v-if="documento.concluivel"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="verified"
                :loading="salvando"
                @click="sDocumento.concluir(documento.coddocumento)"
              >
                <q-tooltip>Todos assinaram: a empresa assina agora</q-tooltip>
              </q-btn>
              <q-btn
                v-if="documento.situacao !== 'cancelado'"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="block"
                @click="abrirCancelar()"
              >
                <q-tooltip>Cancelar</q-tooltip>
              </q-btn>
            </div>
          </div>

          <!-- RESUMO -->
          <div class="row q-col-gutter-md q-mb-md">
            <div class="col-xs-4">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Situação</div>
                <div class="text-h6" :class="'text-' + COR_SITUACAO[documento.situacao] + '-9'">
                  {{ ROTULO_SITUACAO[documento.situacao] }}
                </div>
                <div class="text-caption text-grey-7">{{ legendaSituacao }}</div>
              </q-card>
            </div>
            <div class="col-xs-4">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Assinaturas</div>
                <div class="text-h6">{{ assinaram }} de {{ pessoas.length }}</div>
                <div class="text-caption text-grey-7">
                  <template v-if="documento.papel">à mão, no papel</template>
                  <template v-else-if="empresa?.assinado">a empresa assinou por último</template>
                  <template v-else>a empresa assina por último</template>
                </div>
              </q-card>
            </div>
            <div class="col-xs-4">
              <q-card bordered flat class="q-py-sm text-center full-height">
                <div class="text-caption text-grey-7">Emitido</div>
                <div class="text-h6">{{ formataData(documento.criacao) }}</div>
                <div class="text-caption text-grey-7">às {{ formataHora(documento.criacao) }}</div>
              </q-card>
            </div>
          </div>

          <div class="row q-col-gutter-md q-mb-md">
            <!-- QUEM ASSINA -->
            <div class="col-12 col-md-6">
              <q-card flat bordered class="full-height">
                <q-item-label header>Quem assina</q-item-label>
                <q-list separator>
                  <q-item v-for="a in documento.assinaturas" :key="a.coddocumentoassinatura">
                    <q-item-section avatar>
                      <q-icon :name="a.codpessoa ? 'person' : 'business'" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label v-if="a.codpessoa">
                        <router-link
                          :to="{ name: 'pessoaView', params: { id: a.codpessoa } }"
                          class="text-primary"
                          style="text-decoration: none"
                        >
                          {{ a.nome }}
                        </router-link>
                      </q-item-label>
                      <q-item-label v-else>{{ a.nome }}</q-item-label>
                      <q-item-label v-if="a.assinado && a.papel" caption>
                        Assinou à mão em {{ formataTimestamp(a.assinado) }}
                      </q-item-label>
                      <q-item-label v-else-if="a.assinado" caption>
                        Assinou em {{ formataTimestamp(a.assinado) }}
                      </q-item-label>
                      <q-item-label v-else-if="documento.cancelado" caption
                        >Não assinou</q-item-label
                      >
                      <q-item-label v-else-if="a.papel" caption
                        >Assina à mão, no papel</q-item-label
                      >
                      <q-item-label v-else-if="a.codpessoa" caption>Falta assinar</q-item-label>
                      <q-item-label v-else caption>Assina por último, depois de todos</q-item-label>
                      <q-item-label v-if="a.assinado && a.papel" caption>
                        Papel anexado
                        <template v-if="a.usuariopapel">por {{ a.usuariopapel }}</template>
                        em {{ formataTimestamp(a.assinado) }}
                      </q-item-label>
                      <q-item-label v-else-if="a.assinado && a.codpessoa" caption>
                        <template v-if="a.semelhanca !== null">
                          Selfie conferida com o rosto do cadastro
                        </template>
                        <template v-else>Selfie guardada no PDF (sem rosto no cadastro)</template>
                      </q-item-label>
                    </q-item-section>
                    <q-item-section v-if="a.papel && documento.situacao === 'pendente'" side>
                      <div class="row items-center no-wrap">
                        <q-btn
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="print"
                          @click="sDocumento.abrirPdf(documento.coddocumento)"
                        >
                          <q-tooltip>Imprimir para assinar</q-tooltip>
                        </q-btn>
                        <q-btn
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="upload_file"
                          :loading="salvando || conferindo"
                          @click="escolherPapel()"
                        >
                          <q-tooltip>Anexar o papel assinado</q-tooltip>
                        </q-btn>
                      </div>
                    </q-item-section>
                    <q-item-section v-else-if="a.papel && a.assinado" side>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="visibility"
                        @click="sDocumento.abrirPdf(documento.coddocumento)"
                      >
                        <q-tooltip>Ver o papel assinado</q-tooltip>
                      </q-btn>
                    </q-item-section>
                    <q-item-section v-if="a.link" side>
                      <div class="row items-center no-wrap">
                        <q-btn
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="content_copy"
                          @click="copiarMensagem(a)"
                        >
                          <q-tooltip>Copiar a mensagem para o WhatsApp</q-tooltip>
                        </q-btn>
                        <q-btn
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="qr_code_2"
                          @click="qr = a"
                        >
                          <q-tooltip>Mostrar o QR code</q-tooltip>
                        </q-btn>
                      </div>
                    </q-item-section>
                  </q-item>
                </q-list>
              </q-card>
            </div>

            <!-- DOCUMENTO -->
            <div class="col-12 col-md-6">
              <q-card flat bordered class="full-height">
                <q-item-label header>Documento</q-item-label>
                <q-list>
                  <q-item v-if="documento.documentomodelo">
                    <q-item-section avatar>
                      <q-icon name="article" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ documento.documentomodelo }}</q-item-label>
                      <q-item-label caption>Modelo</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item>
                    <q-item-section avatar>
                      <q-icon name="tag" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label>{{ formataCodigo(documento.coddocumento) }}</q-item-label>
                      <q-item-label caption>Código</q-item-label>
                    </q-item-section>
                  </q-item>
                  <q-item>
                    <q-item-section avatar>
                      <q-icon name="fingerprint" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label style="font-family: monospace" class="ellipsis">
                        {{ documento.hash }}
                      </q-item-label>
                      <q-item-label caption>
                        Hash SHA-256 do {{ documento.original ? 'PDF' : 'texto' }}
                      </q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="content_copy"
                        @click="copiarHash()"
                      >
                        <q-tooltip>Copiar o hash</q-tooltip>
                      </q-btn>
                    </q-item-section>
                  </q-item>
                  <q-item v-if="documento.hasharquivo">
                    <q-item-section avatar>
                      <q-icon name="fingerprint" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label style="font-family: monospace" class="ellipsis">
                        {{ documento.hasharquivo }}
                      </q-item-label>
                      <q-item-label caption>Hash SHA-256 do papel assinado</q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="content_copy"
                        @click="copiarHashPapel()"
                      >
                        <q-tooltip>Copiar o hash</q-tooltip>
                      </q-btn>
                    </q-item-section>
                  </q-item>
                  <q-item v-if="documento.motivocancelamento">
                    <q-item-section avatar>
                      <q-icon name="block" color="grey-6" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label style="white-space: pre-line">
                        {{ documento.motivocancelamento }}
                      </q-item-label>
                      <q-item-label caption>
                        Cancelado
                        <template v-if="documento.usuariocancelamento">
                          por {{ documento.usuariocancelamento }}
                        </template>
                        em {{ formataTimestamp(documento.cancelado) }}
                      </q-item-label>
                    </q-item-section>
                  </q-item>
                </q-list>
              </q-card>
            </div>
          </div>

          <!-- TEXTO -->
          <q-card v-if="!documento.original" flat bordered class="q-mb-md">
            <q-item-label header>Texto</q-item-label>
            <q-card-section class="q-pt-none text-body2">
              <div v-html="documento.texto" />
            </q-card-section>
          </q-card>
        </div>
      </q-page>
    </template>
  </MGLayout>

  <!-- À MÃO: O ARQUIVO DO PAPEL ASSINADO -->
  <q-file
    ref="seletor"
    v-model="arquivoPapel"
    accept=".pdf,.jpg,.jpeg,.png"
    class="hidden"
    @update:model-value="papelEscolhido"
  />
  <MgUpload
    v-model="editorPapel"
    :arquivo="fotoPapel"
    titulo="Papel assinado"
    proporcao-inicial="livre"
    :cobertura="1"
    :salvando="salvando || conferindo"
    @salvar="papelCortado"
  />

  <!-- QR CODE -->
  <q-dialog :model-value="!!qr" @hide="qr = null">
    <q-card v-if="qr" flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-item-label header class="text-h6">QR code para assinar</q-item-label>
      <q-separator inset />
      <q-card-section class="col scroll">
        <div class="text-caption text-grey-7">
          {{ qr.nome }} lê com o próprio celular. É o mesmo link da mensagem.
        </div>
        <div class="flex flex-center q-py-md">
          <q-img :src="qr.qrcode" width="260px" height="260px" fit="contain" no-spinner />
        </div>
        <div class="text-center text-caption text-grey-7">{{ documento.titulo }}</div>
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <!-- CANCELAR -->
  <q-dialog v-model="dialogCancelar">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="cancelar()">
        <q-item-label header class="text-h6">Cancelar o documento</q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <!-- o termo de adesão traz o uso do rosto (TASK-337, fase 4) -->
          <div
            v-if="documento?.integracao === 'termo-adesao' && documento?.situacao === 'concluido'"
            class="text-red-8 q-mb-md"
          >
            É o termo de adesão assinado: cancelado, a foto dele deixa de ser o rosto da pessoa, e
            os documentos novos dela passam a ser no papel.
          </div>
          <div class="text-caption text-grey-7 q-mb-md">
            <template v-if="documento?.papel">
              O papel não é mais anexado. O documento fica na lista, como cancelado, com o motivo.
            </template>
            <template v-else>
              Ninguém mais assina pelo link. O documento fica na lista, como cancelado, com o
              motivo.
            </template>
          </div>
          <MgInput
            v-model="motivo"
            label="Motivo"
            type="textarea"
            autogrow
            autofocus
            maxlength="500"
            :rules="[(v) => (!!v && v.trim().length >= 5) || 'Escreva o motivo']"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Voltar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Cancelar o documento"
            color="primary"
            type="submit"
            :loading="salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
