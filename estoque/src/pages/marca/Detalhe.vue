<script setup>
import { ref, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { api } from 'src/services/api'
import { notifySuccess, notifyError } from 'src/utils/notify'
import MgInput from '@components/MgInput.vue'
import { formataData } from '@components/formatters'

const route = useRoute()

const marca = ref(null)
const loading = ref(true)
const gerando = ref(false)

const dialog = ref(false)
const saving = ref(false)
const model = ref(null)

const codFormatado = (v) => '#' + String(v).padStart(6, '0')
const formataMoeda = (v) =>
  (Number(v) || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })

const carregar = async () => {
  loading.value = true
  try {
    const { data } = await api.get(`v1/marca/${route.params.id}/detalhes`)
    marca.value = data
  } catch (e) {
    notifyError(e, 'Erro ao carregar marca')
  } finally {
    loading.value = false
  }
}

const abrirEditar = () => {
  model.value = {
    marca: marca.value.marca,
    site: !!marca.value.site,
    abcignorar: !!marca.value.abcignorar,
    controlada: !!marca.value.controlada,
    descricaosite: marca.value.descricaosite || '',
  }
  dialog.value = true
}

const salvar = async () => {
  saving.value = true
  try {
    const { data } = await api.put(`v1/marca/${marca.value.codmarca}`, model.value)
    marca.value = { ...marca.value, ...data }
    notifySuccess('Marca atualizada')
    dialog.value = false
  } catch (e) {
    notifyError(e, 'Erro ao atualizar marca')
  } finally {
    saving.value = false
  }
}

const toggleInativo = async () => {
  try {
    const { data } = marca.value.inativo
      ? await api.delete(`v1/marca/${marca.value.codmarca}/inativo`)
      : await api.post(`v1/marca/${marca.value.codmarca}/inativo`)
    marca.value = { ...marca.value, ...data }
    notifySuccess(marca.value.inativo ? 'Marca inativada' : 'Marca reativada')
  } catch (e) {
    notifyError(e, 'Erro ao alterar situação')
  }
}

const gerarPlanilha = async (tipo) => {
  const url =
    tipo === 'pedido'
      ? `v1/marca/${marca.value.codmarca}/planilha/pedido`
      : `v1/marca/${marca.value.codmarca}/planilha/distribuicao-saldo-deposito`
  gerando.value = true
  try {
    const { data } = await api.put(url)
    notifySuccess('Planilha gerada')
    if (typeof data === 'string' && /^https?:\/\//.test(data)) {
      window.open(data, '_blank')
    }
  } catch (e) {
    notifyError(e, 'Erro ao gerar planilha')
  } finally {
    gerando.value = false
  }
}

