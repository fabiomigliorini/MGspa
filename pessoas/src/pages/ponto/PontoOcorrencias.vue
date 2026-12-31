<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import NaoAutorizado from 'components/NaoAutorizado.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import { formataCodigo, formataTimestamp } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import { dialogReabrir } from '@components/ocorrencia.js'
import { useAuthStore } from '@components/auth/authStore'
import { pontoAparelhoStore } from 'stores/pontoAparelho'

// Ocorrências do ponto (TASK-313): quem bateu o ponto no aparelho da loja com usuário e senha,
// porque o rosto não conferiu. O RH compara a foto da batida com a do cadastro e confere. A foto
// da batida fica 5 anos, pequena.

const $q = useQuasar()
const user = useAuthStore()
const sAparelho = pontoAparelhoStore()
const { ocorrencias, meta, filtro, carregando, salvando } = storeToRefs(sAparelho)

const rh = computed(() => user.temPermissao('Recursos Humanos'))

const opcoesSituacao = [
  { label: 'Pendentes', value: 'pendente' },
  { label: 'Conferidas', value: 'conferida' },
  { label: 'Rejeitadas', value: 'rejeitada' },
  { label: 'Todas', value: 'todas' },
]

const mais = computed(() => !!meta.value && meta.value.current_page < meta.value.last_page)

const carregar = () => sAparelho.listarOcorrencias(1)

const carregarMais = async (index, done) => {
  if (!mais.value) return done(true)
  await sAparelho.listarOcorrencias(meta.value.current_page + 1)
  done(!mais.value)
}

// a escala e o ponto do colaborador, no período da batida
const rotaEscala = (oc) => ({
  name: 'escalaColaborador',
  params: oc.codperiodo
    ? { codcolaborador: oc.codcolaborador, codperiodo: oc.codperiodo }
    : { codcolaborador: oc.codcolaborador },
})

const mapa = (oc) => `https://www.google.com/maps?q=${oc.latitude},${oc.longitude}`

// --- conferir ---

const dialogConferir = ref(false)
const aberta = ref(null)
const observacao = ref(null)

const abrirConferir = (oc) => {
  aberta.value = oc
  observacao.value = null
  dialogConferir.value = true
}

const conferir = async () => {
  if (salvando.value) return
  if (await sAparelho.conferir(aberta.value.codocorrencia, observacao.value)) {
    dialogConferir.value = false
  }
}

// reabrir: o motivo vai para o histórico da ocorrência (TASK-371)
const reabrir = (oc) => {
  if (salvando.value) return
  dialogReabrir($q).onOk((justificativa) => {
    aberta.value = oc
    sAparelho.reabrir(oc.codocorrencia, justificativa)
  })
}

