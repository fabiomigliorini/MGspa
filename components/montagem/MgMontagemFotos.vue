<script setup>
// Montagem de fotos para imprimir (TASK-324): as fotos chegam escolhidas e o cliente diz o layout
// das folhas para todas, N por folha ou um tamanho (10x15, 13x18… ou o personalizado). As folhas
// já vêm montadas, com as fotos na ordem, e o editor mostra uma por vez: cada folha troca o seu
// layout, e a foto tocada troca de tamanho (a folha dela vira misturada), gira, enquadra, fica
// inteira ou preenchendo, ganha mais uma cópia ou sai. Mexer numa folha rearruma só ela; o que não
// couber vai para uma folha nova logo depois. As folhas e o preço aparecem enquanto o cliente
// monta. No fim, o PDF das folhas sai no evento `pronto`; o que fazer com ele (subir num pedido,
// imprimir) é de quem usa.
import { ref, computed, watch, markRaw, onMounted, onBeforeUnmount } from 'vue'
import { useQuasar } from 'quasar'
import MgInputValor from '@components/MgInputValor.vue'
import { formataReal } from '@components/formatters'
import MgMontagemEditor from './MgMontagemEditor.vue'
import {
  FOLHAS,
  TAMANHOS,
  GRADES,
  POR_FOLHA,
  DPI_MINIMO,
  MEDIDA_MINIMA,
  MISTURADA,
  area,
  cabe,
  chaveDoTamanho,
  colocar,
  copiar,
  copiarPaginas,
  dpiNoTamanho,
  ehGrade,
  guardarPaginas,
  layoutCabe,
  medidaDe,
  montar,
  montarTodas,
  paginasDoLayout,
  quantasCabem,
  restaurarPaginas,
  soltar,
  tamanhoDe,
  trocarLayout,
  trocarTamanho,
  vagasDaGrade,
} from './encaixe'
import { lerFoto, liberarFoto, gerarPdf } from './imagens'

const props = defineProps({
  // a folha, 'A4' ou 'A3' (v-model:folha): troca nos quadros em cima dos layouts
  folha: { type: String, required: true },
  // as folhas que o cliente pode escolher: [{ tamanho, titulo, detalhe: [linhas] }]; com uma só
  // (ou nenhuma), os quadros não aparecem
  folhas: { type: Array, default: () => [] },
  // as fotos, na ordem: [{ chave, arquivo }]; a chave é a da foto no estado guardado
  fotos: { type: Array, required: true },
  // o preço de uma folha, para mostrar enquanto monta
  precoFolha: { type: Number, default: null },
  // o maior PDF que quem usa aceita, em bytes (o envio do pedido tem limite)
  tamanhoMaximo: { type: Number, default: null },
})
// a montagem em dados simples, para quem usa guardar: devolvida, a montagem abre como estava
// { folha, layout, fotos: [chaves], paginas, livre, antes }
const estado = defineModel('estado', { type: Object, default: null })
// adicionar: o cliente quer foto nova (o Adicionar da vaga vazia); quem usa abre a galeria, e
// elas chegam pelo fotos. update:folha: o cliente trocou a folha nos quadros
const emit = defineEmits(['pronto', 'cancelar', 'adicionar', 'update:folha'])

const $q = useQuasar()

const folha = computed(() => FOLHAS[props.folha])

// ---- as etapas ----
// layout (para todas) → editor; do editor, o layout da folha, o tamanho da foto e o personalizado
const etapa = ref('lendo')
const historico = ref([])
const ir = (proxima) => {
  historico.value.push(etapa.value)
  etapa.value = proxima
  window.scrollTo({ top: 0 })
}
const voltar = () => {
  const anterior = historico.value.pop()
  if (!anterior || anterior === 'lendo') {
    emit('cancelar')
    return
  }
  // das folhas, o Voltar vai para o layout de todas
  if (etapa.value === 'editor' && anterior === 'layout') alvo.value = 'todas'
  etapa.value = anterior
  window.scrollTo({ top: 0 })
}

// ---- as fotos ----
// { id (a chave), arquivo, nome, largura, altura, previa }, na ordem de quem usa. A foto não muda:
// fica fora da reatividade, e a mesma foto é o mesmo objeto em todas as folhas
const lidas = new Map()
const fotos = ref([])
const lendo = ref(false)

