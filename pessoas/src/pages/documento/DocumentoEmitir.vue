<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgSelectPessoa from '@components/MgSelectPessoa.vue'
import { documentoStore } from 'src/stores/documento'

// Emitir documento (TASK-337, MVP): a filial, o modelo e a pessoa. Os campos do texto vêm do
// cadastro; faltando algum, o Emitir fica parado e a prévia diz o que falta. No celular, sem o
// termo de adesão, avisa em vermelho e emite.

const router = useRouter()
const sDocumento = documentoStore()
const { modelos, salvando } = storeToRefs(sDocumento)

const form = ref({ codfilial: null, coddocumentomodelo: null, codpessoa: null })
const previa = ref(null)
const carregandoPrevia = ref(false)

// à mão, no papel, ou no celular: o modelo diz
const papel = computed(
  () => !!modelos.value.find((m) => m.coddocumentomodelo === form.value.coddocumentomodelo)?.papel,
)

const completo = computed(
  () => !!(form.value.codfilial && form.value.coddocumentomodelo && form.value.codpessoa),
)
const podeEmitir = computed(
  () => completo.value && previa.value && !previa.value.faltando.length && !carregandoPrevia.value,
)

const urlPessoa = computed(() =>
  form.value.codpessoa
    ? router.resolve({ name: 'pessoaView', params: { id: form.value.codpessoa } }).href
    : null,
)

// a prévia acompanha o que foi escolhido; a resposta atrasada de uma escolha antiga não vale
let pedido = 0
const carregarPrevia = async () => {
  previa.value = null
  if (!completo.value) return
  const meu = ++pedido
  carregandoPrevia.value = true
  try {
    const ret = await sDocumento.previa(
      form.value.codfilial,
      form.value.coddocumentomodelo,
      form.value.codpessoa,
    )
    if (meu === pedido) previa.value = ret
  } finally {
    if (meu === pedido) carregandoPrevia.value = false
  }
}

watch(form, carregarPrevia, { deep: true })

const emitir = async () => {
  if (!podeEmitir.value) return
  const documento = await sDocumento.emitir(form.value)
  if (documento) {
    router.push({ name: 'documento', params: { coddocumento: documento.coddocumento } })
  }
}

onMounted(() => sDocumento.carregarModelos())
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Emitir documento</span>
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
        <div class="q-pa-md" style="max-width: 700px; margin: 0 auto">
          <div class="text-h5 q-mb-md">Emitir documento</div>

          <!-- DOCUMENTO -->
          <q-card flat bordered class="q-mb-md">
            <q-item-label header>Documento</q-item-label>
            <q-card-section class="q-pt-none">
              <div class="row q-col-gutter-md">
                <div class="col-12 col-sm-6">
                  <MgSelectFilial v-model="form.codfilial" autofocus />
                </div>
                <div class="col-12 col-sm-6">
                  <MgSelect
                    v-model="form.coddocumentomodelo"
                    :options="modelos"
                    option-value="coddocumentomodelo"
                    option-label="documentomodelo"
                    label="Modelo"
                    emit-value
                    map-options
                  />
                </div>
              </div>
            </q-card-section>
          </q-card>

          <!-- QUEM ASSINA -->
          <q-card flat bordered class="q-mb-md">
            <q-item-label header>Quem assina</q-item-label>
            <q-card-section class="q-pt-none">
              <div class="row q-col-gutter-md">
                <div class="col-12">
                  <MgSelectPessoa v-model="form.codpessoa" label="Pessoa" />
                </div>
                <div v-if="papel" class="col-12 text-caption text-grey-7">
                  Assina à mão, no papel: imprima, colha a assinatura e anexe o papel digitalizado.
                </div>
                <div v-else class="col-12 text-caption text-grey-7">
                  Assina no celular, pelo link ou pelo QR code. A empresa assina por último, depois
                  de todos.
                </div>
              </div>
            </q-card-section>
            <q-card-section v-if="previa && previa.semtermo && !carregandoPrevia" class="q-pt-none">
              <q-item class="bg-red-1 rounded-borders">
                <q-item-section avatar>
                  <q-icon name="error_outline" color="red-8" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-red-8">
                    {{ previa.pessoa }} não assinou o termo de adesão
                  </q-item-label>
                  <q-item-label caption>
                    O documento sai, mas a assinatura no celular vale menos sem o termo.
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-card-section>
          </q-card>

          <!-- PRÉVIA -->
          <q-card v-if="completo" flat bordered class="q-mb-md">
            <q-item-label header>Prévia do texto</q-item-label>
            <q-card-section v-if="carregandoPrevia" class="q-pt-none flex flex-center">
              <q-spinner color="primary" size="md" />
            </q-card-section>
            <template v-else-if="previa">
              <q-card-section v-if="previa.faltando.length" class="q-pt-none">
                <q-item class="bg-red-1 rounded-borders">
                  <q-item-section avatar>
                    <q-icon name="error_outline" color="red-8" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="text-red-8">
                      Falta no cadastro: {{ previa.faltando.join(', ') }}
                    </q-item-label>
                    <q-item-label caption>
                      Sem isso, não dá para emitir. Corrija o cadastro e volte.
                    </q-item-label>
                    <div>
                      <q-btn
                        flat
                        no-caps
                        color="primary"
                        icon="open_in_new"
                        label="Abrir o cadastro"
                        class="q-mt-xs"
                        :href="urlPessoa"
                        target="_blank"
                      />
                    </div>
                  </q-item-section>
                </q-item>
              </q-card-section>
              <q-card-section class="q-pt-none text-caption text-grey-7">
                Os campos vêm do cadastro e não se corrigem aqui. Errado? Corrija o cadastro.
              </q-card-section>
              <q-card-section class="q-pt-none text-body2">
                <div v-html="previa.texto" />
              </q-card-section>
            </template>
          </q-card>

          <div class="q-py-xl" />
        </div>

        <q-page-sticky position="bottom-right" :offset="[18, 18]">
          <q-btn
            fab
            icon="send"
            color="primary"
            :disable="!podeEmitir"
            :loading="salvando"
            @click="emitir()"
          >
            <q-tooltip anchor="center left" self="center right">Emitir</q-tooltip>
          </q-btn>
        </q-page-sticky>
      </q-page>
    </template>
  </MGLayout>
</template>
