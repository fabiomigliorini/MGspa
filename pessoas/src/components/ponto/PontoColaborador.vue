<script setup>
import { computed } from 'vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData, formataDiaSemana, formataTimestamp } from '@components/formatters'
import { formataMinutos, segundaDaSemana, textoSemana } from 'src/utils/escala'
import { classeBatida, formataSaldo, textoBatida, textoDiaPonto } from 'src/utils/ponto'

// O ponto do colaborador no mês (TASK-312), num componente só: o gerente e o RH
// abrem o dia para ajustar; o colaborador vê o mesmo, só leitura. Recebe o que a
// API devolve em GET v1/ponto/{ano}/{mes}/colaborador/{cod} (ou /ponto/meu).

const props = defineProps({
  ponto: { type: Object, required: true },
})

// dia: abrir a janela do dia; dsr: { semana, desconta } (desconta null desfaz);
// banco: a decisão do saldo negativo no fim do semestre, 'D', 'S' ou null (desfaz)
// ciente: abrir a assinatura do ciente do espelho (codpontociente)
const emit = defineEmits(['dia', 'dsr', 'banco', 'ciente'])

const totais = computed(() => props.ponto.totais)
const banco = computed(() => props.ponto.banco)

// No último mês do semestre: a sobra vai à folha, e a falta o gerente ou o RH decide
const fimSemestre = computed(
  () => !!banco.value?.fimsemestre && (banco.value.saldo !== 0 || !!banco.value.decisao),
)

const textoFimSemestre = computed(() => {
  const b = banco.value
  if (b.decisao?.desatualizada) return 'O saldo mudou depois da decisão: desfaça e decida de novo'
  if (b.decisao?.tipo === 'D') {
    return `Saldo negativo de ${formataSaldo(-b.decisao.minutos)} descontado na folha`
  }
  if (b.decisao?.tipo === 'S') {
    return `Saldo negativo de ${formataSaldo(b.decisao.minutos)} passa para o semestre seguinte`
  }
  if (b.saldo > 0) return `Sobra de ${formataSaldo(b.saldo)} vai à folha com 60%, e o banco zera`
  if (!b.encerrado) {
    return `Saldo negativo de ${formataSaldo(b.saldo)} até agora: decide depois de ${formataData(b.fim, 0)}`
  }
  return `Saldo negativo de ${formataSaldo(b.saldo)}: desconta na folha ou passa para o seguinte?`
})
const col = computed(() => props.ponto.colaborador)

// --- resumo ---

const pendenciasDoDia = (data) => props.ponto.pendencias.filter((p) => p.data === data)

const domingoFeriado = computed(() => totais.value.extra110 + totais.value.dobro)

// --- semanas de segunda a domingo, com os dias do mês do ponto ---

const semanas = computed(() => {
  const ret = []
  for (const d of props.ponto.dias) {
    const inicio = segundaDaSemana(d.data)
    let s = ret[ret.length - 1]
    if (!s || s.inicio !== inicio) {
      s = {
        inicio,
        info: props.ponto.semanas.find((x) => x.inicio === inicio) || null,
        dias: [],
      }
      ret.push(s)
    }
    s.dias.push(d)
  }
  return ret
})

const selosDsr = {
  desconta: { cor: 'negative', texto: 'DSR descontado' },
  mantem: { cor: 'grey-6', texto: 'DSR mantido' },
  pendente: { cor: 'orange-8', texto: 'DSR a decidir' },
}

const textoFaltasAtrasos = (info) => {
  if (!info) return ''
  const partes = []
  if (info.faltas) partes.push(info.faltas === 1 ? '1 falta' : `${info.faltas} faltas`)
  if (info.atrasos) partes.push(info.atrasos === 1 ? '1 atraso' : `${info.atrasos} atrasos`)
  return partes.join(' e ')
}

// --- o dia ---

const classeDia = (d) => {
  if (d.situacao === 'afastado') return 'bg-purple-1'
  if (['folga', 'feriado', 'domingo'].includes(d.situacao)) return 'bg-green-1'
  if (d.situacao === 'fora') return 'text-grey-5'
  return ''
}

