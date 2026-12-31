<script setup>
import { onMounted } from 'vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgAvatarMarca from '@components/midia/MgAvatarMarca.vue'
import { formataCodigo } from '@components/formatters'
import { useMarcaStore } from 'src/stores/marcaStore'
import MarcaDialog from 'components/marca/MarcaDialog.vue'

// Marcas (TASK-348): a lista só navega; editar, inativar, excluir, logotipo e planilhas ficam
// no detalhe. Filtros no painel lateral (MarcaFiltrosDrawer).
const sMarca = useMarcaStore()

const carregarMais = async (index, done) => {
  await sMarca.fetchItems(false)
  done(!sMarca.hasMore)
}

onMounted(() => sMarca.fetchItems(true))
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <MgEmptyState v-if="!sMarca.loading && !sMarca.items.length" icon="sell">
        Nenhuma marca encontrada.
      </MgEmptyState>

      <q-card v-else flat bordered>
        <q-infinite-scroll :offset="250" @load="carregarMais" :disable="!sMarca.hasMore">
          <q-list separator>
            <q-item
              v-for="m in sMarca.items"
              :key="m.codmarca"
              clickable
              :to="{ name: 'marca-detalhe', params: { id: m.codmarca } }"
            >
              <q-item-section avatar>
                <MgAvatarMarca :codmarca="m.codmarca" size="40px" rounded />
              </q-item-section>
              <q-item-section>
                <q-item-label class="ellipsis" :class="{ 'text-strike text-grey-6': m.inativo }">
                  {{ m.marca }}
                </q-item-label>
                <q-item-label caption class="ellipsis">
                  {{ formataCodigo(m.codmarca) }} · {{ m.produtosativos }}
                  {{ m.produtosativos === 1 ? 'produto' : 'produtos' }}
                  <template v-if="m.produtossite"> · {{ m.produtossite }} no site</template>
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap q-gutter-x-xs">
                  <q-badge v-if="m.site" color="primary" outline label="Site" />
                  <q-badge v-if="m.controlada" color="grey-7" outline label="Controlada" />
                  <q-icon name="chevron_right" color="grey-6" />
                </div>
              </q-item-section>
            </q-item>
          </q-list>
          <template #loading>
            <div class="row justify-center q-my-md">
              <q-spinner-dots color="primary" size="32px" />
            </div>
          </template>
        </q-infinite-scroll>
      </q-card>

      <!-- espaço para o botão flutuante não cobrir a última marca -->
      <div class="q-py-xl" />
    </div>

    <q-page-sticky position="bottom-right" :offset="[18, 18]">
      <q-btn fab icon="add" color="primary" @click="sMarca.nova()">
        <q-tooltip anchor="center left" self="center right">Nova marca</q-tooltip>
      </q-btn>
    </q-page-sticky>

    <MarcaDialog />
  </q-page>
</template>
