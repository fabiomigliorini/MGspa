<script setup>
import { onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import { useFazendaStore } from 'src/stores/fazenda'
import MapaTalhoes from 'components/MapaTalhoes.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInput from '@components/MgInput.vue'
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'

const router = useRouter()

// Lista do domínio fazenda — tudo vem da store do domínio.
const store = useFazendaStore()
const { fazendas, dialogFazenda, formFazenda, salvandoFazenda } = storeToRefs(store)

function fmt(v, dec = 2) {
  if (v === null || v === undefined || v === '') return '—'
  return Number(v).toLocaleString('pt-BR', {
    minimumFractionDigits: dec,
    maximumFractionDigits: dec,
  })
}

// Clique num polígono → abre a fazenda dona do talhão.
function irParaFazenda(codtalhao) {
  const t = store.todosTalhoes.find((x) => x.codtalhao === codtalhao)
  if (t) router.push({ name: 'fazenda-detalhe', params: { codfazenda: t.codfazenda } })
}

const carregarMais = async (index, done) => {
  await store.carregarMaisFazendas()
  done()
}

onMounted(() => store.carregarFazendas())
</script>

<template>
  <q-page class="q-pa-md">
    <div style="max-width: 1086px; margin: auto">
      <q-card bordered flat class="q-mb-md">
        <q-card-section class="row items-center no-wrap">
          <MgBotaoVoltar size="sm" color="grey-7" :para="{ name: 'home' }" />
          <q-avatar color="green-1" text-color="green-8" icon="agriculture" class="q-ml-sm" />
          <div class="col q-ml-md">
            <div class="text-h6">Fazendas</div>
            <div class="text-caption text-grey-7">
              Talhões, mapa e produtividade de cada fazenda
            </div>
          </div>
          <q-btn flat round dense size="sm" color="primary" icon="add" @click="store.novaFazenda()">
            <q-tooltip>Nova fazenda</q-tooltip>
          </q-btn>
        </q-card-section>
      </q-card>

      <q-infinite-scroll :offset="250" :disable="!store.temMaisFazendas" @load="carregarMais">
        <div v-if="fazendas.length" class="row q-col-gutter-md">
          <div v-for="f in fazendas" :key="f.codfazenda" class="col-12 col-sm-6 col-md-4">
            <q-card flat bordered class="overflow-hidden" :class="{ 'bg-grey-2': f.inativo }">
              <q-item
                clickable
                v-ripple
                :to="{ name: 'fazenda-detalhe', params: { codfazenda: f.codfazenda } }"
              >
                <q-item-section avatar>
                  <q-avatar color="green-7" text-color="white" icon="agriculture" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-subtitle1">{{ f.fazenda }}</q-item-label>
                  <q-item-label caption>{{ fmt(f.areatotal) }} ha</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey-6" />
                </q-item-section>
              </q-item>
              <q-badge v-if="f.inativo" color="grey-6" label="Inativo" class="q-ma-sm" />
              <!-- Mini-mapa dos talhões desta fazenda -->
              <MapaTalhoes
                v-if="store.talhoesDaFazenda(f.codfazenda).length"
                :talhoes="store.talhoesDaFazenda(f.codfazenda)"
                height="180px"
                @select="irParaFazenda"
              />
              <div
                v-else
                class="flex flex-center bg-grey-3 text-grey-6 column"
                style="height: 180px"
              >
                <q-icon name="map" size="md" />
                <div class="text-caption q-mt-xs">Sem mapa</div>
              </div>
            </q-card>
          </div>
        </div>

        <MgEmptyState v-else icon="agriculture">
          Nenhuma fazenda cadastrada. Use o botão <q-icon name="add" /> para adicionar.
        </MgEmptyState>
      </q-infinite-scroll>

      <q-dialog v-model="dialogFazenda">
        <q-card flat style="width: 440px; max-width: 95vw">
          <q-form @submit.prevent="store.salvarFazenda()">
            <q-item-label header class="text-h6">{{
              formFazenda.codfazenda ? 'Editar Fazenda' : 'Nova Fazenda'
            }}</q-item-label>
            <q-separator inset />
            <q-card-section class="q-pt-md">
              <div class="row q-col-gutter-md">
                <div class="col-12">
                  <MgInput
                    v-model="formFazenda.fazenda"
                    label="Nome da fazenda"
                    outlined
                    autofocus
                    lazy-rules
                    :rules="[(v) => !!v && v.length >= 2]"
                  />
                </div>
                <div class="col-12 text-caption text-grey-6">
                  A área total é calculada automaticamente a partir dos talhões.
                </div>
              </div>
            </q-card-section>
            <q-separator inset />
            <q-card-actions align="right">
              <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
              <q-btn type="submit" flat label="Salvar" color="primary" :loading="salvandoFazenda" />
            </q-card-actions>
          </q-form>
        </q-card>
      </q-dialog>
    </div>
  </q-page>
</template>
