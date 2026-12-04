<script setup>
// Conta corrente da maquineta de parceiro (doc-4, "Itens de parceiro"): o que devemos ao parceiro
// por esta maquineta. Anda por períodos de acerto a acerto (TASK-305), em abas Ano → Mês → Período
// como no portador: cada corte fecha um período e o último fica em aberto, até hoje; sem status.
// Dividir põe um corte numa data (a régua com os lançamentos), Juntar apaga o corte do início do
// período. Cada lançamento cai no período pela data dele; Ajuste e Gerar título sugerem o fim do
// período da tela. Gerar título no período em aberto pergunta se encerra o período antes.
// O extrato: agrupado por dia, uma linha do tempo à esquerda e, à direita, o valor e o saldo
// corrente (no celular, o saldo embaixo do valor). Crédito = o borderô que cada caixa lançou (leva
// ao caixa, com a foto ou "sem borderô"); débito = o título a pagar gerado aqui (leva ao título,
// com a comissão e os outros); ajuste com observação. Na linha do ajuste e do título: alterar a
// data e cancelar (o borderô se cancela na tela do caixa; cancelar o débito do título estorna o
// título junto, que só se estorna por aqui).
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgInputData from '@components/MgInputData.vue'
import BorderoFotosDialog from '@components/caixa/BorderoFotosDialog.vue'
import AlterarDataDialog from '@components/portador/AlterarDataDialog.vue'
import {
  formataNumero,
  formataData,
  formataDataAbreviada,
  formataDataCompleta,
  formataHora,
  formataTimestamp,
  formataTimestampIso,
} from '@components/formatters'
import { agora, hoje } from '@components/utils/datas'
import { useCaixaItemStore } from 'src/stores/caixaItemStore'

const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez']

const router = useRouter()
const $q = useQuasar()
const store = useCaixaItemStore()
const { item, conta, contaCorte, salvando } = storeToRefs(store)

const periodo = computed(() => conta.value?.periodo ?? null)
const aberto = computed(() => !!periodo.value && !periodo.value.fim)

// ---- abas: Ano → Mês → Período (o período fica no mês do fim; o em aberto, no de hoje) ----
const periodos = computed(() => conta.value?.periodos ?? [])
const fimOuHoje = (p) => p.fim ?? hoje()
const ano = (p) => Number(fimOuHoje(p).slice(0, 4))
const mes = (p) => Number(fimOuHoje(p).slice(5, 7)) - 1
// o caminho, não o nome da rota: com o parâmetro opcional vazio (o período em aberto), a aba não
// se reconhece ativa
const para = (p) =>
  `/caixa-item/${item.value.codcaixaitem}` + (p.codcaixaitemcorte ? `/${p.codcaixaitemcorte}` : '')
// a aba de ano ou mês leva ao período da tela, se estiver nela; senão, ao último dela
const destino = (lista) =>
  para(lista.find((p) => p.codcaixaitemcorte === contaCorte.value) ?? lista[lista.length - 1])
const anos = computed(() =>
  [...new Set(periodos.value.map(ano))].reverse().map((a) => ({
    ano: a,
    to: destino(periodos.value.filter((p) => ano(p) === a)),
  })),
)
const doAno = computed(() =>
  periodo.value ? periodos.value.filter((p) => ano(p) === ano(periodo.value)) : [],
)
const meses = computed(() =>
  [...new Set(doAno.value.map(mes))].reverse().map((m) => ({
    mes: m,
    to: destino(doAno.value.filter((p) => mes(p) === m)),
  })),
)
const doMes = computed(() =>
  periodo.value ? doAno.value.filter((p) => mes(p) === mes(periodo.value)).reverse() : [],
)
const rotulo = (p) => (p.fim ? formataDataAbreviada(p.fim, 4) : 'aberto')

// ---- dividir: o corte escolhido na régua do período (do início ao fim; em aberto, até agora),
// com os lançamentos marcados. O campo de data e a régua andam juntos. `depois`: o Gerar título
// que pediu para encerrar o período em aberto antes ----
const dialogDividir = ref(false)
const ms = (d) => new Date(String(d).replace(' ', 'T')).getTime()
const reguaInicio = ref(0)
const reguaFim = ref(0)
const corteMs = ref(0)
const corteDividir = ref(null)
const depoisDividir = ref(null)
const linhasValendo = computed(() => (conta.value?.linhas ?? []).filter((l) => !l.cancelado))
const marcas = computed(() =>
  linhasValendo.value.map((l) => ({ value: ms(l.transacao), label: '', l })),
)
const dentro = (t) =>
  t > reguaInicio.value && (aberto.value ? t <= reguaFim.value : t < reguaFim.value)