watch(filtro, carregar, { deep: true })
onMounted(() => {
  if (rh.value) carregar()
})
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Ocorrências do Ponto</span>
    </template>

    <template #content>
      <NaoAutorizado v-if="!rh" />
      <q-page v-else>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <div class="text-caption text-grey-7 q-mb-md">
            Batidas com usuário e senha no dispositivo. Compare a foto da batida com a do cadastro e
            confira; a foto da batida fica guardada por 5 anos.
          </div>

          <q-card flat bordered class="q-mb-md">
            <q-card-section>
              <div class="row q-col-gutter-md">
                <div class="col-12 col-sm-4">
                  <MgSelect
                    v-model="filtro.situacao"
                    :options="opcoesSituacao"
                    label="Situação"
                    emit-value
                    map-options
                  />
                </div>
                <div class="col-12 col-sm-8">
                  <MgSelectFilial v-model="filtro.codfilial" clearable />
                </div>
              </div>
            </q-card-section>
          </q-card>

          <div v-if="carregando && !ocorrencias.length" class="row justify-center q-py-xl">
            <q-spinner color="primary" size="3em" />
          </div>

          <MgEmptyState v-else-if="!ocorrencias.length" icon="how_to_reg">
            Nenhuma ocorrência do ponto.
          </MgEmptyState>

          <q-infinite-scroll v-else :offset="250" :disable="!mais" @load="carregarMais">
            <div class="row q-col-gutter-md">
              <div v-for="oc in ocorrencias" :key="oc.codocorrencia" class="col-12 col-md-6">
                <q-card flat bordered class="full-height">
                  <q-item-label header class="row items-center no-wrap">
                    <span class="ellipsis">{{ formataTimestamp(oc.batida) }}</span>
                    <q-space />
                    <div class="row items-center no-wrap">
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="calendar_month"
                        :to="rotaEscala(oc)"
                      >
                        <q-tooltip>Ir para o Ponto</q-tooltip>
                      </q-btn>
                      <!-- rejeitada (a batida saiu da conta): volta a valer pelo ponto, no calendário -->
                      <template v-if="!oc.rejeicao">
                        <q-btn
                          v-if="oc.conferencia"
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="undo"
                          :loading="salvando && aberta?.codocorrencia === oc.codocorrencia"
                          @click="reabrir(oc)"
                        >
                          <q-tooltip>Reabrir</q-tooltip>
                        </q-btn>
                        <q-btn
                          v-else
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="task_alt"
                          @click="abrirConferir(oc)"
                        >
                          <q-tooltip>Conferir</q-tooltip>
                        </q-btn>
                      </template>
                    </div>
                  </q-item-label>

                  <!-- a foto da batida e a do cadastro, lado a lado -->
                  <div class="row q-col-gutter-sm q-px-md">
                    <div class="col-6">
                      <q-img
                        v-if="oc.foto"
                        :src="oc.foto.card"
                        :ratio="1"
                        class="rounded-borders bg-grey-3"
                      />
                      <div
                        v-else
                        class="column flex-center text-center rounded-borders bg-grey-3 text-grey-7 text-caption q-pa-md"
                        style="aspect-ratio: 1"
                      >
                        <q-icon name="no_photography" size="32px" />
                        {{ oc.fotoate < hoje() ? 'Foto já apagada' : 'Sem foto' }}
                      </div>
                      <div class="text-caption text-grey-7 text-center">Na batida</div>
                    </div>
                    <div class="col-6">
                      <q-img
                        v-if="oc.fotocadastro"
                        :src="oc.fotocadastro.card"
                        :ratio="1"
                        class="rounded-borders bg-grey-3"
                      />
                      <div
                        v-else
                        class="column flex-center text-center rounded-borders bg-grey-3 text-grey-7 text-caption q-pa-md"
                        style="aspect-ratio: 1"
                      >
                        <q-icon name="person_off" size="32px" />
                        Sem foto no cadastro
                      </div>
                      <div class="text-caption text-grey-7 text-center">No cadastro</div>
                    </div>
                  </div>

                  <q-list>
                    <q-item>
                      <q-item-section avatar>
                        <q-icon name="person" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>{{ oc.nome }}</q-item-label>
                        <q-item-label caption>Usuário {{ oc.usuario }}</q-item-label>
                      </q-item-section>
                    </q-item>

                    <q-item>
                      <q-item-section avatar>
                        <q-icon name="tablet_android" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>
                          {{ oc.aparelho || formataCodigo(oc.codpdv) }} · {{ oc.filial }}
                        </q-item-label>
                        <q-item-label caption>Dispositivo · NSR {{ oc.nsr }}</q-item-label>
                      </q-item-section>
                    </q-item>

                    <q-item v-if="oc.latitude !== null" :href="mapa(oc)" target="_blank">
                      <q-item-section avatar>
                        <q-icon name="place" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>
                          {{ oc.latitude }}, {{ oc.longitude }}
                          <span v-if="oc.precisao"> ± {{ Math.round(oc.precisao) }} m</span>
                        </q-item-label>
                        <q-item-label caption>Localização do dispositivo</q-item-label>
                      </q-item-section>
                    </q-item>

                    <!-- as conferências desfeitas, da mais antiga para a mais nova (TASK-371) -->
                    <q-item v-for="(r, i) in oc.reaberturas" :key="i">
                      <q-item-section avatar>
                        <q-icon name="undo" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>
                          {{ formataTimestamp(r.criacao) }} · {{ r.usuario }}
                        </q-item-label>
                        <q-item-label caption>Reaberta</q-item-label>
                        <q-item-label class="text-grey-8" style="white-space: pre-line">
                          {{ r.justificativa }}
                        </q-item-label>
                        <q-item-label caption>
                          Tinha sido conferida em {{ formataTimestamp(r.conferencia) }} ·
                          {{ r.usuarioconferencia }}
                          <template v-if="r.observacao">: {{ r.observacao }}</template>
                        </q-item-label>
                      </q-item-section>
                    </q-item>

                    <q-item v-if="oc.conferencia">
                      <q-item-section avatar>
                        <q-icon name="task_alt" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>
                          {{ formataTimestamp(oc.conferencia) }} · {{ oc.usuarioconferencia }}
                        </q-item-label>
                        <q-item-label caption>Conferida</q-item-label>
                        <q-item-label
                          v-if="oc.observacao"
                          class="text-grey-8"
                          style="white-space: pre-line"
                        >
                          {{ oc.observacao }}
                        </q-item-label>
                      </q-item-section>
                    </q-item>

                    <q-item v-if="oc.rejeicao">
                      <q-item-section avatar>
                        <q-icon name="block" color="grey-6" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label>
                          {{ formataTimestamp(oc.rejeicao.tratamento) }} · {{ oc.rejeicao.usuario }}
                        </q-item-label>
                        <q-item-label caption
                          >Rejeitada: a batida saiu da conta no ponto</q-item-label
                        >
                        <q-item-label
                          v-if="oc.rejeicao.motivo"
                          class="text-grey-8"
                          style="white-space: pre-line"
                        >
                          {{ oc.rejeicao.motivo }}
                        </q-item-label>
                      </q-item-section>
                    </q-item>
                  </q-list>
                </q-card>
              </div>
            </div>
          </q-infinite-scroll>
        </div>

        <q-dialog v-model="dialogConferir">
          <q-card flat style="width: 400px; max-width: 95vw">
            <q-form @submit.prevent="conferir()">
              <q-item-label header class="text-h6">Conferir a batida</q-item-label>
              <q-separator inset />
              <q-card-section>
                <div class="text-body2 q-mb-md">
                  {{ aberta?.nome }} · {{ formataTimestamp(aberta?.batida) }}
                </div>
                <MgInput
                  v-model="observacao"
                  type="textarea"
                  autogrow
                  autofocus
                  label="Observação"
                  maxlength="500"
                />
              </q-card-section>
              <q-card-actions align="right">
                <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
                <q-btn flat label="Conferir" color="primary" type="submit" :loading="salvando" />
              </q-card-actions>
            </q-form>
          </q-card>
        </q-dialog>
      </q-page>
    </template>
  </MGLayout>
</template>
