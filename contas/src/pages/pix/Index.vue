<script setup>
// PIX em três colunas, cada uma com a sua paginação: cobranças ainda não pagas (Aguardando
// pagamento), PIX novos e PIX utilizados. Novo = PIX que ninguém usou num pagamento nem marcou
// (o "sem uso" da TASK-219): daqui se baixa títulos com ele (Receber Títulos), lança
// adiantamento com o valor dele ou marca como utilizado (já baixado antes do sistema pegar o PIX).
// O utilizado mostra o pagamento que o usou. Cada card recolhe (só o título, sem carregar mais):
// no celular, recolher os Novos deixa chegar aos Utilizados.
import { ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import { usePixStore } from 'src/stores/pixStore'
import { useAuthStore } from 'src/stores/auth'
import { notifyError, notifySuccess } from 'src/utils/notify'
import { contextoCobranca, FORMAS_ADIANTAMENTO } from 'src/utils/cobranca'
import MgAdiantamentoDialog from '@components/MgAdiantamentoDialog.vue'
import LogoPagamento from '@components/cobranca/LogoPagamento.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import PixRecebidoItem from 'src/components/pix/PixRecebidoItem.vue'
import PixDetalheDialog from 'src/components/pix/PixDetalheDialog.vue'
import { logo } from '@components/cobranca/logos.js'
import {
  formataCpf,
  formataCnpj,
  formataNumero,
  formataTimestamp,
  tempoRelativo,
} from '@components/formatters'

const $q = useQuasar()
const store = usePixStore()
const auth = useAuthStore()

// logo do banco do portador; banco sem logo, o do PIX
const logoBanco = (item) => logo(`/bancos/${item.codbanco}.svg`) ?? logo('/bancos/pix.svg')
const origemQr = (item) => [item.usuariocobranca, item.pdv].filter(Boolean).join(' · ')

// janela de detalhes: clique na linha. As ações do PIX novo ficam nela
const dialogDetalhe = ref(false)
const itemDetalhe = ref(null)
const abrirDetalhe = (item) => {
  itemDetalhe.value = item
  dialogDetalhe.value = true
}
const adiantamentoDoDetalhe = (item) => {
  dialogDetalhe.value = false
  abrirAdiantamento(item)
}

const descricaoPix = (pix) =>
  [`PIX de R$ ${formataNumero(pix.valor)}`, pix.nome, pix.portador, formataTimestamp(pix.horario)]
    .filter(Boolean)
    .join(' · ')

// adiantamento com o PIX inteiro, para a pessoa do CPF/CNPJ do pagador (quando cadastrada)
const dialogAdiantamento = ref(false)
const pixAdiantamento = ref(null)
const abrirAdiantamento = async (item) => {
  try {
    const pix = await store.carregarUso(item.codpix)
    if (pix.utilizacao) {
      notifyError('Este PIX já foi utilizado.')
      return
    }
    pixAdiantamento.value = {
      codpix: pix.codpix,
      valor: pix.valor,
      descricao: descricaoPix(pix),
      codpessoa: pix.codpessoa,
    }
    dialogAdiantamento.value = true
  } catch (error) {
    notifyError(error, 'Erro ao carregar o PIX')
  }
}
// o diálogo já avisa que lançou
const adiantamentoLancado = () => store.carregarUso(pixAdiantamento.value.codpix)

const marcar = (item) => {
  $q.dialog({
    title: 'Marcar como utilizado',
    message: `${descricaoPix(item)}: já foi baixado fora daqui?`,
    cancel: true,
  }).onOk(async () => {
    try {
      await store.marcar(item.codpix)
      dialogDetalhe.value = false
      notifySuccess('PIX marcado como utilizado!')
    } catch (error) {
      notifyError(error, 'Erro ao marcar o PIX')
    }
  })
}

const desmarcar = (item) => {
  $q.dialog({
    title: 'Desmarcar',
    message: `${descricaoPix(item)} volta para os Novos.`,
    cancel: true,
  }).onOk(async () => {
    try {
      await store.desmarcar(item.codpix)
      notifySuccess('PIX desmarcado!')
    } catch (error) {
      notifyError(error, 'Erro ao desmarcar o PIX')
    }
  })
}

// Dialog consultar PIX
const dialogConsulta = ref(false)
const portadoresConsulta = ref([])
let consultaCancelada = false

const consultaFinalizada = computed(
  () =>
    portadoresConsulta.value.length > 0 &&
    portadoresConsulta.value.every((p) => p.concluido || p.erro),
)

// totalizador do título: quantos já vieram, com + quando ainda há mais para carregar (sem contar
// o total no servidor)
const contador = (chave) => {
  const lista = store.listas[chave]
  return lista.items.length + (lista.hasMore ? '+' : '')
}

// o marcador do fim da lista do card apareceu na tela: carrega a próxima página dele. O marcador
// renasce a cada página (:key), e assim confere de novo se ainda está à vista. Lista vazia é a
// carga inicial (ou a recarga), que já está buscando
const carregarMais = (entry, chave) => {
  if (entry.isIntersecting && store.listas[chave].items.length > 0) {
    store.fetchLista(chave)
  }
}

// Consultar PIX
const refresh = async () => {
  consultaCancelada = false
  portadoresConsulta.value = []
  dialogConsulta.value = true

  try {
    const { data } = await api.get('v1/pix/portadores')
    portadoresConsulta.value = data.map((p) => ({
      codportador: p.codportador,
      portador: p.portador,
      consultando: true,
      concluido: false,
      erro: null,
      processados: 0,
      paginaAtual: 0,
      totalPaginas: null,
      progresso: 0,
    }))
  } catch (error) {
    dialogConsulta.value = false
    notifyError(error, 'Erro ao buscar portadores')
    return
  }

  await Promise.all(portadoresConsulta.value.map((p) => consultarPortador(p)))

  if (consultaCancelada) return

  if (!portadoresConsulta.value.some((p) => p.erro)) {
    dialogConsulta.value = false
  }

  store.fetchItems(true)
}

const consultarPortador = async (p) => {
  try {
    while (!consultaCancelada) {
      const { data: ret } = await api.post('v1/pix/' + p.codportador + '/consultar', {
        pagina: p.paginaAtual,
      })
      p.processados += (ret.pix || []).length

      const pag = ret.parametros?.paginacao ?? null
      if (pag) {
        p.totalPaginas = pag.quantidadeDePaginas
        p.progresso = (pag.paginaAtual + 1) / pag.quantidadeDePaginas
        if (pag.paginaAtual < pag.quantidadeDePaginas - 1) {
          p.paginaAtual = pag.paginaAtual + 1
        } else {
          break
        }
      } else {
        p.progresso = 1
        break
      }
    }
    p.concluido = true
    p.consultando = false
  } catch (error) {
    p.consultando = false
    p.progresso = 1
    p.erro = error.response?.data?.message || error.message
  }
}

const cancelarConsulta = () => {
  consultaCancelada = true
  dialogConsulta.value = false
  store.fetchItems(true)
}

onMounted(() => {
  store.fetchItems(true)
})
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <div class="row q-col-gutter-md">
        <!-- Cobranças ainda não pagas -->
        <div class="col-12 col-md-4">
          <q-card flat bordered>
            <q-item-label header class="row items-center no-wrap">
              Aguardando pagamento
              <q-badge
                v-if="store.listas.pendentes.items.length > 0 || !store.listas.pendentes.hasMore"
                rounded
                color="grey-6"
                :label="contador('pendentes')"
                class="q-ml-xs"
              />
              <q-space />
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                :icon="store.recolhidos.pendentes ? 'expand_more' : 'expand_less'"
                @click="store.alternar('pendentes')"
              >
                <q-tooltip>{{ store.recolhidos.pendentes ? 'Expandir' : 'Recolher' }}</q-tooltip>
              </q-btn>
            </q-item-label>
            <template v-if="!store.recolhidos.pendentes">
              <q-list v-if="store.listas.pendentes.items.length > 0" separator>
                <q-item
                  v-for="cob in store.listas.pendentes.items"
                  :key="cob.codpixcob"
                  clickable
                  class="bg-red-1"
                  @click="abrirDetalhe(cob)"
                >
                  <q-item-section avatar>
                    <LogoPagamento :logo="logoBanco(cob)" size="40px" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">
                      <q-icon name="qr_code" color="grey-7" />
                      {{ origemQr(cob) || 'QR Code' }}
                    </q-item-label>
                    <q-item-label v-if="cob.nome" caption class="ellipsis">
                      {{ cob.nome }}
                    </q-item-label>
                    <q-item-label v-if="cob.cpf || cob.cnpj" caption>
                      {{ formataCpf(cob.cpf) }}
                      {{ formataCnpj(cob.cnpj) }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side top>
                    <q-item-label class="text-red-9 text-weight-bold">
                      {{ formataNumero(cob.valor) }}
                    </q-item-label>
                    <q-item-label caption>
                      <q-tooltip>{{ formataTimestamp(cob.horario) }}</q-tooltip>
                      {{ tempoRelativo(cob.horario) }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
              <MgEmptyState v-else-if="!store.listas.pendentes.loading" plain icon="pix">
                Nenhuma cobrança pendente
              </MgEmptyState>
              <!-- marcador no fim da lista: aparecendo na tela, carrega mais deste card -->
              <div
                v-if="store.listas.pendentes.hasMore"
                :key="store.listas.pendentes.page"
                v-intersection="(entry) => carregarMais(entry, 'pendentes')"
                class="row justify-center q-py-md"
                style="min-height: 64px"
              >
                <q-spinner-dots v-if="store.listas.pendentes.loading" color="primary" size="32px" />
              </div>
            </template>
          </q-card>
        </div>

        <!-- Novos: PIX recebidos que ninguém usou -->
        <div class="col-12 col-md-4">
          <q-card flat bordered>
            <q-item-label header class="row items-center no-wrap">
              Novos
              <q-badge
                v-if="store.listas.semUso.items.length > 0 || !store.listas.semUso.hasMore"
                rounded
                color="grey-6"
                :label="contador('semUso')"
                class="q-ml-xs"
              />
              <q-space />
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                :icon="store.recolhidos.semUso ? 'expand_more' : 'expand_less'"
                @click="store.alternar('semUso')"
              >
                <q-tooltip>{{ store.recolhidos.semUso ? 'Expandir' : 'Recolher' }}</q-tooltip>
              </q-btn>
            </q-item-label>
            <template v-if="!store.recolhidos.semUso">
              <q-list v-if="store.listas.semUso.items.length > 0" separator>
                <PixRecebidoItem
                  v-for="item in store.listas.semUso.items"
                  :key="item.codpix"
                  :item="item"
                  @abrir="abrirDetalhe"
                />
              </q-list>
              <MgEmptyState v-else-if="!store.listas.semUso.loading" plain>
                Nenhum PIX novo
              </MgEmptyState>
              <!-- marcador no fim da lista: aparecendo na tela, carrega mais deste card -->
              <div
                v-if="store.listas.semUso.hasMore"
                :key="store.listas.semUso.page"
                v-intersection="(entry) => carregarMais(entry, 'semUso')"
                class="row justify-center q-py-md"
                style="min-height: 64px"
              >
                <q-spinner-dots v-if="store.listas.semUso.loading" color="primary" size="32px" />
              </div>
            </template>
          </q-card>
        </div>

        <!-- Utilizados: PIX recebidos já usados num pagamento ou marcados -->
        <div class="col-12 col-md-4">
          <q-card flat bordered>
            <q-item-label header class="row items-center no-wrap">
              Utilizados
              <q-badge
                v-if="store.listas.usados.items.length > 0 || !store.listas.usados.hasMore"
                rounded
                color="grey-6"
                :label="contador('usados')"
                class="q-ml-xs"
              />
              <q-space />
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                :icon="store.recolhidos.usados ? 'expand_more' : 'expand_less'"
                @click="store.alternar('usados')"
              >
                <q-tooltip>{{ store.recolhidos.usados ? 'Expandir' : 'Recolher' }}</q-tooltip>
              </q-btn>
            </q-item-label>
            <template v-if="!store.recolhidos.usados">
              <q-list v-if="store.listas.usados.items.length > 0" separator>
                <PixRecebidoItem
                  v-for="item in store.listas.usados.items"
                  :key="item.codpix"
                  :item="item"
                  @abrir="abrirDetalhe"
                />
              </q-list>
              <MgEmptyState v-else-if="!store.listas.usados.loading" plain>
                Nenhum PIX utilizado
              </MgEmptyState>
              <!-- marcador no fim da lista: aparecendo na tela, carrega mais deste card -->
              <div
                v-if="store.listas.usados.hasMore"
                :key="store.listas.usados.page"
                v-intersection="(entry) => carregarMais(entry, 'usados')"
                class="row justify-center q-py-md"
                style="min-height: 64px"
              >
                <q-spinner-dots v-if="store.listas.usados.loading" color="primary" size="32px" />
              </div>
            </template>
          </q-card>
        </div>
      </div>
    </div>

    <!-- FAB Refresh -->
    <q-page-sticky position="bottom-right" :offset="[18, 18]">
      <q-btn fab icon="refresh" color="primary" :disable="dialogConsulta" @click="refresh()">
        <q-tooltip>Consultar Pix nos bancos</q-tooltip>
      </q-btn>
    </q-page-sticky>

    <PixDetalheDialog
      v-model="dialogDetalhe"
      :item="itemDetalhe"
      @adiantamento="adiantamentoDoDetalhe"
      @marcar="marcar"
      @desmarcar="desmarcar"
    />

    <MgAdiantamentoDialog
      v-model="dialogAdiantamento"
      :formas="FORMAS_ADIANTAMENTO"
      :contexto="contextoCobranca"
      :finalizar="{ url: 'v1/titulo/adiantamento', extras: {} }"
      com-data
      com-filial
      :filial-padrao="auth.usuario?.codfilial ?? null"
      :pix="pixAdiantamento"
      @finalizado="adiantamentoLancado"
    />

    <!-- Dialog Consultar PIX -->
    <q-dialog v-model="dialogConsulta">
      <q-card bordered flat style="width: 500px; max-width: 90vw">
        <q-item-label header class="text-h6">Consultar PIX</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div v-for="p in portadoresConsulta" :key="p.codportador" class="q-mb-md">
            <div class="row items-center no-wrap q-mb-xs">
              <div class="col text-body2 ellipsis">{{ p.portador }}</div>
              <div class="col-auto q-ml-sm text-caption text-grey-7">
                <template v-if="p.erro">Erro</template>
                <template v-else-if="p.concluido">{{ p.processados }} pix</template>
                <template v-else-if="p.consultando">
                  Pg. {{ p.paginaAtual + 1 }}
                  <template v-if="p.totalPaginas"> / {{ p.totalPaginas }}</template>
                </template>
              </div>
            </div>
            <q-linear-progress
              :value="p.progresso"
              :color="p.erro ? 'red-5' : p.concluido ? 'green-5' : 'primary'"
              :indeterminate="p.consultando && p.totalPaginas === null"
              rounded
              size="8px"
            />
            <div v-if="p.erro" class="text-caption text-red q-mt-xs">{{ p.erro }}</div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn
            v-if="!consultaFinalizada"
            flat
            label="Cancelar"
            color="grey-8"
            tabindex="-1"
            @click="cancelarConsulta()"
          />
          <q-btn v-else flat label="Fechar" color="grey-8" @click="dialogConsulta = false" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>
