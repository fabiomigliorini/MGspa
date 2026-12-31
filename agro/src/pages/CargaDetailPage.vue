<script setup>
// Ficha do romaneio — SOMENTE LEITURA. Quem edita é o pátio (/carga/:uuid), que
// trabalha offline no Dexie; aqui é consulta do histórico, direto do servidor.
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import { formataTimestamp, tempoRelativo } from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import { sentidoMeta, ETAPA_META, fmtNumero, reboques } from 'src/utils/carga'
import { imprimirTicket, ticketDoServidor } from 'src/utils/ticket'
import { notifyError } from '@components/notify'
import { goBack } from '@components/goBack'
import { useCargaStore } from 'src/stores/carga'
import CargaEtapaProgresso from 'components/carga/CargaEtapaProgresso.vue'

const route = useRoute()
const router = useRouter()

// Volta para onde veio (listagem de romaneios ou card do talhão); aberto em aba
// nova ou por link direto, cai na listagem.
const voltar = () => goBack(router, { name: 'cargas' })
const $q = useQuasar()
const store = useCargaStore()

const carga = ref(null)
const carregando = ref(false)

const meta = computed(() => sentidoMeta(carga.value?.sentido))
const etapa = computed(() => ETAPA_META[carga.value?.etapa] || {})
// Relação aninhada dentro de um MODEL (não de um Resource) sai em minúsculo:
// `Safra` é PascalCase porque o CargaResource a expõe na mão, mas a `cultura`
// de dentro dela é serializada pelo Eloquent, que usa snake_case.
const cultura = computed(() => carga.value?.Safra?.cultura || null)
const pesosaca = computed(() => Number(cultura.value?.pesosaca) || 60)
const pontos = computed(() => carga.value?.CargaPontoS || [])
const origens = computed(() => pontos.value.filter((p) => p.papel === 'ORIGEM'))
const destinos = computed(() => pontos.value.filter((p) => p.papel === 'DESTINO'))
const classificacao = computed(() =>
  (carga.value?.classificacao || []).filter(
    (l) => l.leitura !== null && l.leitura !== undefined && l.leitura !== '',
  ),
)

const sacasLiquido = computed(() =>
  carga.value?.liquido != null ? Number(carga.value.liquido) / pesosaca.value : null,
)

function kgPonto(p) {
  return p.liquido != null ? `${fmtNumero(p.liquido)} kg` : ''
}

async function carregar(codcarga) {
  if (!codcarga) return
  carregando.value = true
  try {
    const { data } = await api.get(`v1/carga/${codcarga}`)
    // ATENÇÃO: esta resposta NÃO vem embrulhada em `data`, ao contrário da
    // maioria dos Resources. O JsonResource só embrulha quando o array ainda
    // não tem a chave do wrapper — e `data` é COLUNA da carga (chegada no
    // pátio). Ler `data.data` aqui devolveria o timestamp, não a carga.
    carga.value = data?.codcarga != null ? data : (data?.data ?? null)
  } catch (e) {
    notifyError(e)
  } finally {
    carregando.value = false
  }
}

function imprimir() {
  if (!carga.value) return
  if (!imprimirTicket(ticketDoServidor(carga.value))) {
    $q.notify({ type: 'warning', message: 'Permita pop-ups para imprimir o romaneio.' })
  }
}

// Abre o pátio com uma carga nova igual a este romaneio (cancelado inclusive).
// Só abre: nada é gravado até o Registrar da carga nova.
function duplicar() {
  if (!carga.value) return
  store.duplicar(carga.value)
  router.push({ name: 'carga', params: { uuid: 'nova' } })
}