const naRegua = () =>
  dentro(ms(corteDividir.value)) ||
  `Entre ${formataTimestamp(new Date(reguaInicio.value))} e ${formataTimestamp(new Date(reguaFim.value))}`

watch(corteMs, (t) => {
  if (dialogDividir.value) corteDividir.value = formataTimestampIso(new Date(t))
})
watch(corteDividir, (v) => {
  const t = ms(v)
  if (!isNaN(t) && dentro(t) && t !== corteMs.value) corteMs.value = t
})

// `sugestao`: o corte já escolhido (ms); sem ela, o meio do período
function prepararDividir(sugestao = null, depois = null) {
  const p = periodo.value
  const agoraMs = Math.floor(Date.now() / 1000) * 1000
  const primeira = linhasValendo.value[0]
  reguaFim.value = p.fim ? ms(p.fim) : agoraMs
  reguaInicio.value = p.inicio
    ? ms(p.inicio)
    : primeira
      ? Math.min(ms(primeira.transacao) - 1000, reguaFim.value - 1000)
      : reguaFim.value - 30 * 86400000
  const meio = Math.round((reguaInicio.value + reguaFim.value) / 2000) * 1000
  corteMs.value = sugestao !== null && dentro(sugestao) ? sugestao : meio
  corteDividir.value = formataTimestampIso(new Date(corteMs.value))
  depoisDividir.value = depois
  dialogDividir.value = true
}

// vai já para o período que termina no corte; o título só abre depois da troca de rota, que
// fecha os diálogos abertos
async function salvarDividir() {
  if (!(await store.dividirConta(formataTimestampIso(corteDividir.value)))) return
  dialogDividir.value = false
  await router.push(para(periodo.value))
  if (depoisDividir.value === 'titulo') store.abrirTitulo()
}

