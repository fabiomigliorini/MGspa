<script setup>
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute, useRouter } from 'vue-router'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgAvatarMarca from '@components/midia/MgAvatarMarca.vue'
import MgUpload from '@components/midia/MgUpload.vue'
import { useAvatarMarcaStore } from '@components/stores/avatarMarcaStore'
import { formataCodigo, formataTimestamp } from '@components/formatters'
import { useMarcaStore } from 'src/stores/marcaStore'
import MarcaDialog from 'components/marca/MarcaDialog.vue'
import MarcaFornecedores from 'components/marca/MarcaFornecedores.vue'

// Detalhe da marca (TASK-348): cabeçalho com o logotipo e as ações, resumo dos produtos (os
// números abrem a lista de produtos filtrada pela marca), o cadastro e os fornecedores. O painel
// com vendas, ABC e faltando/sobrando volta na TASK-347.
const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sMarca = useMarcaStore()

const marca = computed(() => sMarca.marca)
const resumo = computed(() => sMarca.marca?.resumo || null)

// a lista de produtos lê o filtro do endereço (codmarca, site, inativo)
const linkProdutos = (extra = {}) => ({
  name: 'produto',
  query: { codmarca: marca.value.codmarca, ...extra },
})

watch(
  () => route.params.id,
  (id) => {
    if (id) sMarca.carregarMarca(id)
  },
  { immediate: true },
)

