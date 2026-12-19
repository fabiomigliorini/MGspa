<script setup>
import { computed, ref } from 'vue'
import { hm, paraMinutos } from 'src/utils/ponto'

// A régua de um dia (TASK-316): a escala no fundo claro e as batidas em azul forte por
// cima, com o horário escrito. Uma cor por significado: verde passou da escala, vermelho
// atraso ou falta (só no que já passou), laranja falta a saída. Folga, feriado e
// afastamento são uma barra inteira com o motivo; a diária, cinza-escura a executar e
// azul executada. A mesma régua na tela do dia, na do colaborador e na janela do dia.

const props = defineProps({
  // o horário da escala no dia: [['07:30', '11:30'], ['13:00', '17:24']]
  trechos: { type: Array, default: () => [] },
  // as batidas da apuração ({ min, tipo, par, origem }) ou só as horas ('07:31')
  batidas: { type: Array, default: () => [] },
  // a faixa da régua, em horas cheias
  ini: { type: Number, default: 7 },
  fim: { type: Number, default: 19 },
  // minutos do dia agora: o dia que passou vem com 1440 ou mais, o futuro com -1
  agora: { type: Number, default: 1440 },
  // folga, feriado ou afastamento: a barra inteira com o texto
  texto: { type: String, default: null },
  corTexto: { type: String, default: 'bg-grey-5 text-grey-9' },
  // diária: 'executar' ou 'executada'
  diaria: { type: String, default: null },
  altura: { type: Number, default: 30 },
})

const TOLERANCIA = 5

const largura = ref(0)
const total = computed(() => (props.fim - props.ini) * 60)
const pos = (m) => Math.min(100, Math.max(0, ((m - props.ini * 60) / total.value) * 100))
const pxPorMinuto = computed(() => (largura.value ? largura.value / total.value : 0))

const hoje = computed(() => props.agora >= 0 && props.agora < 1440)
const topo = computed(() => Math.round((props.altura - 22) / 2))

const estilo = (a, b) => ({
  left: `${pos(a)}%`,
  width: `${Math.max(0, pos(b) - pos(a))}%`,
  top: `${topo.value}px`,
  height: '22px',
  lineHeight: '22px',
})

// O texto que cabe na barra: o horário inteiro, só o início ou nada
const cabe = (a, b, cheio, curto) => {
  if (!pxPorMinuto.value) return cheio
  const px = (b - a) * pxPorMinuto.value
  if (px >= 80) return cheio
  if (px >= 36) return curto
  return ''
}

const escala = computed(() =>
  (props.trechos || []).map(([a, b]) => {
    const ma = paraMinutos(a)
    let mb = paraMinutos(b)
    if (mb <= ma) mb += 1440
    return [ma, mb]
  }),
)

// Entrada e saída de cada par, das batidas que valem (a desconsiderada fica de fora)
const pares = computed(() => {
  const lista = props.batidas || []
  if (!lista.length) return []
  if (typeof lista[0] === 'string') {
    const mins = lista.map(paraMinutos).sort((x, y) => x - y)
    const ret = []
    for (let i = 0; i < mins.length; i += 2) {
      ret.push({ a: mins[i], b: mins[i + 1] ?? null, incA: false, incB: false })
    }
    return ret
  }
  const porPar = {}
  for (const b of lista) {
    if (b.tipo !== 'E' && b.tipo !== 'S') continue
    const p = (porPar[b.par] ??= { a: null, b: null, incA: false, incB: false })
    if (b.tipo === 'E') {
      p.a = b.min
      p.incA = b.origem === 'I'
    } else {
      p.b = b.min
      p.incB = b.origem === 'I'
    }
  }
  return Object.keys(porPar)
    .sort((x, y) => x - y)
    .map((k) => porPar[k])
    .filter((p) => p.a !== null)
})

// Segmentos de [a, b] fora de todos os intervalos da lista
const fora = (a, b, lista) => {
  let partes = [[a, b]]
  for (const [x, y] of lista) {
    partes = partes.flatMap(([p, q]) => {
      if (y <= p || x >= q) return [[p, q]]
      const r = []
      if (x > p) r.push([p, x])
      if (y < q) r.push([y, q])
      return r
    })
  }
  return partes.filter(([p, q]) => q - p > TOLERANCIA)
}

