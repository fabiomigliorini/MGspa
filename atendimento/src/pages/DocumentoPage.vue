<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { formataData, formataTimestamp } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import MgQuadroAssinatura from '@components/MgQuadroAssinatura.vue'
import MgDesafioRosto from '@components/midia/MgDesafioRosto.vue'
import { documentoStore, urlPdf } from 'stores/documento'

// Assinar documento pelo celular (TASK-337, MVP): o link (ou o QR code) que a empresa mandou
// abre o texto inteiro e quem assina. O Assinar abre o quadro desenhado de lado, para assinar
// com o celular deitado; depois, a selfie com o celular em pé. Quando todos assinam, a empresa
// assina por último e o PDF fica aqui.

const $q = useQuasar()
const route = useRoute()
const sDocumento = documentoStore()

const token = computed(() => route.params.token)
const documento = computed(() => sDocumento.documento)
const naoEncontrado = ref(false)
const erro = ref(false)

const voce = computed(() => documento.value?.assinaturas.find((a) => a.voce))
const podeAssinar = computed(
  () => documento.value?.situacao === 'pendente' && !documento.value?.assinado,
)
const hashCurto = computed(() => {
  const h = documento.value?.hash || ''
  return h.slice(0, 4) + '…' + h.slice(-4)
})

const carregar = async () => {
  try {
    await sDocumento.carregar(token.value)
    naoEncontrado.value = false
    erro.value = false
  } catch (e) {
    if (e.response?.status === 404) naoEncontrado.value = true
    else erro.value = true
  }
}

const avisar = (e, fallback) =>
  $q.notify({ type: 'negative', color: 'red-5', message: extrairErro(e, fallback) })

// ---- o quadro, desenhado de lado quando o celular está em pé ----
const quadro = ref(false)
const girado = ref(false)
const vazio = ref(true)
const quadroRef = ref(null)
let desenho = null

const abrirQuadro = () => {
  girado.value = $q.screen.height > $q.screen.width
  vazio.value = true
  quadro.value = true
}

const confirmarQuadro = () => {
  desenho = quadroRef.value.svg()
  quadro.value = false
  pedirSelfie()
}

// ---- a selfie, depois do desenho ----
const selfie = ref(null)
const assinando = ref(false)

const pedirSelfie = async () => {
  try {
    selfie.value = await sDocumento.pedirSelfie(token.value)
  } catch (e) {
    avisar(e, 'Não consegui preparar a selfie. Tente de novo.')
  }
}

const assinar = async () => {
  assinando.value = true
  try {
    await sDocumento.assinar(token.value, desenho, selfie.value.codigo)
    selfie.value = null
    $q.notify({ type: 'positive', color: 'green-5', message: 'Pronto, você assinou.' })
  } catch (e) {
    avisar(e, 'Não consegui gravar a assinatura. Tente de novo.')
    selfie.value = null
  } finally {
    assinando.value = false
  }
}