const lerNovas = async () => {
  const novas = []
  for (const f of props.fotos) {
    if (lidas.has(f.chave)) continue
    try {
      const lida = markRaw({ id: f.chave, ...(await lerFoto(f.arquivo)) })
      lidas.set(f.chave, lida)
      novas.push(lida)
    } catch (e) {
      lidas.set(f.chave, null)
      $q.notify({
        color: 'red-5',
        message: e.aviso ? e.message : `Não consegui abrir a foto ${f.arquivo.name}.`,
        timeout: 6000,
      })
    }
  }
  return novas
}

// as fotos de quem usa: as novas entram em folhas novas no fim; as que saíram, saem das folhas
let sincronizando = Promise.resolve()
const sincronizar = () => {
  sincronizando = sincronizando.then(async () => {
    lendo.value = true
    try {
      const chaves = new Set(props.fotos.map((f) => f.chave))
      for (const [chave, lida] of [...lidas]) {
        if (chaves.has(chave)) continue
        lidas.delete(chave)
        if (!lida) continue
        paginas.value = semAFoto(paginas.value, lida, livre.value)
        if (antesDoLivre) antesDoLivre = semAFoto(antesDoLivre, lida, false)
        liberarFoto(lida)
      }
      const novas = await lerNovas()
      fotos.value = props.fotos.map((f) => lidas.get(f.chave)).filter(Boolean)
      if (novas.length && layout.value && paginas.value.length) acrescentar(novas)
    } finally {
      lendo.value = false
    }
  })
  return sincronizando
}

// as fotos que chegaram depois: primeiro nas vagas vazias das folhas, na ordem; as que sobram, em
// folhas novas no fim, no layout de quem começou. Devolve a folha onde ficou a primeira
const encaixarNovas = (lista, novas) => {
  const sobram = [...novas]
  let primeira = null
  lista.forEach((p, i) => {
    while (p.vazias.length && sobram.length) {
      colocar(p, p.vazias[0], { foto: sobram.shift() })
      primeira ??= i
    }
  })
  if (sobram.length) {
    primeira ??= lista.length
    lista.push(...montar(sobram, layout.value, folha.value))
  }
  return primeira
}

// o editor abre na folha da primeira foto nova. No modo livre não tem vaga: elas entram soltas em
// folhas novas, e também nas folhas guardadas para voltar ao encaixe
const acrescentar = (novas) => {
  const antes = paginas.value.length
  if (livre.value && antesDoLivre) encaixarNovas(antesDoLivre, novas)
  // veio do Adicionar de uma vaga: a primeira vai nela, se ela continua vazia
  const v = vagaDaNova
  vagaDaNova = null
  const j = v ? paginas.value.indexOf(v.pagina) : -1
  let resto = novas
  let primeira = null
  if (j >= 0 && v.pagina.vazias.includes(v.vazia)) {
    colocar(v.pagina, v.vazia, { foto: novas[0] })
    resto = novas.slice(1)
    primeira = j
  }
  const daOutra = resto.length ? encaixarNovas(paginas.value, resto) : null
  indice.value = primeira ?? daOutra
  if (livre.value) soltar(paginas.value.slice(antes))
}

// a foto saiu: as vagas dela ficam vazias, e a folha que ficou sem foto nenhuma sai junto
const semAFoto = (lista, foto, solta) =>
  lista.filter((p) => {
    const saem = p.itens.filter((i) => i.foto === foto)
    if (!saem.length) return true
    p.itens = p.itens.filter((i) => i.foto !== foto)
    if (!solta) p.vazias.push(...saem.map(({ x, y, w, h }) => ({ x, y, w, h })))
    return p.itens.length > 0
  })

// quantas vezes cada foto vai para o papel
const vezes = computed(() => {
  const n = new Map()
  for (const p of paginas.value) for (const i of p.itens) n.set(i.foto, (n.get(i.foto) || 0) + 1)
  return n
})

// ---- as folhas ----
const layout = ref(null) // o de quem começou: as fotos novas e as folhas novas vêm nele
const paginas = ref([])
const indice = ref(0)
const selecionado = ref(null)
const livre = ref(false)
let antesDoLivre = null