const desenho = computed(() => {
  const camadas = []
  const rotulos = []
  const ag = props.agora

  if (props.diaria) {
    for (const [a, b] of escala.value) {
      camadas.push({
        a,
        b,
        cls: `rounded-borders ${props.diaria === 'executada' ? 'bg-blue-8' : 'bg-grey-7'}`,
      })
      rotulos.push({ a, b, ini: hm(a), fim: hm(b), cls: 'text-white' })
    }
    return { camadas, rotulos }
  }

  // o que a batida cobriu: o par fechado, ou o aberto até agora
  const cobertos = []
  const desenhaPares = []
  for (const p of pares.value) {
    if (p.b !== null) {
      cobertos.push([p.a, p.b])
      desenhaPares.push({ ...p, cls: 'bg-blue-8', texto: 'text-white' })
    } else if (hoje.value && ag > p.a) {
      cobertos.push([p.a, ag])
      desenhaPares.push({ a: p.a, b: ag, aberto: true, cls: 'bg-blue-8', texto: 'text-white' })
    } else {
      // falta a saída: laranja até o fim do trecho da escala em que entrou
      const t = escala.value.find(([x, y]) => p.a >= x - 60 && p.a < y)
      const b = t ? Math.max(t[1], p.a + 30) : p.a + 60
      desenhaPares.push({ ...p, b, semSaida: true, cls: 'bg-orange-4', texto: 'text-grey-10' })
    }
  }

  if (props.texto) {
    for (const p of desenhaPares) {
      camadas.push({ a: p.a, b: p.b, cls: `rounded-borders ${p.cls}` })
      rotulos.push(rotuloPar(p))
    }
    return { camadas, rotulos, texto: true }
  }

  // a escala no fundo
  for (const [a, b] of escala.value) {
    camadas.push({ a, b, cls: 'bg-blue-2' })
  }
  // as batidas por cima
  for (const p of desenhaPares) {
    camadas.push({ a: p.a, b: p.b, cls: p.cls })
  }
  // o que a escala pedia, já passou e ninguém bateu: vermelho
  for (const [a, b] of escala.value) {
    const ate = Math.min(b, ag)
    if (ate <= a) continue
    for (const [x, y] of fora(a, ate, cobertos)) {
      camadas.push({ a: x, b: y, cls: 'bg-red-5' })
    }
  }
  // o que a batida passou da escala: verde (dia sem horário na escala não tem com o que comparar)
  for (const [a, b] of escala.value.length ? cobertos : []) {
    for (const [x, y] of fora(a, b, escala.value)) {
      camadas.push({ a: x, b: y, cls: 'bg-green-6' })
    }
  }
  // o horário escrito: na batida, o dela; no trecho sem batida, o da escala
  for (const p of desenhaPares) {
    rotulos.push(rotuloPar(p))
  }
  for (const [a, b] of escala.value) {
    if (desenhaPares.some((p) => p.a < b && p.b > a)) continue
    const texto = `${hm(a)}–${hm(b)}`
    rotulos.push({
      a,
      b,
      texto: cabe(a, b, texto, hm(a)),
      cls: ag >= b ? 'text-white' : 'text-blue-10',
    })
  }
  return { trechos: emTrechos(camadas), rotulos }
})

// Cada trecho (o que a escala e as batidas cobrem sem buraco) é uma barra só, arredondada
// nas pontas de fora; lá dentro as cores se encostam retas (TASK-336)
function emTrechos(camadas) {
  const trechos = []
  for (const [a, b] of camadas.map((c) => [c.a, c.b]).sort((x, y) => x[0] - y[0])) {
    const t = trechos[trechos.length - 1]
    if (t && a <= t.b) t.b = Math.max(t.b, b)
    else trechos.push({ a, b, camadas: [] })
  }
  for (const c of camadas) {
    trechos.find((t) => c.a >= t.a && c.b <= t.b)?.camadas.push(c)
  }
  return trechos
}

// A posição da cor dentro do trecho
const dentro = (t, c) => {
  const ini = pos(t.a)
  const larg = pos(t.b) - ini || 1
  return {
    left: `${((pos(c.a) - ini) / larg) * 100}%`,
    width: `${((pos(c.b) - pos(c.a)) / larg) * 100}%`,
    top: 0,
    bottom: 0,
  }
}

function rotuloPar(p) {
  if (p.aberto) {
    return { a: p.a, b: p.b, texto: cabe(p.a, p.b, `desde ${hm(p.a)}`, hm(p.a)), cls: p.texto }
  }
  const cheio = (p.b - p.a) * pxPorMinuto.value >= 80 || !pxPorMinuto.value
  const curto = (p.b - p.a) * pxPorMinuto.value >= 36
  return {
    a: p.a,
    b: p.b,
    ini: cheio || curto ? hm(p.a) : '',
    fim: cheio ? (p.semSaida ? '?' : hm(p.b)) : '',
    incA: p.incA,
    incB: p.incB,
    cls: p.texto,
  }
}

const mostraAgora = computed(
  () => hoje.value && props.agora > props.ini * 60 && props.agora < props.fim * 60,
)
</script>

<template>
  <div class="relative-position bg-grey-1 rounded-borders" :style="{ height: altura + 'px' }">
    <q-resize-observer @resize="(t) => (largura = t.width)" />
    <div
      v-if="texto"
      class="absolute rounded-borders text-caption text-center ellipsis"
      :class="corTexto"
      :style="{ left: 0, right: 0, top: topo + 'px', height: '22px', lineHeight: '22px' }"
    >
      {{ texto }}
    </div>
    <div
      v-for="(c, i) in desenho.camadas"
      :key="'c' + i"
      class="absolute"
      :class="c.cls"
      :style="estilo(c.a, c.b)"
    />
    <div
      v-for="(t, i) in desenho.trechos"
      :key="'t' + i"
      class="absolute rounded-borders overflow-hidden"
      :style="estilo(t.a, t.b)"
    >
      <div
        v-for="(c, j) in t.camadas"
        :key="j"
        class="absolute"
        :class="c.cls"
        :style="dentro(t, c)"
      />
    </div>
    <div
      v-for="(r, i) in desenho.rotulos"
      :key="'r' + i"
      class="absolute text-caption text-center ellipsis"
      :class="r.cls"
      :style="estilo(r.a, r.b)"
    >
      <template v-if="r.texto !== undefined">{{ r.texto }}</template>
      <template v-else-if="r.ini"
        ><span :class="r.incA ? 'text-italic' : ''">{{ r.ini }}</span
        ><span v-if="r.fim" :class="r.incB ? 'text-italic' : ''">–{{ r.fim }}</span></template
      >
    </div>
    <div
      v-if="mostraAgora"
      class="absolute bg-grey-10"
      :style="{ left: pos(agora) + '%', top: 0, bottom: 0, width: '2px' }"
    />
  </div>
</template>
