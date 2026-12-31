<script setup>
import { onBeforeUnmount, onMounted } from 'vue'
import { storeToRefs } from 'pinia'
import { debounce } from 'quasar'
import { midiaStore } from 'stores/midia'
import { useAuthStore } from '@components/auth/authStore'
import { formataBytes, formataData, formataTimestamp } from '@components/formatters'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MGLayout from 'layouts/MGLayout.vue'
import NaoAutorizado from 'components/NaoAutorizado.vue'

// Lixeira de fotos (TASK-82): as excluídas de todas as pessoas, numa grade. A foto abre numa
// janela com os detalhes, Restaurar, Eliminar e o caminho para a pessoa. Só o Administrador;
// quem excluiu por engano pede a ele.
const sMidia = midiaStore()
const user = useAuthStore()
const {
  lixeira,
  filtroLixeira,
  maisLixeira,
  carregandoLixeira,
  thumbs,
  aberta,
  imagemAberta,
  restaurando,
  apagando,
} = storeToRefs(sMidia)

const opcoesTipo = [
  { label: 'Foto de pessoa', value: 'pessoa' },
  { label: 'Logotipo', value: 'logotipo' },
  { label: 'Batida do ponto', value: 'batida' },
  { label: 'Avatar de grupo econômico', value: 'grupoeconomico' },
  { label: 'Logotipo de marca', value: 'marca' },
]
const nomeTipo = (tipo) => opcoesTipo.find((o) => o.value === tipo)?.label || tipo

const buscar = debounce(() => sMidia.carregarLixeira(), 500)

async function carregarMais(index, done) {
  if (!maisLixeira.value) return done(true)
  await sMidia.carregarLixeira(false)
  done(!maisLixeira.value)
}

function fecharJanela(aberto) {
  if (!aberto) sMidia.fechar()
}

onMounted(() => {
  if (user.temPermissao('Administrador')) sMidia.carregarLixeira()
})

onBeforeUnmount(() => {
  sMidia.fechar()
  sMidia.limparThumbs()
})
</script>