const folhasComFoto = computed(() => paginas.value.filter((p) => p.itens.length))
const totalFotos = computed(() => folhasComFoto.value.reduce((n, p) => n + p.itens.length, 0))
const preco = computed(() =>
  props.precoFolha ? props.precoFolha * folhasComFoto.value.length : null,
)

// ---- a escolha do layout (todas as fotos ou a folha da vez) e do tamanho (a foto tocada) ----
const alvo = ref('todas') // 'todas' | 'folha' | 'foto'
const itemDaVez = ref(null)

const TITULOS = {
  todas: 'Como ficam as fotos na folha?',
  folha: 'Qual o layout desta folha?',
  foto: 'Qual o tamanho desta foto?',
}

// o que está marcado agora: o layout de todas, o da folha ou o tamanho da foto
const marcado = computed(() => {
  if (alvo.value === 'todas') return layout.value
  if (alvo.value === 'folha') return paginas.value[indice.value]?.layout
  const i = itemDaVez.value
  return i ? chaveDoTamanho(Math.round(i.w) / 10, Math.round(i.h) / 10) : null
})

const tituloDaGrade = (chave) => {
  const g = GRADES[chave]
  return g.nome ? `${g.n} por folha, ${g.nome}` : `${g.n} por folha`
}
const cm = (mm) => (Math.round(mm) / 10).toFixed(1).replace('.', ',')

const opcoesPorFolha = computed(() =>
  POR_FOLHA.map((chave) => {
    const [v, pequena] = vagasDaGrade(chave, folha.value)
    return {
      chave,
      titulo: tituloDaGrade(chave),
      icone: desenhoDaGrade(chave),
      medida: GRADES[chave].mosaico
        ? `Uma deitada de ${cm(v.w)} × ${cm(v.h)} cm e duas de pé de ` +
          `${cm(pequena.w)} × ${cm(pequena.h)} cm`
        : `Vagas de ${cm(v.w)} × ${cm(v.h)} cm`,
    }
  }),
)

// tamanho que não cabe na folha fica desabilitado, com o motivo; foto pequena avisa, sem impedir
const opcoesTamanho = computed(() =>
  TAMANHOS.map((t) => {
    const cabem = quantasCabem(t, folha.value)
    const foto = alvo.value === 'foto' ? itemDaVez.value?.foto : null
    return {
      ...t,
      cabem,
      borrada: !!foto && !!cabem && dpiNoTamanho(foto, t.tamanho) < DPI_MINIMO,
      motivo: !cabem
        ? props.folha === 'A4'
          ? 'Não cabe no A4: só no A3'
          : `Não cabe no ${props.folha}`
        : null,
    }
  }),
)

const abrirEscolha = (qual, item = null) => {
  alvo.value = qual
  itemDaVez.value = item
  ir('layout')
}

// a escolha feita: todas as fotos nesse layout, a folha nele ou a foto nesse tamanho
const escolher = (chave) => {
  if (alvo.value === 'todas') {
    // o mesmo layout de antes, com as folhas já montadas: volta para elas como estavam
    if (chave !== layout.value || !paginas.value.length) {
      layout.value = chave
      paginas.value = montarTodas(fotos.value, chave, folha.value)
      indice.value = 0
      livre.value = false
      antesDoLivre = null
    }
    selecionado.value = null
    historico.value = ['layout']
    etapa.value = 'editor'
  } else if (alvo.value === 'folha') {
    if (chave !== paginas.value[indice.value].layout) {
      trocarLayout(paginas.value, indice.value, chave, folha.value)
    }
    selecionado.value = null
    voltarAoEditor()
  } else {
    const item = itemDaVez.value
    indice.value = trocarTamanho(paginas.value, indice.value, item, chave, folha.value)
    selecionado.value = item
    voltarAoEditor()
  }
  window.scrollTo({ top: 0 })
}

// volta ao editor sem deixar a escolha no caminho do Voltar
const voltarAoEditor = () => {
  while (historico.value.length && etapa.value !== 'editor') {
    etapa.value = historico.value.pop()
  }
  etapa.value = 'editor'
}