// Recarrega ao navegar de um romaneio pro outro sem remontar a página.
watch(() => route.params.codcarga, carregar)
onMounted(() => carregar(route.params.codcarga))
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <div v-if="carregando && !carga" class="text-center q-pa-xl">
        <q-spinner color="primary" size="3em" />
      </div>

      <q-card v-else-if="!carga" flat bordered>
        <q-card-section class="text-center q-pa-xl text-grey-6">
          <q-icon name="search_off" size="4em" color="grey-4" />
          <div class="text-subtitle1 q-mt-md">Romaneio não encontrado</div>
          <q-btn
            flat
            color="primary"
            icon="arrow_back"
            label="Voltar"
            class="q-mt-md"
            @click="voltar"
          />
        </q-card-section>
      </q-card>

      <template v-else>
        <!-- Cabeçalho: sentido, nº, etapa, líquido e chegada; auditoria à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar :icon="meta.icon" :color="meta.color" text-color="white" />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">
                {{ meta.label }} <span class="text-grey-6">#{{ carga.codcarga }}</span>
              </div>
              <div class="text-caption text-grey-7 ellipsis">
                <q-badge :color="etapa.color" :label="etapa.label" />
                · {{ fmtNumero(carga.liquido) }} kg
                <template v-if="sacasLiquido !== null">
                  ({{ fmtNumero(sacasLiquido, 1) }} sacas de {{ pesosaca }} kg)
                </template>
              </div>
              <div class="text-caption text-grey-7">
                Chegada {{ formataTimestamp(carga.data) }} · {{ tempoRelativo(carga.data) }} ·
                {{ carga.Safra?.safra }} · {{ cultura?.cultura }}
              </div>
              <CargaEtapaProgresso :carga="carga" labels class="q-mt-sm" />
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <MgInfoCriacao :registro="carga" />
          </div>
        </div>

        <q-banner v-if="carga.inativo" rounded class="bg-red-1 text-red-10 q-mb-md">
          <template #avatar><q-icon name="block" color="negative" /></template>
          Romaneio cancelado em {{ formataTimestamp(carga.inativo) }}. Os pesos não entram no
          estoque.
        </q-banner>

        <div class="row q-col-gutter-md">
          <!-- PESAGEM -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Pesagem</q-item-label>
              <q-list>
                <q-item v-if="Number(carga.pbt) > 0">
                  <q-item-section avatar>
                    <q-icon name="local_shipping" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ fmtNumero(carga.pbt) }} kg</q-item-label>
                    <q-item-label caption>Peso bruto total</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="Number(carga.tara) > 0">
                  <q-item-section avatar>
                    <q-icon name="monitor_weight" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ fmtNumero(carga.tara) }} kg</q-item-label>
                    <q-item-label caption>Tara</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="Number(carga.bruto) > 0">
                  <q-item-section avatar>
                    <q-icon name="scale" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ fmtNumero(carga.bruto) }} kg</q-item-label>
                    <q-item-label caption>Bruto (carga)</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="Number(carga.desconto) > 0">
                  <q-item-section avatar>
                    <q-icon name="remove_circle_outline" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ fmtNumero(carga.desconto) }} kg</q-item-label>
                    <q-item-label caption>Desconto</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="grain" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="text-h6 text-primary">
                      {{ fmtNumero(carga.liquido) }} kg
                    </q-item-label>
                    <q-item-label caption>Líquido</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- CAMINHÃO -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Caminhão e motorista</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="local_shipping" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      {{ carga.placa || 'Sem placa' }}
                      <span v-if="reboques(carga)" class="text-grey-6">
                        / {{ reboques(carga) }}
                      </span>
                    </q-item-label>
                    <q-item-label caption>Caminhão</q-item-label>
                    <q-item-label v-if="carga.Veiculo?.veiculo" caption>
                      {{ carga.Veiculo.veiculo }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="person" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ carga.motorista || 'Não informado' }}</q-item-label>
                    <q-item-label caption>Motorista</q-item-label>
                    <q-item-label v-if="carga.PessoaMotorista" caption>
                      Cadastrado ·
                      {{ carga.PessoaMotorista.fantasia || carga.PessoaMotorista.pessoa }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- ORIGENS / DESTINOS -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Origem do grão</q-item-label>
              <q-list v-if="origens.length" separator>
                <q-item v-for="p in origens" :key="'o' + p.codcargaponto">
                  <q-item-section avatar>
                    <q-avatar icon="login" color="brown-5" text-color="white" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ p.rotulo || 'Não informada' }}</q-item-label>
                    <q-item-label caption>{{ kgPonto(p) }}</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
              <q-card-section v-else class="text-grey-7">Sem origem registrada</q-card-section>
            </q-card>
          </div>

          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Destino do grão</q-item-label>
              <q-list v-if="destinos.length" separator>
                <q-item v-for="p in destinos" :key="'d' + p.codcargaponto">
                  <q-item-section avatar>
                    <q-avatar icon="logout" color="teal-7" text-color="white" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ p.rotulo || 'Não informado' }}</q-item-label>
                    <q-item-label caption>{{ kgPonto(p) }}</q-item-label>
                    <q-item-label v-if="p.numeronf" caption>
                      NF {{ p.numeronf }}
                      <span v-if="p.valornf"> · R$ {{ fmtNumero(p.valornf, 2) }}</span>
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
              <q-card-section v-else class="text-grey-7">Sem destino registrado</q-card-section>
            </q-card>
          </div>

          <!-- CLASSIFICAÇÃO -->
          <div v-if="classificacao.length" class="col-12">
            <q-card flat bordered>
              <q-item-label header>Classificação</q-item-label>
              <q-markup-table flat>
                <thead>
                  <tr>
                    <th class="text-left">Parâmetro</th>
                    <th class="text-right">Leitura</th>
                    <th class="text-right">Tolerância</th>
                    <th class="text-right">Desconto</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="l in classificacao" :key="l.codcargaclassificacao">
                    <td class="text-left">
                      {{
                        l.ParametroClassificacao?.parametroclassificacao ||
                        `#${l.codparametroclassificacao}`
                      }}
                    </td>
                    <td class="text-right">{{ fmtNumero(l.leitura, 1) }} %</td>
                    <td class="text-right text-grey-6">
                      {{
                        l.ParametroClassificacao
                          ? fmtNumero(l.ParametroClassificacao.tolerancia, 1) + ' %'
                          : '—'
                      }}
                    </td>
                    <td class="text-right text-orange-9">{{ fmtNumero(l.desconto) }} kg</td>
                  </tr>
                </tbody>
              </q-markup-table>
            </q-card>
          </div>

          <!-- OBSERVAÇÃO -->
          <div v-if="carga.observacao" class="col-12">
            <q-card flat bordered>
              <q-item-label header>Observação</q-item-label>
              <q-card-section class="q-pt-none" style="white-space: pre-line">{{
                carga.observacao
              }}</q-card-section>
            </q-card>
          </div>
        </div>
      </template>
    </div>

    <q-page-sticky v-if="carga" position="bottom-right" :offset="[18, 18]">
      <div class="row items-center q-gutter-sm">
        <q-btn fab icon="content_copy" color="secondary" @click="duplicar">
          <q-tooltip>Duplicar romaneio</q-tooltip>
        </q-btn>
        <q-btn fab icon="print" color="primary" @click="imprimir">
          <q-tooltip>Imprimir romaneio</q-tooltip>
        </q-btn>
      </div>
    </q-page-sticky>
  </q-page>
</template>