// ===== Excluir =====
// marca com produto não sai: a api recusa e o aviso diz por quê
function excluir() {
  $q.dialog({
    title: 'Excluir',
    message: `Excluir a marca "${marca.value.marca}"?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sMarca.excluir(marca.value)) router.push({ name: 'marca' })
  })
}

// ===== Logotipo =====
// Uma imagem só, escolhida no aparelho e cortada no editor; trocar ou tirar manda a anterior para
// a lixeira. A resposta já é o logotipo novo, e todo logotipo da marca se atualiza pela store.
const avatarStore = useAvatarMarcaStore()
const temLogotipo = computed(() => !!avatarStore.marcas[marca.value?.codmarca]?.dados?.url)
const inputLogotipo = ref(null)
const editorLogotipo = ref(false)
const arquivoLogotipo = ref(null)

const escolherLogotipo = () => inputLogotipo.value?.click()

const logotipoEscolhido = (evt) => {
  const arquivo = evt.target.files?.[0]
  // limpa para poder escolher o mesmo arquivo de novo
  evt.target.value = ''
  if (!arquivo) return
  arquivoLogotipo.value = arquivo
  editorLogotipo.value = true
}

const salvarLogotipo = async (blob) => {
  const cod = marca.value.codmarca
  const dados = await sMarca.incluirLogotipo(cod, blob)
  if (!dados) return
  avatarStore.aplicar(cod, dados)
  editorLogotipo.value = false
}

const tirarLogotipo = () => {
  $q.dialog({
    title: 'Tirar Logotipo',
    message: 'Tirar o logotipo da marca? A imagem vai para a lixeira.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Tirar', color: 'red-5', flat: true },
  }).onOk(async () => {
    const cod = marca.value.codmarca
    const dados = await sMarca.tirarLogotipo(cod)
    if (dados) avatarStore.aplicar(cod, dados)
  })
}
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <div v-if="sMarca.carregandoMarca && !marca" class="row justify-center q-my-xl">
        <q-spinner-dots color="primary" size="40px" />
      </div>

      <template v-else-if="marca">
        <!-- Cabeçalho: logotipo (sem imagem, a inicial), nome e código; ações à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <MgAvatarMarca
              :codmarca="marca.codmarca"
              :size="$q.screen.lt.sm ? '72px' : '96px'"
              rounded
            />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">{{ marca.marca }}</div>
              <div class="text-caption text-grey-7 ellipsis">
                <template v-if="marca.inativo">
                  <q-badge color="orange-7" label="Inativa" />
                  · inativa desde {{ formataTimestamp(marca.inativo) }} ·
                </template>
                {{ formataCodigo(marca.codmarca) }}
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <MgInfoCriacao :registro="marca" />
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="shopping_cart"
              :loading="sMarca.gerandoPlanilha"
              @click="sMarca.gerarPlanilha(marca.codmarca, 'pedido')"
            >
              <q-tooltip>Planilha de pedido</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="local_shipping"
              :loading="sMarca.gerandoPlanilha"
              @click="sMarca.gerarPlanilha(marca.codmarca, 'distribuicao')"
            >
              <q-tooltip>Distribuição do saldo do depósito</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="add_photo_alternate"
              @click="escolherLogotipo()"
            >
              <q-tooltip>{{ temLogotipo ? 'Trocar logotipo' : 'Incluir logotipo' }}</q-tooltip>
            </q-btn>
            <q-btn
              v-if="temLogotipo"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="hide_image"
              @click="tirarLogotipo()"
            >
              <q-tooltip>Tirar logotipo</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="edit"
              @click="sMarca.editar(marca)"
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              :icon="marca.inativo ? 'play_arrow' : 'pause'"
              @click="sMarca.alternarInativo(marca)"
            >
              <q-tooltip>{{ marca.inativo ? 'Ativar' : 'Inativar' }}</q-tooltip>
            </q-btn>
            <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluir()">
              <q-tooltip>Excluir</q-tooltip>
            </q-btn>
          </div>
        </div>

        <!-- Resumo dos produtos: ativos, no site e inativos abrem a lista de produtos filtrada -->
        <div v-if="resumo" class="row q-col-gutter-md q-mb-md">
          <div class="col-xs-6 col-sm-3">
            <router-link
              :to="linkProdutos()"
              class="block full-height"
              style="text-decoration: none"
            >
              <q-card bordered flat class="q-py-sm text-center full-height cursor-pointer">
                <div class="text-caption text-grey-7">Produtos ativos</div>
                <div class="text-h6 text-primary">{{ resumo.ativos }}</div>
                <div class="text-caption text-grey-7">abre a lista de produtos</div>
              </q-card>
            </router-link>
          </div>
          <div class="col-xs-6 col-sm-3">
            <router-link
              :to="linkProdutos({ site: 'true' })"
              class="block full-height"
              style="text-decoration: none"
            >
              <q-card bordered flat class="q-py-sm text-center full-height cursor-pointer">
                <div class="text-caption text-grey-7">No site</div>
                <div class="text-h6 text-primary">{{ resumo.site }}</div>
                <div class="text-caption text-grey-7">dos {{ resumo.ativos }} ativos</div>
              </q-card>
            </router-link>
          </div>
          <div class="col-xs-6 col-sm-3">
            <router-link
              :to="linkProdutos({ inativo: 2 })"
              class="block full-height"
              style="text-decoration: none"
            >
              <q-card bordered flat class="q-py-sm text-center full-height cursor-pointer">
                <div class="text-caption text-grey-7">Produtos inativos</div>
                <div class="text-h6 text-primary">{{ resumo.inativos }}</div>
                <div class="text-caption text-grey-7">
                  {{ resumo.ativos + resumo.inativos }} cadastrados
                </div>
              </q-card>
            </router-link>
          </div>
          <div class="col-xs-6 col-sm-3">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Sem foto</div>
              <div class="text-h6">{{ resumo.semfoto }}</div>
              <div class="text-caption text-grey-7">dos {{ resumo.ativos }} ativos</div>
            </q-card>
          </div>
        </div>

        <div class="row q-col-gutter-md">
          <div class="col-12 col-md-4">
            <q-card flat bordered>
              <q-item-label header>Marca</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="language" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ marca.site ? 'Sim' : 'Não' }}</q-item-label>
                    <q-item-label caption>Disponível no site</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="lock" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ marca.controlada ? 'Sim' : 'Não' }}</q-item-label>
                    <q-item-label caption>Controlada</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="star_half" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ marca.abcignorar ? 'Fica fora' : 'Entra' }}</q-item-label>
                    <q-item-label caption>Curva ABC</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="marca.descricaosite">
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label style="white-space: pre-line">
                      {{ marca.descricaosite }}
                    </q-item-label>
                    <q-item-label caption>Descrição do site</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <div class="col-12 col-md-8">
            <MarcaFornecedores :codmarca="marca.codmarca" />
          </div>
        </div>
      </template>
    </div>

    <!-- LOGOTIPO: o arquivo escolhido abre no editor, que devolve a imagem já cortada -->
    <input
      ref="inputLogotipo"
      type="file"
      accept="image/jpeg,image/png,image/webp"
      class="hidden"
      @change="logotipoEscolhido"
    />
    <MgUpload
      v-model="editorLogotipo"
      :arquivo="arquivoLogotipo"
      titulo="Logotipo da marca"
      :salvando="sMarca.salvandoLogotipo"
      :max-lado="1024"
      @salvar="salvarLogotipo"
    />

    <MarcaDialog />
  </q-page>
</template>
