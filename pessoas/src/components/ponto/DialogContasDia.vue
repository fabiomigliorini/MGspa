<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { computed, ref, watch } from 'vue'
import { pontoStore } from 'stores/ponto'
import { formataTimestamp } from '@components/formatters'
import { efeitoSaldo, formataHora, formataSaldo, lerHoras, nomeTotalizador } from 'src/utils/ponto'

// As contas do dia, por cima da janela do dia (TASK-336): os totalizadores do ponto
// são a sugestão, e o RH diz quais valem, quantos precisar. Os do saldo (banco, hora
// extra por percentual da convenção, falta e atraso) têm que somar o saldo das
// batidas, a única recusa; os de fora do saldo (adicional noturno e intervalo não
// feito) o RH altera livre. Grava na hora; "Usar a sugestão" volta à conta do ponto.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codcolaborador: { type: Number, default: null },
  data: { type: String, default: null },
  // o dia apurado (PontoApuracaoService), com os totalizadores e a correcao
  dia: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue', 'gravou'])

const sPonto = pontoStore()

const corr = computed(() => props.dia?.correcao || null)

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

// a linha da janela: 'banco', 'extra:60', 'falta'… e as horas como o RH digita
const chave = (t) => (t.totalizador === 'extra' ? `extra:${t.percentual}` : t.totalizador)
const lerChave = (c) => {
  const [totalizador, percentual] = c.split(':')
  return { totalizador, percentual: percentual ?? null }
}
const DO_SALDO = ['banco', 'extra', 'falta', 'atraso']
const doSaldo = (c) => DO_SALDO.includes(lerChave(c).totalizador)

const form = ref({ saldo: [], parte: [] })

watch(
  () => props.modelValue,
  (v) => {
    if (!v || !props.dia) return
    const linhas = (props.dia.totalizadores || []).map((t) => ({
      chave: chave(t),
      horas: t.totalizador === 'banco' ? formataSaldo(t.minutos) : formataHora(t.minutos),
    }))
    form.value = {
      saldo: linhas.filter((l) => doSaldo(l.chave)),
      parte: linhas.filter((l) => !doSaldo(l.chave)),
    }
  },
)

const opcoesSaldo = computed(() => [
  { value: 'banco', label: 'Banco de horas' },
  ...(corr.value?.percentuais || []).map((p) => ({
    value: `extra:${p}`,
    label: `Hora extra ${p}%`,
  })),
  { value: 'falta', label: 'Falta' },
  { value: 'atraso', label: 'Atraso' },
])

const opcoesParte = [
  { value: 'noturno', label: 'Adicional noturno' },
  { value: 'intervalo', label: 'Intervalo não feito' },
]

const incluir = (grupo) => {
  form.value[grupo].push({ chave: grupo === 'saldo' ? 'banco' : 'noturno', horas: '' })
}

const tirar = (grupo, i) => {
  form.value[grupo].splice(i, 1)
}

// a linha preenchida vira totalizador; a vazia fica de fora
const totalizadores = computed(() =>
  [...form.value.saldo, ...form.value.parte]
    .filter((l) => l.chave && String(l.horas ?? '').trim() !== '')
    .map((l) => ({ ...lerChave(l.chave), minutos: lerHoras(l.horas) })),
)

const valido = computed(() =>
  totalizadores.value.every(
    (t) => t.minutos !== null && (t.totalizador === 'banco' || t.minutos >= 0),
  ),
)

const soma = computed(() => totalizadores.value.reduce((s, t) => s + efeitoSaldo(t), 0))

const bate = computed(() => valido.value && soma.value === corr.value?.alvo)

const textoSoma = computed(() => {
  if (!valido.value) return 'Confira as horas: 1:30, e -1:30 só no banco'
  const alvo = formataSaldo(corr.value.alvo)
  if (bate.value) return `Distribuído ${formataSaldo(soma.value)} de ${alvo}`
  return `Distribuído ${formataSaldo(soma.value)}: tem que dar ${alvo}`
})

// O ponto calculou: banco +2:24 · hora extra 60% 1:00 · adicional noturno 1:54
const textoSugestao = computed(() => {
  const s = corr.value?.sugestao || []
  const partes = s.map(
    (t) =>
      `${nomeTotalizador(t)} ${t.totalizador === 'banco' ? formataSaldo(t.minutos) : formataHora(t.minutos)}`,
  )
  return `O ponto calculou: ${partes.join(' · ') || 'nada'}`
})

const legenda = computed(() => {
  const d = props.dia
  if (!d) return ''
  const partes = [`Trabalhou ${formataHora(d.trabalhado)}`, `carga ${formataHora(d.carga)}`]
  if (d.interjornada) partes.push(`inclui ${formataHora(d.interjornada)} de interjornada`)
  if (!d.temBanco) partes.push('sem acordo de banco de horas')
  return partes.join(' · ')
})

