<script setup>
import { onMounted } from 'vue'
import { storeToRefs } from 'pinia'
import { useSafraStore } from 'src/stores/safra'
import IconeCultura from 'components/IconeCultura.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import SafraForm from 'components/SafraForm.vue'
import MgBotaoVoltar from '@components/MgBotaoVoltar.vue'

// Lista do domínio safra — tudo vem da store do domínio.
const store = useSafraStore()
const { safras, safrasForm, dialogSafra, formSafra, salvandoSafra } = storeToRefs(store)

function safraAnos(s) {
  if (!s.anoplantio) return 'Sem ano'
  return s.anocolheita && s.anocolheita !== s.anoplantio
    ? `${s.anoplantio}/${s.anocolheita}`
    : `${s.anoplantio}`
}

const carregarMais = async (index, done) => {
  await store.carregarMaisSafras()
  done()
}

onMounted(() => store.carregarSafras())
</script>

<template>
  <q-page class="q-pa-md">
    <div style="max-width: 1086px; margin: auto">
      <q-card bordered flat class="q-mb-md">
        <q-card-section class="row items-center no-wrap">
          <MgBotaoVoltar size="sm" color="grey-7" :para="{ name: 'home' }" />
          <q-avatar color="light-green-1" text-color="light-green-9" icon="eco" class="q-ml-sm" />
          <div class="col q-ml-md">
            <div class="text-h6">Safras</div>
            <div class="text-caption text-grey-7">
              Abra uma safra para ver plantio e produtividade
            </div>
          </div>
          <q-btn flat round dense size="sm" color="primary" icon="add" @click="store.novaSafra()">
            <q-tooltip>Nova safra</q-tooltip>
          </q-btn>
        </q-card-section>
      </q-card>

      <q-infinite-scroll :offset="250" :disable="!store.temMaisSafras" @load="carregarMais">
        <div v-if="safras.length" class="row q-col-gutter-md">
          <div v-for="s in safras" :key="s.codsafra" class="col-12 col-sm-6">
            <q-card flat bordered class="overflow-hidden" :class="{ 'bg-grey-2': s.inativo }">
              <q-item
                clickable
                v-ripple
                :to="{ name: 'safra-detalhe', params: { codsafra: s.codsafra } }"
              >
                <q-item-section avatar>
                  <IconeCultura :codcultura="s.codcultura" fallback-color="light-green-8" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-subtitle1">{{ s.safra }}</q-item-label>
                  <q-item-label caption>
                    {{ s.Cultura?.cultura || '—' }} · {{ safraAnos(s) }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon name="chevron_right" color="grey-6" />
                </q-item-section>
              </q-item>
            </q-card>
          </div>
        </div>

        <MgEmptyState v-else icon="eco">
          Nenhuma safra. Crie a primeira com o botão <q-icon name="add" />.
        </MgEmptyState>
      </q-infinite-scroll>

      <q-dialog v-model="dialogSafra">
        <q-card flat style="width: 440px; max-width: 95vw">
          <q-form @submit.prevent="store.salvarSafra()">
            <q-item-label header class="text-h6">{{
              formSafra.codsafra ? 'Editar Safra' : 'Nova Safra'
            }}</q-item-label>
            <q-separator inset />
            <q-card-section class="q-pt-md">
              <SafraForm :form="formSafra" :safras="safrasForm" />
            </q-card-section>
            <q-separator inset />
            <q-card-actions align="right">
              <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
              <q-btn type="submit" flat label="Salvar" color="primary" :loading="salvandoSafra" />
            </q-card-actions>
          </q-form>
        </q-card>
      </q-dialog>
    </div>
  </q-page>
</template>