// o ícone da opção: a folha em pé com as N vagas cheias. As medidas são as da folha (em cm), mas
// a borda e o espaço entre as vagas são exagerados para aparecer no tamanho de um ícone.
const desenhoDaGrade = (chave) => {
  if (GRADES[chave].mosaico) return desenhoDoMosaico()
  const vagas = vagasDaGrade(chave, folha.value)
  const colunas = new Set(vagas.map((v) => v.x)).size
  const linhas = new Set(vagas.map((v) => v.y)).size
  const W = folha.value.largura / 10
  const H = folha.value.altura / 10
  const borda = W * 0.07
  const espaco = W * 0.06
  const r = (v) => +v.toFixed(2)
  const w = (W - 2 * borda - (colunas + 1) * espaco) / colunas
  const h = (H - 2 * borda - (linhas + 1) * espaco) / linhas
  let d = `M0,0H${r(W)}V${r(H)}H0Z M${r(borda)},${r(borda)}V${r(H - borda)}H${r(W - borda)}V${r(borda)}Z`
  for (let l = 0; l < linhas; l++) {
    for (let c = 0; c < colunas; c++) {
      const x = borda + espaco + c * (w + espaco)
      const y = borda + espaco + l * (h + espaco)
      d += ` M${r(x)},${r(y)}h${r(w)}v${r(h)}h${r(-w)}Z`
    }
  }
  return `${d}@@fill-rule:evenodd|0 0 ${r(W)} ${r(H)}`
}

// o ícone do mosaico: a folha em pé, com a vaga grande deitada em cima e as duas de pé embaixo
const desenhoDoMosaico = () => {
  const [grande, pequena] = vagasDaGrade('mosaico', folha.value)
  const W = folha.value.largura / 10
  const H = folha.value.altura / 10
  const borda = W * 0.07
  const espaco = W * 0.06
  const r = (v) => +v.toFixed(2)
  const alturas = H - 2 * borda - 3 * espaco
  const hg = (alturas * grande.h) / (grande.h + pequena.h)
  const hp = alturas - hg
  const wg = W - 2 * borda - 2 * espaco
  const wp = (wg - espaco) / 2
  const x = borda + espaco
  const y = borda + espaco
  const vagas = [
    [x, y, wg, hg],
    [x, y + hg + espaco, wp, hp],
    [x + wp + espaco, y + hg + espaco, wp, hp],
  ]
  let d = `M0,0H${r(W)}V${r(H)}H0Z M${r(borda)},${r(borda)}V${r(H - borda)}H${r(W - borda)}V${r(borda)}Z`
  for (const [vx, vy, vw, vh] of vagas) d += ` M${r(vx)},${r(vy)}h${r(vw)}v${r(vh)}h${r(-vw)}Z`
  return `${d}@@fill-rule:evenodd|0 0 ${r(W)} ${r(H)}`
}

// ---- o tamanho personalizado: largura × altura em cm, que funciona igual aos padrões ----
const personalizado = ref({ largura: null, altura: null })
const abrirPersonalizado = () => {
  const t = marcado.value && !ehGrade(marcado.value) ? tamanhoDe(marcado.value) : null
  personalizado.value = t?.personalizado
    ? { largura: t.largura / 10, altura: t.altura / 10 }
    : { largura: null, altura: null }
  ir('personalizado')
}
const personalizadoMarcado = computed(() => {
  const m = marcado.value
  if (!m || ehGrade(m) || m === MISTURADA) return null
  const t = tamanhoDe(m)
  return t.personalizado ? t : null
})

const regraMedida = (v) => (!!v && v >= MEDIDA_MINIMA) || `No mínimo ${MEDIDA_MINIMA} cm`
// o maior que cabe na folha, para dizer antes de recusar
const maximoDaFolha = computed(() => {
  const a = area(folha.value)
  const cm = (mm) => String(mm / 10).replace('.', ',')
  return `${cm(a.largura)} × ${cm(a.altura)} cm`
})
const medida = computed(() => {
  const { largura, altura } = personalizado.value
  if (regraMedida(largura) !== true || regraMedida(altura) !== true) return null
  return tamanhoDe(chaveDoTamanho(largura, altura))
})
const medidaCabe = computed(() => !!medida.value && cabe(medida.value, folha.value))
const medidaBorrada = computed(
  () =>
    medidaCabe.value &&
    alvo.value === 'foto' &&
    !!itemDaVez.value &&
    dpiNoTamanho(itemDaVez.value.foto, medida.value.tamanho) < DPI_MINIMO,
)

