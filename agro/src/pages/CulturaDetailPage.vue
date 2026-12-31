<script setup>
import { computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import { useCulturaStore } from 'src/stores/cultura'
import { notifySuccess, notifyError } from '@components/notify'
import MgInputValor from '@components/MgInputValor.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import CulturaTributosCard from 'src/components/CulturaTributosCard.vue'
import MgInput from '@components/MgInput.vue'

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const codcultura = Number(route.params.codcultura)

// Detalhe do domínio cultura — UMA store p/ todas as telas de cultura.
const store = useCulturaStore()
const { cultura, resumo, safras, dialogCultura, formCultura, salvandoCultura } = storeToRefs(store)

const emojis = ['🌽', '🫛', '🌾', '☕', '🌻', '🥜', '🍅', '🌱']

const kpis = computed(() => [
  { label: 'Safras', valor: fmt(resumo.value.nsafras), icon: 'eco', cor: 'light-green' },
  {
    label: 'Área plantada',
    valor: `${fmt(resumo.value.area, 1)} ha`,
    icon: 'crop_landscape',
    cor: 'brown',
  },
  { label: 'Colhido', valor: `${fmt(resumo.value.sacas)} sc`, icon: 'grain', cor: 'amber' },
  {
    label: 'Produtividade média',
    valor: `${fmt(resumo.value.produtividade, 1)} sc/ha`,
    icon: 'trending_up',
    cor: 'teal',
  },
])

const maxProd = computed(() =>
  Math.max(1, ...resumo.value.variedades.map((v) => Number(v.produtividade) || 0)),
)

function fmt(v, dec = 0) {
  if (v === null || v === undefined || v === '') return '0'
  return Number(v).toLocaleString('pt-BR', {
    minimumFractionDigits: dec,
    maximumFractionDigits: dec,
  })
}
function periodoSafra(s) {
  if (!s.anoplantio) return ''
  return s.anocolheita && s.anocolheita !== s.anoplantio
    ? `${s.anoplantio}/${s.anocolheita}`
    : `${s.anoplantio}`
}

// Cultura — edição/inativação chamam as actions do domínio (que refrescam a
// cultura aberta + KPIs). Excluir confirma aqui e navega de volta.
function editarCultura() {
  store.editarCultura(cultura.value)
}
function salvarCultura() {
  store.salvarCultura()
}
function alternarInativoCultura() {
  store.inativarCultura(cultura.value)
}
function excluirCultura() {
  $q.dialog({
    title: 'Excluir',
    message: `Excluir a cultura ${cultura.value?.cultura}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await store.excluirCultura(codcultura)
      notifySuccess('Excluído!')
      router.push({ name: 'culturas' })
    } catch (e) {
      notifyError(e)
    }
  })
}

// O fim da lista apareceu. Não devolve nada: com `false` o v-intersection para de observar
function fimDaLista(entrada) {
  if (entrada.isIntersecting) store.carregarMaisSafras()
}

onMounted(() => store.carregarCultura(codcultura))
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <!-- Cabeçalho: cultura e peso da saca; ações da cultura à direita -->
      <div class="row items-center q-mb-md">
        <div class="col-12 col-sm row items-center no-wrap">
          <q-avatar v-if="cultura?.icone" color="light-green-1">
            <span class="text-h5">{{ cultura.icone }}</span>
          </q-avatar>
          <q-avatar v-else color="light-green-7" text-color="white" icon="grain" />
          <div class="col q-ml-md overflow-hidden">
            <div class="text-h5 ellipsis">{{ cultura?.cultura || 'Cultura' }}</div>
            <div class="text-caption text-grey-7 ellipsis">
              {{ Number(cultura?.pesosaca) || 60 }} kg por saca
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
          <MgInfoCriacao :registro="cultura" />
          <q-btn flat dense round size="sm" color="grey-7" icon="edit" @click="editarCultura">
            <q-tooltip>Editar cultura</q-tooltip>
          </q-btn>
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            :icon="cultura?.inativo ? 'play_arrow' : 'pause'"
            @click="alternarInativoCultura"
          >
            <q-tooltip>{{ cultura?.inativo ? 'Ativar' : 'Inativar' }}</q-tooltip>
          </q-btn>
          <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluirCultura">
            <q-tooltip>Excluir</q-tooltip>
          </q-btn>
        </div>
      </div>

      <!-- KPIs -->
      <div class="row q-col-gutter-md q-mb-md">
        <div v-for="k in kpis" :key="k.label" class="col-6 col-md-3">
          <q-card flat bordered>
            <q-card-section class="row items-center no-wrap">
              <q-avatar :color="`${k.cor}-1`" :text-color="`${k.cor}-8`" :icon="k.icon" />
              <div class="q-ml-md">
                <div class="text-h6 text-weight-bold">{{ k.valor }}</div>
                <div class="text-caption text-grey-7">{{ k.label }}</div>
              </div>
            </q-card-section>
          </q-card>
        </div>
      </div>

      <!-- Variedades (desempenho) -->
      <q-card flat bordered class="q-mb-md">
        <q-item-label header class="row items-center no-wrap">
          Variedades
          <q-space />
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="settings"
            :to="{ name: 'cultura-variedades', params: { codcultura } }"
          >
            <q-tooltip>Gerenciar variedades</q-tooltip>
          </q-btn>
        </q-item-label>
        <q-list separator>
          <q-item v-for="v in resumo.variedades" :key="v.codvariedade ?? 'sem'">
            <q-item-section avatar>
              <q-avatar color="teal-1" text-color="teal-8" icon="spa" />
            </q-item-section>
            <q-item-section>
              <q-item-label class="text-weight-medium">{{ v.variedade }}</q-item-label>
              <q-item-label caption>{{ fmt(v.area, 1) }} ha · {{ fmt(v.sacas) }} sc</q-item-label>
              <q-linear-progress
                :value="(Number(v.produtividade) || 0) / maxProd"
                color="teal-6"
                track-color="grey-3"
                size="6px"
                rounded
                class="q-mt-xs"
              />
            </q-item-section>
            <q-item-section side class="text-right">
              <q-item-label class="text-weight-bold text-teal-8">
                {{ fmt(v.produtividade, 1) }} sc/ha
              </q-item-label>
            </q-item-section>
          </q-item>

          <MgEmptyState v-if="!resumo.variedades.length" plain icon="spa">
            Nenhuma variedade cadastrada.
          </MgEmptyState>
        </q-list>
      </q-card>

      <!-- Safras desta cultura -->
      <q-card flat bordered class="q-mb-md overflow-hidden">
        <q-item-label header>Safras</q-item-label>
        <q-list separator>
          <q-item
            v-for="s in safras"
            :key="s.codsafra"
            clickable
            v-ripple
            :to="{ name: 'safra-detalhe', params: { codsafra: s.codsafra } }"
            :class="{ 'bg-grey-2': s.inativo }"
          >
            <q-item-section avatar>
              <q-avatar color="light-green-7" text-color="white" icon="eco" />
            </q-item-section>
            <q-item-section>
              <q-item-label class="text-weight-medium">{{ s.safra }}</q-item-label>
              <q-item-label caption>{{ periodoSafra(s) }}</q-item-label>
            </q-item-section>
            <q-item-section side><q-icon name="chevron_right" /></q-item-section>
          </q-item>
          <MgEmptyState v-if="!safras.length" plain icon="eco">
            Nenhuma safra desta cultura ainda.
          </MgEmptyState>
        </q-list>
        <!-- a lista fica no meio da página: busca mais quando o fim dela aparece -->
        <div v-if="store.temMaisSafras" :key="safras.length" v-intersection="fimDaLista" />
      </q-card>

      <!-- Tributos / descontos fiscais (FETHAB, SENAR, ...) -->
      <CulturaTributosCard :codcultura="codcultura" class="q-mb-md" />

      <!-- Classificação: os parâmetros que calculam o desconto do recebimento -->
      <q-card flat bordered class="overflow-hidden">
        <q-item-label header class="row items-center no-wrap">
          Classificação
          <q-space />
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="settings"
            :to="{ name: 'cultura-desconto', params: { codcultura } }"
          >
            <q-tooltip>Umidade, impureza, avariados — tolerâncias e fórmula</q-tooltip>
          </q-btn>
        </q-item-label>
      </q-card>

      <!-- Dialog Cultura -->
      <q-dialog v-model="dialogCultura">
        <q-card flat style="width: 440px; max-width: 95vw">
          <q-form @submit.prevent="salvarCultura">
            <q-item-label header class="text-h6">Editar Cultura</q-item-label>
            <q-separator inset />
            <q-card-section class="q-pt-md">
              <div class="row q-col-gutter-md">
                <div class="col-12 col-sm-8">
                  <MgInput
                    v-model="formCultura.cultura"
                    label="Cultura"
                    outlined
                    autofocus
                    lazy-rules
                    :rules="[(v) => !!v && v.length >= 2]"
                  />
                </div>
                <div class="col-12 col-sm-4">
                  <MgInput
                    v-model="formCultura.icone"
                    label="Emoji"
                    outlined
                    maxlength="4"
                    hint="Opcional"
                  >
                    <template #prepend>
                      <span style="font-size: 20px">{{ formCultura.icone || '🌱' }}</span>
                    </template>
                  </MgInput>
                </div>
                <div class="col-12">
                  <div class="row q-gutter-xs">
                    <q-chip
                      v-for="e in emojis"
                      :key="e"
                      clickable
                      :label="e"
                      @click="formCultura.icone = e"
                    />
                  </div>
                </div>
                <div class="col-12">
                  <MgInputValor
                    v-model="formCultura.pesosaca"
                    :decimals="0"
                    suffix="kg/saca"
                    label="Peso da saca"
                    lazy-rules
                    :rules="[(v) => v == null || v > 0]"
                  />
                </div>
              </div>
            </q-card-section>
            <q-separator inset />
            <q-card-actions align="right">
              <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
              <q-btn type="submit" flat label="Salvar" color="primary" :loading="salvandoCultura" />
            </q-card-actions>
          </q-form>
        </q-card>
      </q-dialog>
    </div>
  </q-page>
</template>
