<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import MGLayout from 'layouts/MGLayout.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import { formataData, formataDiaSemana } from '@components/formatters'
import { hoje, somaDias } from '@components/utils/datas'
import { useAuthStore } from 'src/stores'
import { escalaStore } from 'stores/escala'
import { pontoStore } from 'stores/ponto'
import {
  formataMinutos,
  minutosHorario,
  nomeCurto,
  segundaDaSemana,
  textoHorario,
  textoSemana,
} from 'src/utils/escala'
import {
  corSaldo,
  formataHora,
  formataSaldo,
  paraMinutos,
  situacaoPonto,
  textoPeriodo,
} from 'src/utils/ponto'
import { useUnidadeEscala } from 'src/composables/useUnidadeEscala'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import AbasUnidade from 'components/escala/AbasUnidade.vue'
import DialogDia from 'components/escala/DialogDia.vue'
import DialogDiaria from 'components/escala/DialogDiaria.vue'
import DialogHorarioLojaData from 'components/escala/DialogHorarioLojaData.vue'
import ReguaPonto from 'components/ponto/ReguaPonto.vue'
import ReguaHoras from 'components/ponto/ReguaHoras.vue'

// Escala e ponto — o dia (doc-10, TASK-316): uma aba por unidade e uma tabela só, o Ponto
// Diário: a régua de cada um com a escala no fundo e as batidas por cima, e as contas do
// dia (Trab., Saldo, Extra, Atraso) com os totais no cabeçalho. Quem folga, está afastado
// ou ainda não tem escala fica na linha do próprio setor. A barra abre a janela do dia
// (ou a diária); o nome, a tela do colaborador. O RH digita as batidas que faltam aqui.

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const user = useAuthStore()
const sEscala = escalaStore()
const sPonto = pontoStore()

// /escala/{codunidade}/{ano}/{mes}/{dia}/dia
const data = computed(() => `${route.params.ano}-${route.params.mes}-${route.params.dia}`)

const dados = computed(() => (sEscala.dia?.data === data.value ? sEscala.dia : null))

const { codunidade, unidade, escolher, rotaMes, rotaSemana, rotaDia } = useUnidadeEscala(
  () => dados.value?.unidades,
  'dia',
  data,
)

// o período do RH do dia, para a trilha e a situação do ponto
const periodo = computed(
  () => (sPonto.periodos || []).find((p) => p.codperiodo === dados.value?.codperiodo) || null,
)

const titulo = computed(() => {
  const dia = formataDiaSemana(data.value, false)
  return `${dia.charAt(0).toUpperCase()}${dia.slice(1)}, ${formataData(data.value, 0)}`
})

const anterior = computed(() => rotaDia(somaDias(data.value, -1)))
const proximo = computed(() => rotaDia(somaDias(data.value, 1)))
// sem seta de voltar: a trilha sobe para a semana e o mês (TASK-362)
const trilha = computed(() => [
  {
    label: textoPeriodo(periodo.value) || 'Período',
    to: rotaMes(dados.value?.codperiodo),
  },
  {
    label: `Semana de ${textoSemana(segundaDaSemana(data.value))}`,
    to: rotaSemana(segundaDaSemana(data.value)),
  },
])
const subtitulo = computed(() =>
  [dados.value?.feriado, situacaoPonto(periodo.value)].filter(Boolean).join(' · '),
)

const carregar = () => sEscala.carregarDia(data.value)

// --- ir para o dia ---

const irPara = ref(null)
const irParaDia = () => {
  if (irPara.value) router.push(rotaDia(irPara.value))
}

// --- agora ---

// minutos do dia agora: o dia que passou é inteiro passado, o futuro ainda não começou
const relogio = ref(new Date())
let timer = null
const agora = computed(() => {
  if (data.value < hoje()) return 1440
  if (data.value > hoje()) return -1
  return relogio.value.getHours() * 60 + relogio.value.getMinutes()
})

// --- a régua ---

const pessoasDaAba = computed(() => (unidade.value?.setores || []).flatMap((s) => s.pessoas))

// As batidas que valem, em minutos: as da apuração ou, sem ela, as horas do relógio
const minutosBatidas = (p) =>
  p.ponto
    ? p.ponto.batidas.filter((b) => b.tipo === 'E' || b.tipo === 'S').map((b) => b.min)
    : (p.batidas || []).map(paraMinutos)