const gravar = async () => {
  if (!bate.value) return
  const ok = await sPonto.corrigirContas(props.codcolaborador, props.data, totalizadores.value)
  if (!ok) return
  emit('gravou')
  aberto.value = false
}

const usarSugestao = async () => {
  if (!(await sPonto.desfazerCorrecao(props.codcolaborador, props.data))) return
  emit('gravou')
  aberto.value = false
}

const horasValidas = (v) => lerHoras(v) !== null || 'Horas como 1:30'
const semSinal = (v) => (lerHoras(v) ?? 0) >= 0 || 'Sem sinal'
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card v-if="dia && corr" flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="gravar()">
        <q-item-label header class="text-h6 q-pb-none">
          Contas do dia · saldo {{ formataSaldo(corr.alvo) }}
        </q-item-label>
        <div class="text-caption text-grey-7 q-px-md q-pb-sm">{{ legenda }}</div>
        <q-separator inset />

        <div class="col scroll">
          <div v-if="corr.mudou" class="text-caption text-orange-8 q-px-md q-pt-md">
            As batidas mudaram depois da correção de {{ corr.usuario }}: corrija de novo
          </div>

          <!-- O SALDO VAI PARA: têm que somar o saldo das batidas -->
          <q-item-label header class="row items-center no-wrap q-py-sm q-pr-sm">
            <span class="col">O saldo vai para</span>
            <q-btn flat dense round size="sm" color="primary" icon="add" @click="incluir('saldo')">
              <q-tooltip>Incluir</q-tooltip>
            </q-btn>
          </q-item-label>
          <div class="q-px-md">
            <div
              v-for="(l, i) in form.saldo"
              :key="'s' + i"
              class="row q-col-gutter-sm items-start"
            >
              <div class="col">
                <MgSelect
                  v-model="l.chave"
                  :options="opcoesSaldo"
                  label="Totalizador"
                  emit-value
                  map-options
                />
              </div>
              <div class="col-3">
                <MgInput
                  v-model="l.horas"
                  label="Horas"
                  :rules="l.chave === 'banco' ? [horasValidas] : [horasValidas, semSinal]"
                />
              </div>
              <div class="col-auto q-pt-md">
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="close"
                  tabindex="-1"
                  @click="tirar('saldo', i)"
                >
                  <q-tooltip>Tirar</q-tooltip>
                </q-btn>
              </div>
            </div>
            <div class="text-caption q-pb-sm" :class="bate ? 'text-green-8' : 'text-negative'">
              {{ textoSoma }}
            </div>
          </div>

          <!-- À PARTE: não mexem no saldo -->
          <q-item-label header class="row items-center no-wrap q-py-sm q-pr-sm">
            <span class="col">À parte (não mexe no saldo)</span>
            <q-btn flat dense round size="sm" color="primary" icon="add" @click="incluir('parte')">
              <q-tooltip>Incluir</q-tooltip>
            </q-btn>
          </q-item-label>
          <div class="q-px-md">
            <div
              v-for="(l, i) in form.parte"
              :key="'p' + i"
              class="row q-col-gutter-sm items-start"
            >
              <div class="col">
                <MgSelect
                  v-model="l.chave"
                  :options="opcoesParte"
                  label="Totalizador"
                  emit-value
                  map-options
                />
              </div>
              <div class="col-3">
                <MgInput v-model="l.horas" label="Horas" :rules="[horasValidas, semSinal]" />
              </div>
              <div class="col-auto q-pt-md">
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="close"
                  tabindex="-1"
                  @click="tirar('parte', i)"
                >
                  <q-tooltip>Tirar</q-tooltip>
                </q-btn>
              </div>
            </div>
            <div v-if="!form.parte.length" class="text-caption text-grey-6 q-pb-sm">Nenhum</div>
          </div>

          <div class="text-caption text-grey-7 q-px-md q-pb-md">
            {{ textoSugestao }}
            <template v-if="corr.corrigida">
              · corrigido por {{ corr.usuario }} em {{ formataTimestamp(corr.alteracao) }}
            </template>
          </div>
        </div>

        <q-separator inset />
        <q-card-actions>
          <q-btn
            v-if="corr.corrigida || corr.mudou"
            flat
            label="Usar a sugestão"
            color="primary"
            :disable="sPonto.salvando"
            @click="usarSugestao()"
          />
          <q-space />
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" v-close-popup />
          <q-btn
            flat
            type="submit"
            label="Salvar"
            color="primary"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando || !bate"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