const confirmarPersonalizado = () => {
  if (!medidaCabe.value) return
  escolher(medida.value.tamanho)
}

// ---- as ações do editor ----
const maisUmaCopia = (item) => {
  indice.value = copiar(paginas.value, indice.value, item, folha.value)
  selecionado.value = null
}

// a folha nova vem no layout da folha da vez (a misturada não tem vagas: vem no de quem começou)
const adicionarFolha = () => {
  const atual = paginas.value[indice.value]?.layout
  const l = atual && atual !== MISTURADA ? atual : layout.value
  paginas.value.splice(indice.value + 1, 0, ...paginasDoLayout(l, [], folha.value))
  indice.value++
  selecionado.value = null
}

// a vaga vazia tocada: o cliente escolhe a foto que vai nela
const vagaDaVez = ref(null)
const escolhendoFoto = ref(false)
const abrirVaga = (vazia) => {
  vagaDaVez.value = vazia
  escolhendoFoto.value = true
}
const porNaVaga = (foto) => {
  const pagina = paginas.value[indice.value]
  if (!pagina || !pagina.vazias.includes(vagaDaVez.value)) return
  selecionado.value = colocar(pagina, vagaDaVez.value, { foto })
  escolhendoFoto.value = false
}
// ou uma foto nova: quem usa abre a galeria, e a primeira que chegar vai nesta vaga
let vagaDaNova = null
const adicionarNaVaga = () => {
  if (gerando.value) return
  vagaDaNova = { pagina: paginas.value[indice.value], vazia: vagaDaVez.value }
  escolhendoFoto.value = false
  emit('adicionar')
}

// modo livre: guarda as folhas como estavam, para voltar ao encaixe
const entrarLivre = () => {
  antesDoLivre = copiarPaginas(paginas.value)
  soltar(paginas.value)
  selecionado.value = null
  livre.value = true
}
const voltarAoEncaixe = () => {
  paginas.value = antesDoLivre || montarTodas(fotos.value, layout.value, folha.value)
  antesDoLivre = null
  selecionado.value = null
  livre.value = false
}

// ---- o estado, para quem usa guardar ----
const guardar = () => {
  estado.value = {
    folha: props.folha,
    layout: layout.value,
    fotos: fotos.value.map((f) => f.id),
    paginas: guardarPaginas(paginas.value),
    livre: livre.value,
    antes: antesDoLivre ? guardarPaginas(antesDoLivre) : null,
  }
}
watch([paginas, layout, livre], guardar, { deep: true })

// a folha mudou (o cliente trocou o papel): monta de novo no mesmo layout, se ele couber
watch(
  () => props.folha,
  () => {
    if (!layout.value) return
    selecionado.value = null
    livre.value = false
    antesDoLivre = null
    if (layoutCabe(layout.value, folha.value)) {
      paginas.value = montarTodas(fotos.value, layout.value, folha.value)
      indice.value = 0
    } else {
      layout.value = null
      paginas.value = []
      historico.value = []
      alvo.value = 'todas'
      etapa.value = 'layout'
    }
  },
)

watch(() => props.fotos.map((f) => f.chave).join('|'), sincronizar)

// ---- o PDF ----
const gerando = ref(false)
const progresso = ref({ atual: 0, total: 0 })

const concluir = async () => {
  const daMontagem = folhasComFoto.value
  if (gerando.value || !daMontagem.length) return
  gerando.value = true
  progresso.value = { atual: 0, total: daMontagem.length }
  try {
    const pdf = await gerarPdf(daMontagem, folha.value, {
      tamanhoMaximo: props.tamanhoMaximo,
      aoProgredir: (atual, total) => {
        progresso.value = { atual, total }
      },
    })
    const n = daMontagem.length
    const nome = `Fotos ${folha.value.tamanho} - ${n} ${n == 1 ? 'folha' : 'folhas'}.pdf`
    emit('pronto', {
      arquivo: new File([pdf], nome, { type: 'application/pdf' }),
      tamanho: folha.value.tamanho,
      folhas: n,
    })
  } catch (e) {
    $q.notify({
      color: 'red-5',
      message: e.aviso ? e.message : 'Não consegui montar as folhas. Tente de novo.',
      timeout: 6000,
    })
  } finally {
    gerando.value = false
  }
}