<template>
  <MGLayout drawer>
    <template #tituloPagina>
      <span class="q-pl-sm">Lixeira de fotos</span>
    </template>

    <template #content v-if="user.temPermissao('Administrador')">
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <div class="text-caption text-grey-7 q-mb-sm">
            A foto excluída fica 30 dias na lixeira; depois é apagada de vez.
          </div>

          <div v-if="carregandoLixeira && !lixeira.length" class="row justify-center q-py-xl">
            <q-spinner color="primary" size="3em" />
          </div>

          <MgEmptyState v-else-if="!lixeira.length" icon="delete_outline">
            Nenhuma foto na lixeira.
          </MgEmptyState>

          <q-infinite-scroll v-else :offset="250" :disable="!maisLixeira" @load="carregarMais">
            <div class="row q-col-gutter-md">
              <div v-for="m in lixeira" :key="m.codmidia" class="col-6 col-sm-4 col-md-3">
                <q-card flat bordered class="cursor-pointer full-height" @click="sMidia.abrir(m)">
                  <q-img :src="thumbs[m.codmidia]" :ratio="1" no-spinner class="bg-grey-3" />
                  <q-card-section class="q-pa-sm">
                    <div v-if="m.codpessoa" class="ellipsis">{{ m.fantasia }}</div>
                    <!-- o avatar trocado ou tirado não guarda de qual grupo era (TASK-317) -->
                    <div v-else-if="m.tipo === 'grupoeconomico'" class="ellipsis text-grey-7">
                      Grupo econômico
                    </div>
                    <!-- idem o logotipo da marca (TASK-348) -->
                    <div v-else-if="m.tipo === 'marca'" class="ellipsis text-grey-7">Marca</div>
                    <div v-else class="ellipsis text-grey-7">Pessoa excluída</div>
                    <div class="text-caption text-grey-7 ellipsis">
                      Excluída em {{ formataData(m.inativo) }}
                    </div>
                    <div class="text-caption text-grey-7 ellipsis">
                      Apaga em {{ formataData(m.apagaem) }}
                    </div>
                  </q-card-section>
                </q-card>
              </div>
            </div>
          </q-infinite-scroll>
        </div>

        <!-- Janela da foto excluída -->
        <q-dialog :model-value="!!aberta" @update:model-value="fecharJanela">
          <q-card v-if="aberta" flat class="column no-wrap" style="width: 600px; max-width: 90vw">
            <q-item-label header class="text-h6 row items-center no-wrap">
              Foto excluída
              <q-space />
              <div class="row items-center no-wrap">
                <q-btn
                  v-if="aberta.codpessoa"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="person"
                  :to="{ name: 'pessoaView', params: { id: aberta.codpessoa } }"
                >
                  <q-tooltip>Ir para a pessoa</q-tooltip>
                </q-btn>
                <!-- o div segura o tooltip do botão desabilitado (o motivo) -->
                <div>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="restore_from_trash"
                    :disable="!aberta.podeRestaurar || !!apagando"
                    :loading="restaurando === aberta.codmidia"
                    @click="sMidia.restaurar(aberta)"
                  />
                  <q-tooltip>{{ aberta.podeRestaurar ? 'Restaurar' : aberta.motivo }}</q-tooltip>
                </div>
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="delete_forever"
                  :disable="!!restaurando"
                  :loading="apagando === aberta.codmidia"
                  @click="sMidia.apagar(aberta)"
                >
                  <q-tooltip>Eliminar de vez</q-tooltip>
                </q-btn>
              </div>
            </q-item-label>
            <q-separator inset />

            <div class="col scroll">
              <q-card-section>
                <q-img
                  :src="imagemAberta || thumbs[aberta.codmidia]"
                  fit="contain"
                  height="min(50vh, 500px)"
                  no-spinner
                  class="rounded-borders bg-grey-3"
                />
              </q-card-section>

              <q-list class="row">
                <q-item
                  v-if="!['grupoeconomico', 'marca'].includes(aberta.tipo)"
                  class="col-12 col-sm-6"
                >
                  <q-item-section avatar>
                    <q-icon
                      :name="aberta.tipo === 'logotipo' ? 'business' : 'person'"
                      color="grey-6"
                    />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label v-if="aberta.codpessoa">
                      <router-link
                        :to="{ name: 'pessoaView', params: { id: aberta.codpessoa } }"
                        class="text-primary"
                        style="text-decoration: none"
                      >
                        {{ aberta.fantasia }}
                      </router-link>
                    </q-item-label>
                    <q-item-label v-else class="text-grey-7">Pessoa excluída</q-item-label>
                    <q-item-label caption>Pessoa</q-item-label>
                  </q-item-section>
                </q-item>

                <q-item class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="category" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ nomeTipo(aberta.tipo) }}</q-item-label>
                    <q-item-label caption>Tipo</q-item-label>
                  </q-item-section>
                </q-item>

                <q-item class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="photo_size_select_large" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ aberta.largura }} × {{ aberta.altura }} px ·
                      {{ formataBytes(aberta.bytes) }}
                    </q-item-label>
                    <q-item-label caption>Tamanho</q-item-label>
                  </q-item-section>
                </q-item>

                <q-item v-if="aberta.criacao" class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="add_photo_alternate" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ formataTimestamp(aberta.criacao) }}
                      <template v-if="aberta.usuariocriacao"
                        >por {{ aberta.usuariocriacao }}</template
                      >
                    </q-item-label>
                    <q-item-label caption>Incluída em</q-item-label>
                  </q-item-section>
                </q-item>

                <q-item class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="delete" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ formataTimestamp(aberta.inativo) }}
                      <template v-if="aberta.usuarioexclusao"
                        >por {{ aberta.usuarioexclusao }}</template
                      >
                    </q-item-label>
                    <q-item-label caption>Excluída em</q-item-label>
                  </q-item-section>
                </q-item>

                <q-item class="col-12 col-sm-6">
                  <q-item-section avatar>
                    <q-icon name="event" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ formataData(aberta.apagaem) }}</q-item-label>
                    <q-item-label caption>Apagada de vez em</q-item-label>
                  </q-item-section>
                </q-item>

                <q-item v-if="aberta.motivo" class="col-12">
                  <q-item-section avatar>
                    <q-icon name="block" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="text-orange-8">{{ aberta.motivo }}</q-item-label>
                    <q-item-label caption>Não dá para restaurar</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </div>

            <q-separator inset />
            <q-card-actions align="right">
              <q-btn flat label="Fechar" color="grey-8" v-close-popup />
            </q-card-actions>
          </q-card>
        </q-dialog>
      </q-page>
    </template>

    <template #content v-else>
      <NaoAutorizado />
    </template>

    <template #drawer v-if="user.temPermissao('Administrador')">
      <div class="q-pa-none q-pt-sm">
        <q-item-label header>Filtro</q-item-label>
        <div class="q-pa-md q-gutter-md">
          <MgInput
            v-model="filtroLixeira.busca"
            label="Pessoa"
            clearable
            @update:model-value="buscar"
          />
          <MgSelect
            v-model="filtroLixeira.tipo"
            label="Tipo"
            :options="opcoesTipo"
            map-options
            emit-value
            clearable
            @update:model-value="buscar"
          />
        </div>
      </div>
    </template>
  </MGLayout>
</template>