onMounted(carregar)
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 600px; margin: auto">
      <q-card v-if="naoEncontrado" flat bordered class="q-pa-lg text-center">
        <q-icon name="search_off" color="grey-5" size="72px" />
        <div class="text-h6 q-mt-md">Documento não encontrado</div>
        <div class="text-body2 text-grey-7 q-mt-sm">
          Confira se o link foi copiado inteiro ou se o QR foi lido inteiro.
        </div>
      </q-card>

      <q-card v-else-if="erro" flat bordered class="q-pa-lg text-center">
        <q-icon name="wifi_off" color="grey-5" size="72px" />
        <div class="text-h6 q-mt-md">Não consegui abrir o documento</div>
        <q-btn flat color="primary" label="Tentar de novo" class="q-mt-md" @click="carregar()" />
      </q-card>

      <template v-else-if="documento">
        <!-- O DOCUMENTO -->
        <div class="text-center q-mb-md">
          <div class="text-h6">{{ documento.titulo }}</div>
          <div class="text-caption text-grey-7">
            {{ documento.empresa }} · enviado em {{ formataData(documento.emitido) }}
          </div>
        </div>

        <!-- VOCÊ ASSINOU, FALTA ALGUÉM -->
        <q-card
          v-if="documento.situacao === 'pendente' && documento.assinado"
          flat
          bordered
          class="q-pa-lg text-center q-mb-md"
        >
          <q-icon name="task_alt" color="teal" size="56px" />
          <div class="text-h6 text-teal q-mt-sm">Você assinou</div>
          <div class="text-body2 text-grey-7 q-mt-sm">
            Em {{ formataTimestamp(documento.assinado) }}. Quando todos assinarem, o PDF fica nesta
            página.
          </div>
        </q-card>

        <!-- CONCLUÍDO -->
        <q-card
          v-if="documento.situacao === 'concluido'"
          flat
          bordered
          class="q-pa-lg text-center q-mb-md"
        >
          <q-icon name="verified" color="primary" size="56px" />
          <div class="text-h6 q-mt-sm">Assinado por todos</div>
          <q-btn
            unelevated
            color="primary"
            size="lg"
            icon="download"
            label="Baixar o PDF"
            class="q-mt-lg full-width"
            :href="urlPdf(token)"
          />
        </q-card>

        <!-- CANCELADO -->
        <q-card
          v-if="documento.situacao === 'cancelado'"
          flat
          bordered
          class="q-pa-lg text-center q-mb-md"
        >
          <q-icon name="block" color="grey-5" size="64px" />
          <div class="text-h6 q-mt-sm">Documento cancelado</div>
          <div class="text-body2 text-grey-7 q-mt-sm">
            Cancelado em {{ formataTimestamp(documento.cancelado) }} por {{ documento.empresa }}.
          </div>
          <div
            v-if="documento.motivocancelamento"
            class="text-body2 q-mt-sm"
            style="white-space: pre-line"
          >
            Motivo: {{ documento.motivocancelamento }}
          </div>
        </q-card>

        <!-- QUEM ASSINA -->
        <q-card flat bordered class="q-mb-md">
          <q-item-label header>Quem assina</q-item-label>
          <q-list>
            <q-item v-for="(a, i) in documento.assinaturas" :key="i">
              <q-item-section avatar>
                <q-icon :name="a.tipo === 'pessoa' ? 'person' : 'business'" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ a.nome }}</q-item-label>
                <q-item-label v-if="a.voce" caption>Você</q-item-label>
                <q-item-label v-if="a.tipo === 'filial'" caption>
                  Certificado digital · assina depois de todos
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <q-badge v-if="a.assinado" color="teal" label="Assinou" />
                <q-badge
                  v-else-if="documento.situacao === 'cancelado'"
                  color="grey-6"
                  label="Cancelado"
                />
                <q-badge v-else-if="a.tipo === 'pessoa'" color="orange" label="Falta" />
                <q-badge v-else color="grey-6" label="Aguarda" />
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>

        <!-- O TEXTO -->
        <q-card flat bordered class="q-mb-md">
          <q-item-label header>Documento</q-item-label>
          <q-card-section class="q-pt-none text-body2">
            <div v-html="documento.texto" />
          </q-card-section>
        </q-card>

        <!-- ASSINAR -->
        <template v-if="podeAssinar">
          <div class="text-body2 text-grey-7 text-center q-mb-md">
            Ao tocar em Assinar, abre o quadro para assinar com o celular deitado.
          </div>
          <q-btn
            unelevated
            color="primary"
            size="lg"
            icon="draw"
            label="Assinar"
            class="full-width q-mb-md"
            @click="abrirQuadro()"
          />
        </template>

        <div class="text-caption text-grey-6 text-center q-mt-md">
          Documento {{ documento.codigo }} · SHA-256 {{ hashCurto }}
        </div>
      </template>

      <div v-else class="flex flex-center q-pa-xl">
        <q-spinner color="primary" size="48px" />
      </div>
    </div>

    <!-- O QUADRO: tela cheia, desenhado de lado com o celular em pé -->
    <div
      v-if="quadro"
      class="bg-white"
      :class="girado ? 'fixed-top-left' : 'fixed-full'"
      :style="
        girado
          ? 'z-index: 6000; width: 100dvh; height: 100vw; transform-origin: top left; transform: rotate(90deg) translateY(-100%)'
          : 'z-index: 6000'
      "
    >
      <div class="column no-wrap full-height q-pa-md">
        <div class="q-mb-sm">
          <div class="text-h6 ellipsis">{{ voce?.nome }}</div>
          <div class="text-caption text-grey-7 ellipsis">{{ documento.titulo }}</div>
        </div>
        <MgQuadroAssinatura ref="quadroRef" v-model:vazio="vazio" :girado="girado" class="col" />
        <div class="row items-center no-wrap q-mt-sm">
          <div class="col text-caption text-grey-7">
            Em seguida, o celular pede uma selfie para confirmar que é você.
          </div>
          <q-btn flat label="Cancelar" color="grey-8" @click="quadro = false" />
          <q-btn
            unelevated
            label="Confirmar"
            color="primary"
            icon="draw"
            :disable="vazio"
            @click="confirmarQuadro()"
          />
        </div>
      </div>
    </div>

    <!-- A SELFIE -->
    <q-dialog :model-value="!!selfie" @hide="selfie = null">
      <q-card v-if="selfie" flat class="column no-wrap" style="width: 400px; max-width: 90vw">
        <q-item-label header class="text-h6">Confirme que é você</q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div v-if="assinando" class="column items-center q-pa-lg">
            <q-spinner color="primary" size="48px" />
            <div class="text-body2 text-grey-7 q-mt-md">Gravando a assinatura…</div>
          </div>
          <MgDesafioRosto
            v-else
            :codigo="selfie.codigo"
            :gestos="selfie.gestos"
            :foto="selfie.semrosto"
            @confirmou="assinar()"
            @vencido="pedirSelfie()"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>