// Da hora cheia do primeiro horário à hora cheia depois do último, até a meia-noite
const limites = (minutos) => {
  if (!minutos.length) return null
  const ini = Math.floor(Math.min(...minutos) / 60)
  const fim = Math.min(24, Math.ceil(Math.max(...minutos) / 60))
  return { ini, fim: Math.max(fim, ini + 1) }
}

// O horário da loja no dia: o da data ou o padrão; fechada, vazio
const horarioLoja = computed(() => unidade.value?.loja?.horario || [])

// O previsto na escala e o horário da loja; a régua cresce para caber a batida fora deles
const faixa = computed(
  () =>
    limites([
      ...horarioLoja.value.flat().map(paraMinutos),
      ...pessoasDaAba.value.flatMap((p) => p.trechos.flat().map(paraMinutos)),
      ...pessoasDaAba.value.flatMap(minutosBatidas),
    ]) || { ini: 7, fim: 20 },
)

const horas = computed(() => {
  const lista = []
  for (let h = faixa.value.ini; h < faixa.value.fim; h++) lista.push(h)
  return lista
})

// Quantos estão na unidade no meio de cada hora; fora do previsto da unidade, nada
// (a régua cresce para caber a batida, mas a loja que fecha às 18h não fica com 0 até as 22h)
const naLoja = computed(() => {
  const pessoas = pessoasDaAba.value
  const prevista = limites(pessoas.flatMap((p) => p.trechos.flat().map(paraMinutos)))
  return horas.value.map((h) => {
    if (!prevista || h < prevista.ini || h >= prevista.fim) return null
    const meio = h * 60 + 30
    return pessoas.filter((p) =>
      p.trechos.some(([a, b]) => paraMinutos(a) <= meio && paraMinutos(b) > meio),
    ).length
  })
})

// A barra da loja, na mesma escala da régua
const larguraLoja = ref(0)
const posicao = (minutos) =>
  ((minutos - faixa.value.ini * 60) / ((faixa.value.fim - faixa.value.ini) * 60)) * 100
const estiloLoja = ([ini, fim]) => {
  const a = posicao(paraMinutos(ini))
  const b = posicao(paraMinutos(fim))
  return { left: `${a}%`, width: `${b - a}%`, top: '4px', height: '22px', lineHeight: '22px' }
}
const textoLoja = ([ini, fim]) => {
  if (!larguraLoja.value) return `${ini}–${fim}`
  const px =
    ((paraMinutos(fim) - paraMinutos(ini)) / ((faixa.value.fim - faixa.value.ini) * 60)) *
    larguraLoja.value
  if (px >= 86) return `${ini}–${fim}`
  if (px >= 40) return ini
  return ''
}

// Folga, feriado, afastamento e sem escala: a barra inteira com o motivo
const textoBarra = (p) => p.afastamento || p.ausencia || null

const diariaExecutada = (p) => !!p.registro?.codtitulo

// --- o que o ponto achou, embaixo do nome ---

const impar = (p) => (p.ponto ? p.ponto.pendencias.includes('impar') : p.batidaimpar)

const trabalha = (p) => !p.ausencia && !p.afastamento && !p.diaria && p.trechos.length > 0

// Sem nenhuma batida no dia de trabalho que já começou
const semBatida = (p) =>
  trabalha(p) &&
  !minutosBatidas(p).length &&
  agora.value > Math.min(...p.trechos.map(([a]) => paraMinutos(a)))

const saldo = (p) => {
  if (!p.ponto) return null
  if (p.ponto.falta) return -p.ponto.carga
  return p.ponto.saldo
}

const foraDaCarga = (p) => !!p.ponto && !p.ponto.falta && !!p.ponto.saldo

const faltaDecidir = (p) => !!p.ponto?.pendencias.length

const TEXTO_PENDENCIA = {
  impar: 'Batida ímpar',
  compensacao: 'Paga ou Folga?',
  diaria: 'Diária com batida',
}

const textoPercentual = (pct) => {
  const n = Number(pct)
  if (n === 100) return 'inteira'
  if (n === 50) return 'meia'
  return `${n}%`
}