// abre como estava (o estado de quem usa) ou pede o layout de todas
onMounted(async () => {
  await sincronizar()
  const e = estado.value
  if (e?.paginas?.length && e.layout && e.folha === props.folha) {
    const daChave = (chave) => lidas.get(chave) || null
    layout.value = e.layout
    paginas.value = restaurarPaginas(e.paginas, daChave).filter(
      (p) => p.itens.length || p.vazias.length,
    )
    livre.value = !!e.livre
    antesDoLivre = e.antes ? restaurarPaginas(e.antes, daChave) : null
    // as fotos que chegaram depois de guardar entram no fim
    const ja = new Set(e.fotos || [])
    const novas = fotos.value.filter((f) => !ja.has(f.id))
    if (novas.length) acrescentar(novas)
    if (paginas.value.length) {
      // o Voltar das folhas passa pelos layouts (onde se troca a folha) antes de sair
      historico.value = ['layout']
      etapa.value = 'editor'
      return
    }
  }
  layout.value = null
  alvo.value = 'todas'
  etapa.value = 'layout'
})

onBeforeUnmount(() => {
  for (const f of lidas.values()) if (f) liberarFoto(f)
})
</script>

<template>
  <div>
    <!-- abrindo as fotos -->
    <div v-if="etapa === 'lendo'" class="text-center q-pa-xl">
      <q-spinner color="primary" size="40px" />
      <div class="text-body2 text-grey-7 q-mt-sm">Abrindo as fotos…</div>
    </div>

    <!-- 1. o layout (de todas, da folha) ou o tamanho (da foto) -->
    <template v-else-if="etapa === 'layout'">
      <div v-if="alvo === 'foto' && itemDaVez" class="q-mb-md">
        <q-card flat bordered class="bg-grey-3 q-pa-sm">
          <q-img
            :src="itemDaVez.foto.previa.src"
            :alt="itemDaVez.foto.nome"
            fit="contain"
            style="height: 180px"
          />
        </q-card>
      </div>
      <div class="text-h6">{{ TITULOS[alvo] }}</div>
      <div class="text-body2 text-grey-7 q-mb-md">
        <template v-if="alvo === 'todas'">
          {{ fotos.length }} {{ fotos.length == 1 ? 'foto' : 'fotos' }} na folha
          {{ folha.tamanho }}. Vale para todas; depois você muda o que quiser, folha por folha ou
          foto por foto.
        </template>
        <template v-else-if="alvo === 'folha'">
          Só esta folha muda; o que não couber vai para uma folha nova logo depois.
        </template>
        <template v-else>
          A foto é recortada no formato. A folha dela se arruma de novo para caber os tamanhos
          diferentes; o que não couber vai para uma folha nova logo depois.
        </template>
      </div>

      <!-- a folha, em cima dos layouts: trocar monta de novo no layout escolhido -->
      <template v-if="alvo === 'todas' && folhas.length > 1">
        <div class="text-subtitle2 text-grey-8 q-mb-sm">Tamanho da folha</div>
        <div class="row q-col-gutter-md q-mb-md">
          <div v-for="f in folhas" :key="f.tamanho" class="col-6">
            <q-card
              v-ripple
              flat
              bordered
              class="cursor-pointer full-height q-pa-sm text-center"
              :class="{ 'bg-blue-1': props.folha === f.tamanho }"
              @click="emit('update:folha', f.tamanho)"
            >
              <q-icon
                v-if="props.folha === f.tamanho"
                name="check_circle"
                color="primary"
                size="20px"
                class="absolute-top-right q-ma-xs"
              />
              <div class="text-h5 text-weight-bold text-primary">{{ f.tamanho }}</div>
              <div class="text-body2 text-weight-medium text-grey-9">{{ f.titulo }}</div>
              <div v-for="d in f.detalhe" :key="d" class="text-caption text-grey-6">{{ d }}</div>
            </q-card>
          </div>
        </div>
      </template>

      <div class="row q-col-gutter-md">
        <!-- várias por folha (a foto sozinha só escolhe um tamanho) -->
        <div v-if="alvo !== 'foto'" class="col-12 col-sm-6">
          <q-card flat bordered>
            <q-item-label header>Várias por folha</q-item-label>
            <q-list separator>
              <q-item
                v-for="o in opcoesPorFolha"
                :key="o.chave"
                v-ripple
                clickable
                :active="marcado === o.chave"
                active-class="bg-blue-1 text-primary"
                class="q-py-md"
                @click="escolher(o.chave)"
              >
                <q-item-section avatar>
                  <q-icon
                    :name="o.icone"
                    size="40px"
                    :color="marcado === o.chave ? 'primary' : 'grey-6'"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-body1">{{ o.titulo }}</q-item-label>
                  <q-item-label caption>{{ o.medida }}</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon
                    :name="marcado === o.chave ? 'check_circle' : 'chevron_right'"
                    :color="marcado === o.chave ? 'primary' : 'grey-5'"
                  />
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
        <div class="col-12" :class="{ 'col-sm-6': alvo !== 'foto' }">
          <q-card flat bordered>
            <q-item-label header>Tamanhos Tradicionais de Porta Retrato</q-item-label>
            <q-list separator>
              <q-item
                v-for="t in opcoesTamanho"
                :key="t.tamanho"
                v-ripple
                clickable
                :disable="!t.cabem"
                :active="marcado === t.tamanho"
                active-class="bg-blue-1 text-primary"
                class="q-py-md"
                @click="t.cabem && escolher(t.tamanho)"
              >
                <q-item-section>
                  <q-item-label class="text-body1">
                    {{ t.largura / 10 }} × {{ t.altura / 10 }} cm
                  </q-item-label>
                  <q-item-label caption>
                    <template v-if="t.motivo">{{ t.motivo }}</template>
                    <template v-else>
                      Cabem {{ t.cabem }} por folha {{ folha.tamanho }}; a foto é recortada no
                      formato
                    </template>
                  </q-item-label>
                  <q-item-label v-if="t.borrada" caption class="text-orange-9">
                    Foto pequena para este tamanho: vai sair borrada
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon
                    :name="marcado === t.tamanho ? 'check_circle' : 'chevron_right'"
                    :color="marcado === t.tamanho ? 'primary' : 'grey-5'"
                  />
                </q-item-section>
              </q-item>
              <q-item
                v-ripple
                clickable
                :active="!!personalizadoMarcado"
                active-class="bg-blue-1 text-primary"
                class="q-py-md"
                @click="abrirPersonalizado"
              >
                <q-item-section>
                  <q-item-label class="text-body1">Tamanho personalizado</q-item-label>
                  <q-item-label caption>
                    <template v-if="personalizadoMarcado">
                      {{ medidaDe(personalizadoMarcado.tamanho) }}
                    </template>
                    <template v-else>Você digita a largura e a altura</template>
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon
                    :name="personalizadoMarcado ? 'check_circle' : 'chevron_right'"
                    :color="personalizadoMarcado ? 'primary' : 'grey-5'"
                  />
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
      </div>

      <div class="row items-center no-wrap q-mt-lg">
        <q-btn
          flat
          no-caps
          color="grey-7"
          icon="arrow_back"
          label="Voltar"
          :disable="lendo"
          @click="voltar"
        />
      </div>
    </template>

    <!-- 1a. o tamanho personalizado -->
    <q-form
      v-else-if="etapa === 'personalizado'"
      id="mg-montagem-personalizado"
      @submit.prevent="confirmarPersonalizado"
    >
      <div class="text-h6">Qual o tamanho da foto?</div>
      <div class="text-caption text-grey-7 q-mb-sm">
        Até {{ maximoDaFolha }} na folha {{ folha.tamanho }}. A foto é recortada no formato.
      </div>
      <q-card flat bordered>
        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-6">
              <MgInputValor
                v-model="personalizado.largura"
                label="Largura"
                suffix="cm"
                :decimals="1"
                :rules="[regraMedida]"
                autofocus
              />
            </div>
            <div class="col-6">
              <MgInputValor
                v-model="personalizado.altura"
                label="Altura"
                suffix="cm"
                :decimals="1"
                :rules="[regraMedida]"
              />
            </div>
          </div>
          <div v-if="medida && !medidaCabe" class="text-body2 text-red-6">
            Não cabe no {{ folha.tamanho }}: no máximo {{ maximoDaFolha }}.
          </div>
          <template v-else-if="medida">
            <div class="text-body2 text-grey-8">
              Cabem {{ quantasCabem(medida, folha) }} por folha {{ folha.tamanho }}.
            </div>
            <div v-if="medidaBorrada" class="text-body2 text-orange-9">
              Foto pequena para este tamanho: vai sair borrada
            </div>
          </template>
        </q-card-section>
      </q-card>

      <div class="row items-center no-wrap q-mt-lg">
        <q-btn flat no-caps color="grey-7" icon="arrow_back" label="Voltar" @click="voltar" />
        <q-btn
          unelevated
          color="primary"
          size="lg"
          label="Continuar"
          type="submit"
          class="col q-ml-sm"
        />
      </div>
    </q-form>

    <!-- 2. as folhas -->
    <template v-else-if="etapa === 'editor'">
      <MgMontagemEditor
        v-model:paginas="paginas"
        v-model:livre="livre"
        v-model:indice="indice"
        v-model:selecionado="selecionado"
        :folha="folha"
        @tamanho="(item) => abrirEscolha('foto', item)"
        @copia="maisUmaCopia"
        @layout="abrirEscolha('folha')"
        @adicionar-folha="adicionarFolha"
        @vaga="abrirVaga"
        @soltar="entrarLivre"
        @reencaixar="voltarAoEncaixe"
      />

      <div class="text-body1 text-center q-mt-md">
        {{ folhasComFoto.length }} {{ folhasComFoto.length == 1 ? 'folha' : 'folhas' }}
        {{ folha.tamanho }} · {{ totalFotos }} {{ totalFotos == 1 ? 'foto' : 'fotos' }}
        <template v-if="preco !== null">
          · <span class="text-weight-bold">{{ formataReal(preco) }}</span>
        </template>
      </div>

      <div v-if="gerando" class="q-mt-md">
        <div class="text-body2 text-center">
          Montando a folha {{ progresso.atual }} de {{ progresso.total }}…
        </div>
        <q-linear-progress
          :value="progresso.total ? progresso.atual / progresso.total : 0"
          color="primary"
          rounded
          class="q-mt-xs"
        />
      </div>

      <div class="row items-center no-wrap q-mt-lg">
        <q-btn
          flat
          no-caps
          color="grey-7"
          icon="arrow_back"
          label="Voltar"
          :disable="gerando || lendo"
          @click="voltar"
        />
        <q-btn
          unelevated
          color="primary"
          size="lg"
          label="Concluir"
          class="col q-ml-sm"
          :disable="!folhasComFoto.length || lendo"
          :loading="gerando"
          @click="concluir"
        />
      </div>

      <!-- a vaga vazia tocada: qual foto vai nela -->
      <q-dialog v-model="escolhendoFoto">
        <q-card flat style="width: 600px; max-width: 100vw">
          <q-card-section>
            <div class="text-h6">Qual foto vai aqui?</div>
          </q-card-section>
          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <!-- quantas vezes cada foto já vai para o papel: a que está fora, de nenhuma folha -->
              <div v-for="f in fotos" :key="f.id" class="col-4 col-sm-3">
                <div v-ripple class="relative-position cursor-pointer" @click="porNaVaga(f)">
                  <q-img :src="f.previa.src" :alt="f.nome" :ratio="1" class="rounded-borders" />
                  <q-badge
                    :color="vezes.get(f) ? 'grey-9' : 'orange-8'"
                    :label="vezes.get(f) ? `${vezes.get(f)}×` : 'fora'"
                    class="absolute-bottom-right q-ma-xs"
                  />
                </div>
              </div>
              <!-- uma foto nova, da galeria, nesta vaga -->
              <div class="col-4 col-sm-3">
                <q-card
                  v-ripple
                  flat
                  bordered
                  class="cursor-pointer text-primary"
                  @click="adicionarNaVaga"
                >
                  <q-responsive :ratio="1">
                    <div class="column flex-center">
                      <q-icon name="add" size="40px" />
                      <div class="text-weight-medium">Adicionar</div>
                    </div>
                  </q-responsive>
                </q-card>
              </div>
            </div>
          </q-card-section>
          <q-card-actions align="right">
            <q-btn v-close-popup flat label="Cancelar" color="grey-8" tabindex="-1" />
          </q-card-actions>
        </q-card>
      </q-dialog>
    </template>
  </div>
</template>