onMounted(carregar)
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <div v-if="loading" class="row justify-center q-my-xl">
        <q-spinner-dots color="primary" size="40px" />
      </div>

      <template v-else-if="marca">
        <!-- Cabeçalho: logo, nome e código; ações da marca à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar rounded size="72px" color="grey-3" text-color="grey-7">
              <img v-if="marca.imagem && marca.imagem.url" :src="marca.imagem.url" />
              <q-icon v-else name="sell" />
            </q-avatar>
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">{{ marca.marca }}</div>
              <div class="text-caption text-grey-7 ellipsis">
                <template v-if="marca.inativo">
                  <q-badge color="orange-7" label="Inativo" /> ·
                </template>
                {{ codFormatado(marca.codmarca) }}
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <q-btn flat dense round size="sm" color="grey-7" icon="edit" @click="abrirEditar">
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              :icon="marca.inativo ? 'play_arrow' : 'pause'"
              @click="toggleInativo"
            >
              <q-tooltip>{{ marca.inativo ? 'Reativar' : 'Inativar' }}</q-tooltip>
            </q-btn>
          </div>
        </div>

        <div class="row q-col-gutter-md">
          <!-- Coluna esquerda: curva ABC e site -->
          <div class="col-12 col-md-4">
            <q-card flat bordered>
              <q-item-label header>Marca</q-item-label>
              <q-list>
                <q-item v-if="marca.abccategoria || marca.abcposicao">
                  <q-item-section avatar>
                    <q-icon name="star" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      <q-rating
                        :model-value="marca.abccategoria || 0"
                        max="3"
                        size="22px"
                        color="amber-7"
                        icon="star_border"
                        icon-selected="star"
                        readonly
                      />
                    </q-item-label>
                    <q-item-label caption>
                      Curva ABC
                      <template v-if="marca.abcposicao">
                        · Posição ABC: {{ marca.abcposicao }}</template
                      >
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="language" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>No site</q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-icon
                      :name="marca.site ? 'check_circle' : 'cancel'"
                      :color="marca.site ? 'green-6' : 'grey-5'"
                    />
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="lock" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>Controlada</q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-icon
                      :name="marca.controlada ? 'check_circle' : 'cancel'"
                      :color="marca.controlada ? 'green-6' : 'grey-5'"
                    />
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="do_not_disturb_on" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>Ignora curva ABC</q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-icon
                      :name="marca.abcignorar ? 'check_circle' : 'cancel'"
                      :color="marca.abcignorar ? 'amber-8' : 'grey-5'"
                    />
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Coluna direita: métricas + descrição + relatórios -->
          <div class="col-12 col-md-8">
            <q-card flat bordered class="q-mb-md">
              <q-item-label header>Vendas</q-item-label>
              <q-card-section class="q-pt-none">
                <div class="row q-col-gutter-md">
                  <div class="col-6 col-sm-3">
                    <div class="text-caption text-grey-6">Bimestre</div>
                    <div class="text-subtitle1">{{ formataMoeda(marca.vendabimestrevalor) }}</div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div class="text-caption text-grey-6">Semestre</div>
                    <div class="text-subtitle1">{{ formataMoeda(marca.vendasemestrevalor) }}</div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div class="text-caption text-grey-6">Ano</div>
                    <div class="text-subtitle1">{{ formataMoeda(marca.vendaanovalor) }}</div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div class="text-caption text-grey-6">% do total/ano</div>
                    <div class="text-subtitle1">
                      {{
                        marca.vendaanopercentual
                          ? Number(marca.vendaanopercentual).toFixed(2)
                          : '0'
                      }}%
                    </div>
                  </div>
                </div>
              </q-card-section>
            </q-card>

            <q-card flat bordered class="q-mb-md">
              <q-item-label header>Estoque</q-item-label>
              <q-card-section class="q-pt-none">
                <div class="row q-col-gutter-md">
                  <div class="col-6 col-sm-3">
                    <div class="text-caption text-grey-6">Itens faltando</div>
                    <div class="text-subtitle1 text-red-6">{{ marca.itensabaixominimo || 0 }}</div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div class="text-caption text-grey-6">Itens sobrando</div>
                    <div class="text-subtitle1 text-orange-8">
                      {{ marca.itensacimamaximo || 0 }}
                    </div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div class="text-caption text-grey-6">Última compra</div>
                    <div class="text-subtitle1">
                      {{ formataData(marca.dataultimacompra) || '—' }}
                    </div>
                  </div>
                  <div class="col-6 col-sm-3">
                    <div class="text-caption text-grey-6">Estoque (dias)</div>
                    <div class="text-subtitle1">
                      {{ marca.estoqueminimodias || 0 }}–{{ marca.estoquemaximodias || 0 }}
                    </div>
                  </div>
                </div>
              </q-card-section>
            </q-card>

            <q-card v-if="marca.descricaosite" flat bordered class="q-mb-md">
              <q-item-label header>Descrição do site</q-item-label>
              <q-card-section class="q-pt-none" style="white-space: pre-line">{{
                marca.descricaosite
              }}</q-card-section>
            </q-card>

            <q-card flat bordered>
              <q-item-label header>Relatórios</q-item-label>
              <q-card-actions class="q-pt-none">
                <q-btn
                  flat
                  color="primary"
                  icon="print"
                  label="Planilha de Pedido"
                  :loading="gerando"
                  @click="gerarPlanilha('pedido')"
                />
                <q-btn
                  flat
                  color="primary"
                  icon="print"
                  label="Distribuição de Saldo"
                  :loading="gerando"
                  @click="gerarPlanilha('distribuicao')"
                />
              </q-card-actions>
            </q-card>
          </div>
        </div>
      </template>
    </div>

    <!-- Dialog de edição -->
    <q-dialog v-model="dialog">
      <q-card bordered flat class="column no-wrap" style="width: 460px; max-width: 90vw">
        <q-item-label header class="text-h6">Editar Marca</q-item-label>
        <q-form class="col column no-wrap" @submit.prevent="salvar">
          <q-separator inset />
          <q-card-section v-if="model" class="col scroll">
            <div class="row q-col-gutter-md">
              <div class="col-12">
                <MgInput
                  v-model="model.marca"
                  outlined
                  label="Marca"
                  maxlength="100"
                  autofocus
                  :rules="[(v) => (!!v && v.length >= 2) || 'Mínimo 2 caracteres']"
                />
              </div>
              <div class="col-12">
                <MgInput
                  v-model="model.descricaosite"
                  outlined
                  type="textarea"
                  autogrow
                  label="Descrição para o site"
                />
              </div>
              <div class="col-12"><q-toggle v-model="model.site" label="Disponível no site" /></div>
              <div class="col-12">
                <q-toggle v-model="model.controlada" label="Marca controlada" />
              </div>
              <div class="col-12">
                <q-toggle v-model="model.abcignorar" label="Ignorar na curva ABC" />
              </div>
            </div>
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right" class="text-primary">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn flat label="Salvar" type="submit" :loading="saving" />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>