// A linha embaixo do nome: o que mais importa no dia; sem nada, o cargo
const ocorrencia = (p) => {
  if (p.afastamento) return { texto: p.afastamento, cls: 'text-purple-9' }
  if (p.diaria) {
    if (diariaExecutada(p)) {
      return {
        texto: `Diária executada, ${textoPercentual(p.registro.percentual)}`,
        cls: 'text-grey-8',
      }
    }
    if (agora.value >= 0) return { texto: 'Diária a executar', cls: 'text-orange-9', alerta: true }
    return null
  }
  if (p.ponto?.falta) return { texto: 'Falta', cls: 'text-negative' }
  if (semBatida(p)) return { texto: 'Sem batida', cls: 'text-negative' }
  if (impar(p)) return { texto: 'Batida ímpar', cls: 'text-orange-9', alerta: true }
  if (p.batidafolga) return { texto: 'Bateu na folga', cls: 'text-orange-9', alerta: true }
  const pend = (p.ponto?.pendencias || []).find((t) => t !== 'impar')
  if (pend) return { texto: TEXTO_PENDENCIA[pend] || pend, cls: 'text-orange-9', alerta: true }
  const incluida = (p.ponto?.batidas || []).find((b) => b.origem === 'I' && b.tipo !== 'D')
  if (incluida) return { texto: `Incluída: ${incluida.motivo}`, cls: 'text-grey-8' }
  if ((p.ponto?.batidas || []).some((b) => b.repetida)) {
    return { texto: 'Repetida excluída', cls: 'text-grey-8' }
  }
  if ((p.ponto?.batidas || []).some((b) => b.forcada === true)) {
    return { texto: 'Batida desconsiderada', cls: 'text-grey-8' }
  }
  return null
}

const classeLinha = (p) => {
  if (editando.value === chave(p)) return 'bg-yellow-1'
  if (p.afastamento) return 'bg-purple-1'
  if (p.ausencia === 'Folga' || p.ausencia === 'Feriado') return 'bg-green-1'
  return ''
}

// --- filtros ---

const FILTROS = [
  { value: 'todos', label: 'Todos', cor: 'grey-7', teste: () => true },
  { value: 'impar', label: 'Batida ímpar', cor: 'orange-8', teste: impar },
  {
    value: 'sem',
    label: 'Sem batida',
    cor: 'negative',
    teste: (p) => semBatida(p) || !!p.ponto?.falta,
  },
  { value: 'fora', label: 'Fora da carga', cor: 'grey-7', teste: foraDaCarga },
  { value: 'decidir', label: 'Falta decidir', cor: 'orange-8', teste: faltaDecidir },
]
const filtro = ref('todos')
const conta = (f) => pessoasDaAba.value.filter(f.teste).length
const testeFiltro = computed(() => FILTROS.find((f) => f.value === filtro.value).teste)
const setoresFiltrados = computed(() =>
  (unidade.value?.setores || [])
    .map((s) => ({ ...s, pessoas: s.pessoas.filter(testeFiltro.value) }))
    .filter((s) => s.pessoas.length),
)

// --- contas do dia e totais ---

// a carga que o ponto conta no dia; sem o ponto, a da escala
const cargaEscala = (p) => {
  if (p.diaria) return 0
  if (p.ponto) return p.ponto.carga || 0
  return trabalha(p) ? minutosHorario(p.trechos) : 0
}

const vazio = (m) => (m ? formataHora(m) : '')

// o atraso é chegou atrasado e saiu antes, as ocorrências que o RH não ignorou (TASK-375)
const atraso = (p) =>
  (p.ponto?.ocorrencias || [])
    .filter((o) => !o.ignorada && ['entrada', 'saida'].includes(o.ocorrencia))
    .reduce((t, o) => t + o.minutos, 0)

const totais = computed(() => {
  const t = { trab: 0, carga: 0, saldo: 0, extra: 0, atraso: 0 }
  for (const p of pessoasDaAba.value) {
    t.carga += cargaEscala(p)
    if (!p.ponto) continue
    t.trab += p.ponto.trabalhado || 0
    t.saldo += saldo(p) || 0
    t.extra += p.ponto.extra || 0
    t.atraso += atraso(p)
  }
  return t
})