// O que a apuração achou no dia: cada um com a cor que informa
const avisosDia = (d) => {
  const a = []
  for (const p of pendenciasDoDia(d.data)) a.push({ texto: p.texto, cor: 'text-negative' })
  if (d.falta) a.push({ texto: 'Falta', cor: 'text-negative' })
  if (d.atraso && !d.tolerancia) {
    a.push({ texto: `Atraso de ${formataMinutos(d.atraso)}`, cor: 'text-orange-9' })
  }
  if (d.tolerancia) a.push({ texto: 'Na tolerância', cor: 'text-grey-7' })
  if (d.indenizacao) {
    a.push({
      texto: `Almoço de ${formataMinutos(d.intervalo)}: indenização de ${formataMinutos(d.indenizacao)}`,
      cor: 'text-orange-9',
    })
  }
  if (d.interjornada) {
    a.push({
      texto: `Menos de 11 h de descanso: ${formataMinutos(d.interjornada)} de hora extra`,
      cor: 'text-orange-9',
    })
  }
  if (d.extra110) a.push({ texto: `Domingo a 110%: ${formataMinutos(d.extra110)}`, cor: '' })
  if (d.dobro) a.push({ texto: `Feriado em dobro: ${formataMinutos(d.dobro)}`, cor: '' })
  if (d.noturno) a.push({ texto: `Noturno ${formataMinutos(d.noturno)}`, cor: 'text-grey-7' })
  if (d.abonado) a.push({ texto: `Abonado ${formataMinutos(d.abonado)}`, cor: 'text-grey-7' })
  if (d.amamentacao) {
    a.push({ texto: `Amamentação ${formataMinutos(d.amamentacao)}`, cor: 'text-grey-7' })
  }
  for (const v of d.avisos)
    a.push({ texto: v.texto, cor: v.alerta ? 'text-negative' : 'text-grey-7' })
  return a
}

const semBatida = (d) => {
  if (d.futuro || d.situacao === 'fora') return ''
  if (d.hoje) return 'Ainda sem batida'
  return 'Sem batida'
}

const classeSaldo = (s) => {
  if (!s) return 'text-grey-7'
  return s > 0 ? 'text-positive' : 'text-negative'
}

// Para onde foi o saldo do dia
const destinoSaldo = (d) => {
  if (!d.saldo) return ''
  if (d.extra110 || d.dobro) return 'Pago como domingo ou feriado'
  if (d.banco) return 'Vai para o banco de horas'
  if (d.saldo > 0) return 'Hora extra 60%'
  return 'Desconta na folha'
}

// O dia fora (antes do início do ponto, fora do contrato) não tem o que ajustar
const abrir = (d) => {
  if (props.ponto.ajusta && d.situacao !== 'fora') emit('dia', d)
}

const abrirPendencia = (p) => {
  const d = props.ponto.dias.find((x) => x.data === p.data)
  if (d) abrir(d)
}
</script>