// ---- juntar ao anterior: apaga o corte do início deste período ----
function juntar() {
  $q.dialog({
    title: 'Juntar ao anterior',
    message: `Juntar este período ao que termina em ${formataTimestamp(periodo.value.inicio)}? O corte sai e os dois viram um só.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Juntar', color: 'primary', flat: true },
  }).onOk(() => store.juntarConta())
}

// ---- gerar título: no período em aberto, pergunta se encerra antes (o Dividir com o corte
// sugerido em hoje 00:00:00 ou no último lançamento, o que for mais novo); Não desiste ----
function gerarTitulo() {
  if (!aberto.value) {
    store.abrirTitulo()
    return
  }
  $q.dialog({
    title: 'Gerar título',
    message: 'Encerrar o período antes de gerar o título?',
    cancel: { label: 'Não', color: 'grey-8', flat: true },
    ok: { label: 'Sim, encerrar', color: 'primary', flat: true },
  }).onOk(() => {
    const ultima = linhasValendo.value.at(-1)
    const meiaNoite = ms(`${hoje()} 00:00:00`)
    prepararDividir(Math.max(meiaNoite, ultima ? ms(ultima.transacao) : 0), 'titulo')
  })
}

// os cancelados (riscados) só aparecem no toggle
const mostrarCancelados = ref(false)
const cancelados = computed(() => (conta.value?.linhas ?? []).filter((l) => l.cancelado).length)

// as linhas (já em ordem de transação) agrupadas por dia
// os lançamentos por dia, com o saldo do início (o corte anterior; no primeiro período, junto do
// primeiro lançamento) e o do fim (o corte; no em aberto, agora) como itens da timeline
const dias = computed(() => {
  if (!conta.value) return []
  const linhas = conta.value.linhas.filter((l) => !l.cancelado || mostrarCancelados.value)
  const p = periodo.value
  const inicio = {
    origem: 'S',
    codigo: 'inicio',
    texto: 'Saldo inicial',
    transacao: p?.inicio ?? linhas[0]?.transacao ?? p?.fim ?? agora(),
    saldo: conta.value.saldoanterior,
  }
  const fim = {
    origem: 'S',
    codigo: 'fim',
    texto: 'Saldo final',
    transacao: p?.fim ?? agora(),
    saldo: conta.value.saldofinal,
  }
  const ret = []
  for (const l of [inicio, ...linhas, fim]) {
    const data = formataData(l.transacao)
    if (ret.at(-1)?.data !== data) {
      const extenso = formataDataCompleta(l.transacao)
      ret.push({ data, titulo: extenso.charAt(0).toUpperCase() + extenso.slice(1), linhas: [] })
    }
    ret.at(-1).linhas.push(l)
  }
  return ret
})

const ICONE = { B: 'point_of_sale', T: 'request_quote', A: 'tune', S: 'account_balance_wallet' }

const temSaldoColuna = computed(() => $q.screen.gt.xs)

const link = (l) => {
  if (l.origem === 'B') {
    return {
      name: 'portador-detalhe',
      params: { codportador: l.codportador, codportadorperiodo: l.codportadorperiodo },
    }
  }
  if (l.origem === 'T') return { name: 'titulo-detalhe', params: { codtitulo: l.codtitulo } }
  return null
}
const corAvatar = (l) =>
  l.origem === 'S' ? 'grey-3' : l.cancelado ? 'grey-2' : l.valor < 0 ? 'red-1' : 'green-1'
const corIcone = (l) =>
  l.origem === 'S' ? 'grey-8' : l.cancelado ? 'grey-5' : l.valor < 0 ? 'red-8' : 'green-8'
const corValor = (l) =>
  l.cancelado ? 'text-strike text-grey-5' : l.valor < 0 ? 'text-red-8' : 'text-green-8'
const valor = (l) => (l.valor > 0 ? '+' : '') + formataNumero(l.valor)
const comSinal = (v) => (v > 0 ? '+' : '') + formataNumero(v)

const fotosDe = ref(null)
const dialogFotos = ref(false)
function abrirFotos(l) {
  fotosDe.value = l
  dialogFotos.value = true
}

// ---- editar a linha: a data do ajuste ou do título (o título a pagar muda junto) e o motivo do
// ajuste, no mesmo diálogo do portador ----
const editarDe = ref(null)
const dialogEditar = ref(false)
function abrirEditar(l) {
  editarDe.value = l
  dialogEditar.value = true
}
async function salvarEditar(dados) {
  if (!Object.keys(dados).length) {
    dialogEditar.value = false
    return
  }
  if (await store.editarAcerto(editarDe.value.codigo, dados)) dialogEditar.value = false
}

function cancelar(l) {
  $q.dialog({
    title: l.origem === 'T' ? 'Cancelar o débito e estornar o título' : 'Cancelar o ajuste',
    message: l.origem === 'T' ? `O título ${l.numero} será estornado junto. Motivo:` : 'Motivo:',
    prompt: {
      model: '',
      type: 'text',
      outlined: true,
      isValid: (v) => (v || '').trim().length >= 5,
    },
    cancel: { label: 'Voltar', color: 'grey-8', flat: true },
    ok: { label: 'Cancelar lançamento', color: 'negative', flat: true },
  }).onOk((j) => store.cancelarAcerto(l.codigo, j))
}
</script>

<template>
  <q-card flat bordered>
    <q-item-label header class="row items-center no-wrap">
      Conta corrente
      <q-space />
      <q-btn
        flat
        dense
        round
        size="sm"
        :disable="!cancelados"
        :color="mostrarCancelados ? 'primary' : 'grey-7'"
        :icon="mostrarCancelados ? 'visibility' : 'visibility_off'"
        @click="mostrarCancelados = !mostrarCancelados"
      >
        <q-tooltip>
          {{ mostrarCancelados ? 'Esconder os cancelados' : `Mostrar cancelados (${cancelados})` }}
        </q-tooltip>
      </q-btn>
      <template v-if="periodo">
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="call_split"
          @click="prepararDividir()"
        >
          <q-tooltip>Dividir numa data</q-tooltip>
        </q-btn>
        <q-btn
          v-if="periodo.inicio"
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="merge"
          @click="juntar"
        >
          <q-tooltip>Juntar ao anterior</q-tooltip>
        </q-btn>
      </template>
      <q-btn flat dense round size="sm" color="grey-7" icon="tune" @click="store.abrirAjuste()">
        <q-tooltip>Ajuste</q-tooltip>
      </q-btn>
      <q-btn flat dense round size="sm" color="grey-7" icon="request_quote" @click="gerarTitulo">
        <q-tooltip>Gerar título a pagar</q-tooltip>
      </q-btn>
    </q-item-label>

    <!-- abas: ano → mês → período -->
    <template v-if="periodo">
      <q-tabs
        align="left"
        outside-arrows
        mobile-arrows
        no-caps
        active-color="primary"
        indicator-color="primary"
        class="text-grey-8"
      >
        <q-route-tab v-for="a in anos" :key="a.ano" :to="a.to" exact :label="String(a.ano)" />
      </q-tabs>
      <q-separator />
      <q-tabs
        align="left"
        outside-arrows
        mobile-arrows
        no-caps
        active-color="primary"
        indicator-color="primary"
        class="text-grey-8"
      >
        <q-route-tab v-for="m in meses" :key="m.mes" :to="m.to" exact :label="MESES[m.mes]" />
      </q-tabs>
      <q-separator />
      <q-tabs
        align="left"
        outside-arrows
        mobile-arrows
        no-caps
        active-color="primary"
        indicator-color="primary"
        class="text-grey-8"
      >
        <q-route-tab v-for="p in doMes" :key="p.codcaixaitemcorte ?? 'aberto'" :to="para(p)" exact>
          <div class="column items-center q-py-xs">
            <div class="text-weight-medium">{{ rotulo(p) }}</div>
            <div class="text-caption">R$ {{ formataNumero(p.saldo) }}</div>
          </div>
        </q-route-tab>
      </q-tabs>
      <q-separator />
    </template>

    <q-card-section v-if="conta">
      <!-- cabeçalho das colunas: o mesmo esqueleto da linha, para alinhar -->
      <div v-if="temSaldoColuna" class="row no-wrap text-caption text-grey-7">
        <div style="width: 92px" />
        <div class="col row no-wrap q-px-sm">
          <div class="col" />
          <div class="text-right q-pl-md" style="width: 112px">Valor</div>
          <div class="text-right q-pl-md" style="width: 112px">Saldo</div>
        </div>
      </div>
      <div v-for="dia in dias" :key="dia.data" class="q-mt-sm">
        <div class="text-caption text-weight-bold text-grey-8 q-py-xs">{{ dia.titulo }}</div>

        <div v-for="(l, i) in dia.linhas" :key="`${l.origem}${l.codigo}`" class="row no-wrap">
          <!-- hora -->
          <div
            class="row items-center justify-end text-caption text-grey-7 q-pr-sm"
            style="width: 48px; height: 56px"
          >
            {{ formataHora(l.transacao) }}
          </div>

          <!-- trilho: o ícone da origem, ligado ao anterior e ao próximo do dia -->
          <div class="column items-center no-wrap" style="width: 36px">
            <div style="width: 2px; height: 10px" :class="i ? 'bg-grey-3' : ''" />
            <q-avatar
              size="36px"
              font-size="20px"
              :color="corAvatar(l)"
              :text-color="corIcone(l)"
              :icon="ICONE[l.origem]"
            />
            <div
              class="col"
              style="width: 2px; min-height: 10px"
              :class="i < dia.linhas.length - 1 ? 'bg-grey-3' : ''"
            />
          </div>

          <!-- o lançamento -->
          <q-item
            :clickable="!!link(l)"
            :to="link(l)"
            class="col rounded-borders q-px-sm q-ml-sm q-mb-xs"
            style="min-height: 56px"
          >
            <q-item-section>
              <q-item-label
                :class="
                  l.origem === 'S'
                    ? 'text-weight-bold'
                    : l.cancelado
                      ? 'text-strike text-grey-6'
                      : ''
                "
              >
                {{ l.texto }}
              </q-item-label>
              <q-item-label
                v-if="l.origem === 'T' && (l.comissao || l.outros)"
                caption
                class="text-grey-8"
              >
                Título de {{ formataNumero(l.titulovalor) }}
                <template v-if="l.comissao"> · comissão {{ formataNumero(l.comissao) }}</template>
                <template v-if="l.outros">
                  · {{ l.outrosdescricao }} {{ comSinal(l.outros) }}
                </template>
              </q-item-label>
              <q-item-label v-if="l.origem !== 'S'" caption class="row items-center q-gutter-x-xs">
                <span v-if="l.observacoes">{{ l.observacoes }}</span>
                <span v-if="l.usuariocriacao" class="text-grey-6">{{ l.usuariocriacao }}</span>
                <q-badge v-if="l.semBordero" color="orange-8" label="sem borderô" />
                <q-badge v-if="l.tituloestornado" color="grey-6" label="título estornado" />
                <q-badge
                  v-else-if="l.origem === 'T' && !l.cancelado && l.titulosaldo === 0"
                  color="green-7"
                  label="pago"
                />
                <q-badge v-if="l.cancelado" color="grey-5" label="cancelado" />
                <q-btn
                  v-if="l.fotos.length"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="photo_camera"
                  @click.stop.prevent="abrirFotos(l)"
                >
                  <q-tooltip>Ver a foto do borderô</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="l.podeEditar"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="edit"
                  @click.stop.prevent="abrirEditar(l)"
                >
                  <q-tooltip>Editar</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="l.podeCancelar"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="block"
                  @click.stop.prevent="cancelar(l)"
                >
                  <q-tooltip>Cancelar</q-tooltip>
                </q-btn>
              </q-item-label>
              <q-item-label v-if="l.cancelado && l.justificativa" caption class="text-grey-7">
                {{ l.justificativa }}
                <template v-if="l.usuariocancelamento"> · {{ l.usuariocancelamento }}</template>
              </q-item-label>
            </q-item-section>

            <q-item-section side :top="l.origem !== 'S'" style="width: 112px">
              <q-item-label v-if="l.origem === 'S'" class="text-weight-bold">
                {{ temSaldoColuna ? '' : formataNumero(l.saldo) }}
              </q-item-label>
              <q-item-label v-else class="text-weight-bold" :class="corValor(l)">
                {{ valor(l) }}
              </q-item-label>
              <q-item-label v-if="!temSaldoColuna && l.saldo !== null && l.origem !== 'S'" caption>
                saldo {{ formataNumero(l.saldo) }}
              </q-item-label>
            </q-item-section>

            <q-item-section v-if="temSaldoColuna" side :top="l.origem !== 'S'" style="width: 112px">
              <q-item-label
                :class="[
                  l.saldo < 0 ? 'text-red-8' : 'text-grey-8',
                  l.origem === 'S' ? 'text-weight-bold' : '',
                ]"
              >
                {{ l.saldo !== null ? formataNumero(l.saldo) : '' }}
              </q-item-label>
            </q-item-section>
          </q-item>
        </div>
      </div>
    </q-card-section>

    <!-- dividir: régua com os lançamentos e o corte -->
    <q-dialog v-model="dialogDividir">
      <q-card flat style="width: 600px; max-width: 95vw">
        <q-form @submit.prevent="salvarDividir">
          <q-item-label header class="text-h6">
            {{ depoisDividir === 'titulo' ? 'Encerrar o período' : 'Dividir' }}
          </q-item-label>
          <q-separator inset />
          <q-card-section class="text-caption text-grey-7 q-pb-none">
            O que for até o corte, inclusive, fica no período de antes; o que vier depois, no
            seguinte.
            <template v-if="depoisDividir === 'titulo'">
              Depois o título se gera no período encerrado.
            </template>
          </q-card-section>
          <q-card-section>
            <q-slider
              v-model="corteMs"
              :min="reguaInicio"
              :max="reguaFim"
              :step="1000"
              :marker-labels="marcas"
              label
              :label-value="formataTimestamp(new Date(corteMs))"
              color="primary"
            >
              <template #marker-label-group="{ markerList }">
                <div
                  v-for="m in markerList"
                  :key="m.index"
                  :class="m.classes"
                  :style="m.style"
                  class="cursor-pointer"
                  @click="corteMs = m.value"
                >
                  <q-icon
                    name="circle"
                    size="10px"
                    :color="marcas[m.index].l.valor < 0 ? 'red-8' : 'green-8'"
                  />
                  <q-tooltip>
                    {{ formataTimestamp(marcas[m.index].l.transacao) }} ·
                    {{ marcas[m.index].l.texto }} ·
                    {{ formataNumero(marcas[m.index].l.valor) }}
                  </q-tooltip>
                </div>
              </template>
            </q-slider>
            <div class="row justify-between text-caption text-grey-7 q-mb-md">
              <div>{{ formataTimestamp(new Date(reguaInicio)) }}</div>
              <div>{{ formataTimestamp(new Date(reguaFim)) }}</div>
            </div>
            <MgInputData
              v-model="corteDividir"
              type="timestamp"
              label="Corte"
              :rules="[(v) => !!v, naRegua]"
            />
          </q-card-section>
          <q-separator inset />
          <q-card-actions align="right">
            <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
            <q-btn
              flat
              color="primary"
              type="submit"
              :label="depoisDividir === 'titulo' ? 'Encerrar' : 'Dividir'"
              :loading="salvando"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <AlterarDataDialog
      v-model="dialogEditar"
      :data="editarDe?.transacao ?? null"
      :rotulo="editarDe?.origem === 'T' ? 'a data do título' : 'a data do ajuste'"
      :com-observacoes="editarDe?.origem === 'A'"
      :observacoes="editarDe?.observacoes ?? null"
      rotulo-observacoes="Motivo do ajuste"
      :salvando="salvando"
      @salvar="salvarEditar"
    />

    <BorderoFotosDialog
      v-model="dialogFotos"
      :codportadormovimento="fotosDe?.codigo ?? null"
      :fotos="fotosDe?.fotos ?? []"
    />
  </q-card>
</template>