// --- resumo, da unidade da aba ---

const nomes = (filtroNomes) => pessoasDaAba.value.filter(filtroNomes).map((p) => nomeCurto(p.nome))

const textoNomes = (lista) => {
  if (!lista.length) return 'ninguém'
  if (lista.length <= 3) return lista.join(', ').replace(/, ([^,]*)$/, ' e $1')
  return lista.slice(0, 2).join(', ') + ` e mais ${lista.length - 2}`
}

// O nome leva à tela do colaborador; o diarista sem cadastro de colaborador, à pessoa
const rotaNome = (p) => {
  const cod = p.codcolaborador || p.registro?.codcolaborador
  if (cod) {
    return {
      name: 'escalaColaborador',
      params: dados.value?.codperiodo
        ? { codcolaborador: cod, codperiodo: dados.value.codperiodo }
        : { codcolaborador: cod },
    }
  }
  return { name: 'pessoaView', params: { id: p.codpessoa } }
}

// --- digitação rápida de batidas (RH) ---

const rh = computed(() => user.temPermissao('Recursos Humanos'))
const ROTULOS = ['Ent 1', 'Saí 1', 'Ent 2', 'Saí 2', 'Ent 3', 'Saí 3']

const chave = (p) => (p.coddiaria ? `d${p.coddiaria}` : `c${p.codcolaborador}`)
const editavel = (p) => rh.value && !!p.ponto && !p.diaria && agora.value >= 0

const podeDigitar = computed(() => pessoasDaAba.value.some(editavel))
const digitando = ref(false)
const editando = ref(null)
const horasDigitadas = ref([])
const gravando = ref(false)
const campos = ref([])

const motivoPadrao = computed(() =>
  unidade.value?.temrelogio ? 'Esqueceu de bater' : 'Unidade sem relógio: lançado pelo RH',
)
const motivo = ref('')

// as batidas que já existem, na ordem; ficam só para leitura
const existentes = (p) =>
  (p.ponto?.batidas || [])
    .filter((b) => b.tipo === 'E' || b.tipo === 'S')
    .sort((a, b) => a.min - b.min)
    .map((b) => ({ hora: b.hora, incluida: b.origem === 'I' }))

const linhasEditaveis = computed(() =>
  setoresFiltrados.value.flatMap((s) => s.pessoas).filter(editavel),
)

const focaPrimeiroVazio = async () => {
  await nextTick()
  const i = horasDigitadas.value.findIndex((h, k) => !h && !campoExistente(k))
  campos.value[i >= 0 ? i : 0]?.focus()
}

const editar = (p) => {
  editando.value = chave(p)
  const ja = existentes(p)
  horasDigitadas.value = ROTULOS.map((_, i) => ja[i]?.hora || '')
  focaPrimeiroVazio()
}

const pessoaEditando = computed(
  () => pessoasDaAba.value.find((p) => chave(p) === editando.value) || null,
)
const campoExistente = (i) => !!pessoaEditando.value && i < existentes(pessoaEditando.value).length
const campoIncluido = (i) =>
  !!pessoaEditando.value && !!existentes(pessoaEditando.value)[i]?.incluida

const alternarDigitacao = () => {
  digitando.value = !digitando.value
  if (!digitando.value) {
    editando.value = null
    return
  }
  motivo.value = motivoPadrao.value
  const primeira = linhasEditaveis.value[0]
  if (primeira) editar(primeira)
}

const horaValida = (h) => /^([01]\d|2[0-3]):[0-5]\d$/.test(h)

// Enter: grava as horas novas da linha, uma a uma, como incluídas, e desce para a próxima.
// Antes das 5h a batida é da madrugada seguinte (a virada do dia do ponto).
const gravarLinha = async () => {
  const p = pessoaEditando.value
  if (!p || gravando.value) return
  const novas = horasDigitadas.value.filter((h, i) => h && !campoExistente(i))
  const erradas = novas.filter((h) => !horaValida(h))
  if (erradas.length) {
    $q.notify({ color: 'red-5', message: `Hora que não existe: ${erradas.join(', ')}` })
    return
  }
  if (!motivo.value.trim()) {
    $q.notify({ color: 'red-5', message: 'Diga o motivo das batidas digitadas' })
    return
  }
  gravando.value = true
  let ok = true
  for (const h of novas) {
    const dia = h < '05:00' ? somaDias(data.value, 1) : data.value
    const ret = await sPonto.incluirBatida(p.codcolaborador, `${dia} ${h}`, motivo.value.trim())
    if (!ret) {
      ok = false
      break
    }
  }
  gravando.value = false
  if (novas.length) await carregar()
  if (!ok) return
  const lista = linhasEditaveis.value
  const i = lista.findIndex((x) => chave(x) === chave(p))
  const proxima = lista[i + 1]
  if (proxima) editar(proxima)
  else {
    editando.value = null
    digitando.value = false
  }
}