<template>
  <div>
    <!-- RESUMO -->
    <div class="row q-col-gutter-md q-mb-md">
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Trabalhado</div>
          <div class="text-h6">{{ formataMinutos(totais.trabalhado) }}</div>
          <div class="text-caption text-grey-7">de {{ formataMinutos(totais.carga) }} de carga</div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Banco no semestre</div>
          <div class="text-h6" :class="classeSaldo(banco?.saldo)">
            {{ formataSaldo(banco?.saldo ?? 0) }}
          </div>
          <div class="text-caption text-grey-7">
            <template v-if="col.bancohoras || banco?.saldo">
              {{ formataSaldo(totais.banco) }} no mês · desde {{ formataData(banco?.inicio, 0) }}
            </template>
            <template v-else>sem acordo de banco</template>
          </div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Hora extra 60%</div>
          <div class="text-h6">{{ formataMinutos(totais.extra60) }}</div>
          <div class="text-caption text-grey-7">
            {{
              totais.interjornada
                ? `${formataMinutos(totais.interjornada)} de interjornada`
                : 'no mês'
            }}
          </div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Domingo e feriado</div>
          <div class="text-h6">{{ formataMinutos(domingoFeriado) }}</div>
          <div class="text-caption text-grey-7">
            {{ formataMinutos(totais.extra110) }} a 110% · {{ formataMinutos(totais.dobro) }} em
            dobro
          </div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Faltas</div>
          <div class="text-h6" :class="totais.faltas ? 'text-negative' : ''">
            {{ totais.faltas }}
          </div>
          <div class="text-caption text-grey-7">
            {{ totais.dsr === 1 ? '1 DSR descontado' : `${totais.dsr} DSR descontados` }}
          </div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Atrasos</div>
          <div class="text-h6" :class="totais.atrasofolha ? 'text-negative' : ''">
            {{ formataMinutos(totais.atrasofolha) }}
          </div>
          <div class="text-caption text-grey-7">a descontar na folha</div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Adicional noturno</div>
          <div class="text-h6">{{ formataMinutos(totais.noturno) }}</div>
          <div class="text-caption text-grey-7">das 22h às 5h, hora reduzida</div>
        </q-card>
      </div>
      <div class="col-xs-6 col-sm-3">
        <q-card bordered flat class="q-py-sm text-center full-height">
          <div class="text-caption text-grey-7">Almoço curto</div>
          <div class="text-h6">{{ formataMinutos(totais.indenizacao) }}</div>
          <div class="text-caption text-grey-7">de indenização</div>
        </q-card>
      </div>
    </div>

    <!-- FIM DO SEMESTRE DO BANCO -->
    <q-card v-if="fimSemestre" bordered flat class="q-mb-md">
      <q-item>
        <q-item-section avatar>
          <q-icon name="savings" :color="banco.pendente ? 'orange-8' : 'grey-6'" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ textoFimSemestre }}</q-item-label>
          <q-item-label caption>
            Fim do semestre do banco, de {{ formataData(banco.inicio, 0) }} a
            {{ formataData(banco.fim, 0) }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <div
        v-if="ponto.ajusta && (banco.decisao || (banco.encerrado && banco.saldo < 0))"
        class="row justify-end q-px-md q-pb-sm q-gutter-sm"
      >
        <q-btn
          v-if="banco.decisao"
          flat
          dense
          no-caps
          label="Desfazer"
          color="grey-7"
          @click="emit('banco', null)"
        />
        <template v-else>
          <q-btn
            flat
            dense
            no-caps
            label="Desconta na folha"
            color="negative"
            @click="emit('banco', 'D')"
          />
          <q-btn
            flat
            dense
            no-caps
            label="Passa para o seguinte"
            color="primary"
            @click="emit('banco', 'S')"
          />
        </template>
      </div>
    </q-card>

    <!-- CIENTE DO ESPELHO: pedido quando o mês fecha -->
    <q-card v-if="ponto.ciente" bordered flat class="q-mb-md">
      <q-item clickable @click="emit('ciente', ponto.ciente.codpontociente)">
        <q-item-section avatar>
          <q-icon
            :name="ponto.ciente.assinado ? 'check' : 'draw'"
            :color="ponto.ciente.assinado ? 'green-6' : 'orange-8'"
          />
        </q-item-section>
        <q-item-section>
          <q-item-label v-if="ponto.ciente.assinado">
            Assinado em {{ formataTimestamp(ponto.ciente.assinado) }}
          </q-item-label>
          <q-item-label v-else>Falta assinar</q-item-label>
          <q-item-label caption>Ciente do espelho do mês</q-item-label>
        </q-item-section>
        <q-item-section side v-if="!ponto.ciente.assinado">
          <q-btn unelevated no-caps size="sm" color="orange-8" icon="draw" label="Assinar" />
        </q-item-section>
      </q-item>
    </q-card>

    <!-- PENDÊNCIAS: o mês só fecha sem elas -->
    <q-card v-if="ponto.pendencias.length" bordered flat class="q-mb-md">
      <q-item-label header class="row items-center no-wrap">
        Pendências
        <q-badge rounded color="orange-8" :label="ponto.pendencias.length" class="q-ml-xs" />
      </q-item-label>
      <q-list separator>
        <q-item
          v-for="(p, i) in ponto.pendencias"
          :key="i"
          :clickable="ponto.ajusta"
          @click="abrirPendencia(p)"
        >
          <q-item-section avatar>
            <q-icon name="warning" color="orange-8" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ p.texto }}</q-item-label>
            <q-item-label caption>
              <template v-if="p.tipo === 'dsr'">Semana de {{ textoSemana(p.data) }}</template>
              <template v-else-if="p.tipo === 'banco'">
                Semestre até {{ formataData(p.data, 0) }}
              </template>
              <template v-else>{{ formataDiaSemana(p.data) }} {{ formataData(p.data) }}</template>
            </q-item-label>
          </q-item-section>
        </q-item>
      </q-list>
    </q-card>

    <MgEmptyState v-if="!ponto.dias.length" icon="schedule">Nenhum dia no mês</MgEmptyState>

    <!-- SEMANAS -->
    <q-card v-for="s in semanas" :key="s.inicio" bordered flat class="q-mb-md">
      <q-item-label header class="row items-center no-wrap">
        <div class="col">
          Semana de {{ textoSemana(s.inicio) }}
          <span v-if="textoFaltasAtrasos(s.info)" class="text-caption">
            · {{ textoFaltasAtrasos(s.info) }}
          </span>
        </div>
        <q-badge
          v-if="selosDsr[s.info?.dsr]"
          :color="selosDsr[s.info.dsr].cor"
          :label="selosDsr[s.info.dsr].texto"
        >
          <q-tooltip v-if="s.info.motivo">{{ s.info.motivo }}</q-tooltip>
        </q-badge>
        <!-- DSR: o gerente ou o RH decide na semana com falta ou atraso -->
        <template v-if="ponto.ajusta && s.info?.dsr">
          <template v-if="s.info.dsr === 'pendente' || s.info.dsr === 'aberta'">
            <q-btn
              flat
              dense
              no-caps
              size="sm"
              color="negative"
              label="Desconta o DSR"
              class="q-ml-sm"
              @click="emit('dsr', { semana: s.inicio, desconta: true })"
            />
            <q-btn
              flat
              dense
              no-caps
              size="sm"
              color="primary"
              label="Mantém"
              @click="emit('dsr', { semana: s.inicio, desconta: false })"
            />
          </template>
          <q-btn
            v-else
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="undo"
            class="q-ml-xs"
            @click="emit('dsr', { semana: s.inicio, desconta: null })"
          >
            <q-tooltip>Desfazer a decisão do DSR</q-tooltip>
          </q-btn>
        </template>
      </q-item-label>

      <q-list separator>
        <q-item
          v-for="d in s.dias"
          :key="d.data"
          :clickable="ponto.ajusta"
          :class="classeDia(d)"
          @click="abrir(d)"
        >
          <q-item-section avatar class="text-center">
            <div class="text-weight-medium">{{ d.data.slice(8) }}</div>
            <div class="text-caption text-grey-7">{{ formataDiaSemana(d.data) }}</div>
          </q-item-section>

          <q-item-section>
            <q-item-label>
              <span
                v-for="b in d.batidas"
                :key="b.codbatida"
                class="q-mr-sm"
                :class="classeBatida(b)"
              >
                {{ b.hora }}
                <q-tooltip>{{ textoBatida(b) }}</q-tooltip>
              </span>
              <span v-if="!d.batidas.length" class="text-grey-6">{{ semBatida(d) }}</span>
            </q-item-label>
            <q-item-label caption>{{ textoDiaPonto(d) }}</q-item-label>
            <q-item-label v-if="avisosDia(d).length" caption>
              <template v-for="(a, i) in avisosDia(d)" :key="i">
                <span v-if="i"> · </span>
                <span :class="a.cor">{{ a.texto }}</span>
              </template>
            </q-item-label>
          </q-item-section>

          <q-item-section v-if="!d.futuro && d.situacao !== 'fora'" side class="text-right">
            <q-item-label v-if="d.falta" class="text-negative">Falta</q-item-label>
            <template v-else-if="d.trabalhado || d.carga">
              <q-item-label class="text-grey-9">{{ formataMinutos(d.trabalhado) }}</q-item-label>
              <q-item-label caption :class="classeSaldo(d.saldo)">
                {{ formataSaldo(d.saldo) }}
                <q-tooltip v-if="destinoSaldo(d)">{{ destinoSaldo(d) }}</q-tooltip>
              </q-item-label>
            </template>
          </q-item-section>
        </q-item>
      </q-list>
    </q-card>
  </div>
</template>