// --- janelas ---

const dialogDia = ref(false)
const codcolaboradorAberto = ref(null)
const dialogDiaria = ref(false)
const diariaAberta = ref(null)
const inicialDiaria = ref({})

const abrir = (p) => {
  if (digitando.value && editavel(p)) {
    if (editando.value !== chave(p)) editar(p)
    return
  }
  if (p.diaria) {
    diariaAberta.value = p.registro
    dialogDiaria.value = true
    return
  }
  codcolaboradorAberto.value = p.codcolaborador
  dialogDia.value = true
}

const dialogLoja = ref(false)

const editarLoja = () => {
  if (unidade.value?.podeeditar) dialogLoja.value = true
}

const novaDiaria = (u) => {
  diariaAberta.value = null
  inicialDiaria.value = { data: data.value, codunidadenegocio: u.codunidadenegocio }
  dialogDiaria.value = true
}

watch(data, () => {
  digitando.value = false
  editando.value = null
  filtro.value = 'todos'
  carregar()
})
watch(codunidade, () => {
  digitando.value = false
  editando.value = null
})
onMounted(() => {
  carregar()
  sPonto.carregarPeriodos()
  timer = setInterval(() => (relogio.value = new Date()), 60000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Ponto e Escala</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <CabecalhoEscala
            :titulo="titulo"
            :trilha="trilha"
            :subtitulo="subtitulo"
            :anterior="anterior"
            :proximo="proximo"
          >
            <q-btn flat dense round size="sm" color="grey-7" icon="event">
              <q-tooltip>Ir para o dia</q-tooltip>
              <q-menu anchor="bottom right" self="top right" @before-show="irPara = data">
                <div class="row items-center no-wrap q-pa-md q-gutter-sm" style="width: 260px">
                  <MgInputData
                    v-model="irPara"
                    label="Ir para o dia"
                    class="col"
                    autofocus
                    @keyup.enter="irParaDia"
                  />
                  <q-btn v-close-popup flat color="primary" label="Ir" @click="irParaDia" />
                </div>
              </q-menu>
            </q-btn>
          </CabecalhoEscala>

          <div v-if="!dados && sEscala.carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <template v-else-if="dados">
            <AbasUnidade
              v-if="dados.unidades.length"
              :model-value="codunidade"
              :unidades="dados.unidades"
              @update:model-value="escolher"
            />

            <!-- RESUMO -->
            <div class="row q-col-gutter-md q-mb-md">
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Trabalham</div>
                  <div class="text-h6">{{ unidade?.trabalham || 0 }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoNomes(nomes((p) => !p.ausencia && !p.afastamento)) }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Folgam</div>
                  <div class="text-h6">{{ unidade?.folgam || 0 }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{
                      textoNomes(nomes((p) => p.ausencia === 'Folga' || p.ausencia === 'Feriado'))
                    }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Diárias</div>
                  <div class="text-h6">{{ unidade?.diarias || 0 }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ unidade?.diarias ? textoNomes(nomes((p) => p.diaria)) : 'nenhuma' }}
                  </div>
                </q-card>
              </div>
              <div class="col-xs-6 col-sm-3">
                <q-card bordered flat class="q-py-sm text-center full-height">
                  <div class="text-caption text-grey-7">Afastados</div>
                  <div class="text-h6">{{ unidade?.afastados || 0 }}</div>
                  <div class="text-caption text-grey-7 ellipsis q-px-sm">
                    {{ textoNomes(nomes((p) => p.afastamento)) }}
                  </div>
                </q-card>
              </div>
            </div>

            <MgEmptyState v-if="!dados.unidades.length" icon="event_busy">
              Ninguém na escala neste dia
            </MgEmptyState>

            <!-- A UNIDADE DA ABA: o Ponto Diário -->
            <q-card
              v-for="u in dados.unidades.filter((x) => x === unidade)"
              :key="u.codunidadenegocio"
              bordered
              flat
              class="q-mb-md"
            >
              <q-item-label header class="row items-center no-wrap">
                <span>
                  {{ u.descricao }}
                  <span class="text-caption text-grey-7 q-ml-sm">
                    {{ u.abre ? 'abre' : 'fechada' }} ·
                    <template v-if="u.semana?.status === 'P'">publicada</template>
                    <template v-else-if="u.semana?.status === 'R'">rascunho</template>
                    <template v-else>sem escala</template>
                  </span>
                </span>
                <q-space />
                <q-btn
                  v-if="podeDigitar"
                  flat
                  dense
                  round
                  size="sm"
                  :color="digitando ? 'primary' : 'grey-7'"
                  icon="keyboard"
                  @click="alternarDigitacao"
                >
                  <q-tooltip>{{ digitando ? 'Parar de digitar' : 'Digitar batidas' }}</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="u.podeeditar"
                  flat
                  dense
                  round
                  size="sm"
                  color="primary"
                  icon="add"
                  @click="novaDiaria(u)"
                >
                  <q-tooltip>Lançar diária</q-tooltip>
                </q-btn>
              </q-item-label>

              <div class="q-px-md q-pb-md">
                <!-- filtros -->
                <div class="row items-center q-mb-sm">
                  <q-chip
                    v-for="f in FILTROS"
                    :key="f.value"
                    clickable
                    :outline="filtro !== f.value"
                    :color="filtro === f.value ? 'primary' : 'grey-7'"
                    :text-color="filtro === f.value ? 'white' : 'grey-8'"
                    class="q-ml-none"
                    @click="filtro = f.value"
                  >
                    {{ f.label }}
                    <q-badge
                      v-if="conta(f)"
                      rounded
                      :color="filtro === f.value ? 'white' : f.cor"
                      :text-color="filtro === f.value ? 'primary' : 'white'"
                      class="q-ml-xs"
                      :label="conta(f)"
                    />
                  </q-chip>
                </div>

                <!-- digitação: o motivo das batidas digitadas -->
                <q-banner v-if="digitando" rounded class="bg-blue-1 text-grey-9 q-mb-sm">
                  <template #avatar><q-icon name="edit_note" color="primary" /></template>
                  Batida digitada entra como
                  <span class="text-primary text-italic">incluída</span>, com o motivo
                  <q-chip
                    square
                    clickable
                    color="white"
                    text-color="grey-9"
                    icon-right="arrow_drop_down"
                    class="q-mx-xs"
                  >
                    {{ motivo || 'diga o motivo' }}
                    <q-popup-edit v-slot="scope" v-model="motivo" auto-save>
                      <MgInput
                        v-model="scope.value"
                        label="Motivo"
                        maxlength="150"
                        autofocus
                        style="width: 300px"
                        @keyup.enter="scope.set"
                      />
                    </q-popup-edit>
                  </q-chip>
                  · <b>Enter</b> grava a linha e desce · <b>Tab</b> anda nas batidas
                </q-banner>

                <q-markup-table flat bordered separator="cell" class="q-mb-sm">
                  <thead>
                    <tr class="text-grey-7">
                      <th class="text-left" style="min-width: 160px">Colaborador</th>
                      <th style="min-width: 440px; width: 62%">
                        <ReguaHoras :ini="faixa.ini" :fim="faixa.fim" :contagens="naLoja" />
                      </th>
                      <th class="text-right">
                        <div class="text-caption">Trab.</div>
                        <div class="text-weight-medium text-grey-9">
                          {{ formataHora(totais.trab) }}
                        </div>
                        <div class="text-caption">{{ formataHora(totais.carga) }}</div>
                      </th>
                      <th class="text-right">
                        <div class="text-caption">Saldo</div>
                        <div class="text-weight-medium" :class="corSaldo(totais.saldo)">
                          {{ formataSaldo(totais.saldo) }}
                        </div>
                        <div class="text-caption">&nbsp;</div>
                      </th>
                      <th class="text-right">
                        <div class="text-caption">Extra</div>
                        <div class="text-weight-medium text-grey-9">
                          {{ formataHora(totais.extra) }}
                        </div>
                        <div class="text-caption">&nbsp;</div>
                      </th>
                      <th class="text-right">
                        <div class="text-caption">Atraso</div>
                        <div class="text-weight-medium text-grey-9">
                          {{ formataHora(totais.atraso) }}
                        </div>
                        <div class="text-caption">&nbsp;</div>
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <!-- o horário da loja no dia: o da data, o padrão ou fechada -->
                    <tr :class="u.podeeditar ? 'cursor-pointer' : ''" @click="editarLoja()">
                      <td>
                        <div class="text-weight-medium">Horário da unidade</div>
                        <div class="text-caption text-grey-7 ellipsis">
                          <template v-if="u.loja.especial">horário deste dia</template>
                          <template v-else-if="!u.abre">fechada</template>
                          <template v-else-if="u.loja.horario.length">horário padrão</template>
                          <template v-else>sem horário padrão</template>
                          <template v-if="u.loja.horario.length">
                            · {{ formataMinutos(minutosHorario(u.loja.horario)) }}
                          </template>
                        </div>
                      </td>
                      <td>
                        <div
                          class="relative-position bg-grey-1 rounded-borders"
                          style="height: 30px"
                        >
                          <q-resize-observer @resize="(t) => (larguraLoja = t.width)" />
                          <div
                            v-for="(t, i) in u.loja.horario"
                            :key="i"
                            class="absolute rounded-borders text-white text-caption text-center ellipsis"
                            :class="u.loja.especial ? 'bg-primary' : 'bg-grey-8'"
                            :style="estiloLoja(t)"
                          >
                            {{ textoLoja(t) }}
                          </div>
                          <div
                            v-if="!u.loja.horario.length"
                            class="absolute rounded-borders bg-grey-5 text-grey-9 text-caption text-center ellipsis"
                            :style="{
                              left: 0,
                              right: 0,
                              top: '4px',
                              height: '22px',
                              lineHeight: '22px',
                            }"
                          >
                            {{ u.abre ? 'Aberta, sem horário' : 'Fechada' }}
                          </div>
                          <q-tooltip v-if="u.loja.horario.length">
                            {{ textoHorario(u.loja.horario) }}
                          </q-tooltip>
                        </div>
                      </td>
                      <td colspan="4"></td>
                    </tr>

                    <template v-for="s in setoresFiltrados" :key="s.codsetor">
                      <tr>
                        <td colspan="6" class="text-weight-medium bg-grey-1">{{ s.setor }}</td>
                      </tr>
                      <tr
                        v-for="p in s.pessoas"
                        :key="chave(p)"
                        class="cursor-pointer"
                        :class="classeLinha(p)"
                        @click="abrir(p)"
                      >
                        <td style="max-width: 200px">
                          <div class="ellipsis">
                            <router-link :to="rotaNome(p)" class="text-primary" @click.stop>
                              {{ p.nome }}
                            </router-link>
                            <q-icon
                              v-if="p.alterada"
                              name="edit"
                              size="14px"
                              color="primary"
                              class="q-ml-xs"
                            >
                              <q-tooltip>Escala alterada</q-tooltip>
                            </q-icon>
                          </div>
                          <div class="text-caption ellipsis">
                            <template v-if="ocorrencia(p)">
                              <q-icon
                                v-if="ocorrencia(p).alerta"
                                name="warning"
                                color="orange-8"
                                size="14px"
                              />
                              <span :class="ocorrencia(p).cls">{{ ocorrencia(p).texto }}</span>
                            </template>
                            <span v-else class="text-grey-7">
                              {{ p.cargo }}
                              <template v-if="p.origem">· de {{ p.origem }}</template>
                            </span>
                            <q-icon
                              v-if="p.registro?.avisos.length"
                              name="warning"
                              color="orange-8"
                              size="14px"
                            >
                              <q-tooltip>
                                <div v-for="a in p.registro.avisos" :key="a">{{ a }}</div>
                              </q-tooltip>
                            </q-icon>
                          </div>
                        </td>
                        <td>
                          <ReguaPonto
                            :trechos="p.trechos"
                            :batidas="p.ponto ? p.ponto.batidas : p.batidas"
                            :ini="faixa.ini"
                            :fim="faixa.fim"
                            :agora="agora"
                            :texto="textoBarra(p)"
                            :diaria="
                              p.diaria ? (diariaExecutada(p) ? 'executada' : 'executar') : null
                            "
                          />
                          <div
                            v-if="editando === chave(p)"
                            class="row no-wrap q-gutter-xs q-mt-xs"
                            @click.stop
                          >
                            <MgInput
                              v-for="(r, i) in ROTULOS"
                              :key="i"
                              :ref="(el) => (campos[i] = el)"
                              v-model="horasDigitadas[i]"
                              :placeholder="r"
                              mask="##:##"
                              :readonly="campoExistente(i)"
                              :input-class="
                                'text-center ' +
                                (campoIncluido(i) || !campoExistente(i)
                                  ? 'text-primary text-italic'
                                  : '')
                              "
                              :disable="gravando"
                              style="width: 78px"
                              @keydown.enter.prevent="gravarLinha"
                            />
                          </div>
                        </td>
                        <td class="text-right">
                          <div>{{ p.ponto ? vazio(p.ponto.trabalhado) : '' }}</div>
                          <div class="text-caption text-grey-6">{{ vazio(cargaEscala(p)) }}</div>
                        </td>
                        <td class="text-right" :class="corSaldo(saldo(p))">
                          {{ saldo(p) ? formataSaldo(saldo(p)) : '' }}
                        </td>
                        <td class="text-right">{{ p.ponto ? vazio(p.ponto.extra) : '' }}</td>
                        <td class="text-right">{{ p.ponto ? vazio(atraso(p)) : '' }}</td>
                      </tr>
                    </template>
                    <tr v-if="!setoresFiltrados.length">
                      <td colspan="6" class="text-center text-grey-7">Ninguém neste filtro</td>
                    </tr>
                  </tbody>
                </q-markup-table>

                <div v-if="u.fora.length" class="text-body2 q-mb-sm">
                  <span class="text-grey-7">Em outra unidade:</span>
                  {{ u.fora.map((f) => `${nomeCurto(f.nome)}, no ${f.unidade}`).join('; ') }}
                </div>

                <div class="text-caption text-grey-7">
                  <span class="bg-blue-2 text-blue-10 q-px-xs">escala</span>
                  <span class="bg-blue-8 text-white q-px-xs q-ml-xs">batida</span>
                  <span class="bg-green-6 text-white q-px-xs q-ml-xs">passou da escala</span>
                  <span class="bg-red-5 text-white q-px-xs q-ml-xs">atraso ou falta</span>
                  <span class="bg-orange-4 q-px-xs q-ml-xs">falta a saída</span>
                  <span class="bg-grey-7 text-white q-px-xs q-ml-xs">diária a executar</span>
                  <span class="q-ml-sm"><span class="text-italic">12:00</span> digitada à mão</span>
                  <span class="q-ml-sm">
                    <q-icon name="edit" size="12px" color="primary" /> escala alterada
                  </span>
                  <span v-if="agora >= 0 && agora < 1440" class="q-ml-sm">
                    <span
                      class="bg-grey-10 q-mr-xs"
                      style="display: inline-block; width: 2px; height: 10px"
                    ></span
                    >agora
                  </span>
                  <br />
                  Toque na barra para abrir o dia (batidas e decisões) ou a diária; no nome, para
                  abrir o colaborador.
                </div>
              </div>
            </q-card>
          </template>
        </div>

        <DialogDia
          v-model="dialogDia"
          :codcolaborador="codcolaboradorAberto"
          :data="data"
          @alterou="carregar"
        />
        <DialogHorarioLojaData
          v-if="unidade"
          v-model="dialogLoja"
          :codunidadenegocio="unidade.codunidadenegocio"
          :data="data"
          :descricao="unidade.descricao"
          :loja="unidade.loja"
          @alterou="carregar"
        />
        <DialogDiaria
          v-model="dialogDiaria"
          :diaria="diariaAberta"
          :inicial="inicialDiaria"
          @alterou="carregar"
        />
      </q-page>
    </template>
  </MGLayout>
</template>
