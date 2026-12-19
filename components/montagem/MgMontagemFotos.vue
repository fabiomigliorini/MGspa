<script setup>
// Montagem de fotos para imprimir (TASK-324): as fotos chegam escolhidas e o cliente diz o layout
// das folhas para todas, N por folha ou um tamanho (10x15, 13x18… ou o personalizado). As folhas
// já vêm montadas, com as fotos na ordem, numa lista; tocar numa folha a abre no editor em tela
// cheia, com Cancelar e Confirmar: a folha troca o seu layout, e a foto tocada troca de tamanho (a
// folha dela vira misturada), gira, enquadra, fica inteira ou preenchendo, ganha mais uma cópia
// ou sai. A escolha do layout da folha e do tamanho da foto abre ali mesmo, no lugar da folha.
// Mexer numa folha rearruma só ela; o que não couber vai para uma folha nova logo depois, e o
// editor fica na folha e avisa. As folhas e o preço aparecem enquanto o cliente monta, e o
// Montar de novo volta ao começo. No fim, o PDF das folhas sai no evento `pronto`; o que fazer
// com ele (subir num pedido, imprimir) é de quem usa.
import { ref, computed, watch, markRaw, onMounted, onBeforeUnmount } from 'vue'
import { useQuasar } from 'quasar'
import { useRouter } from 'vue-router'
import { formataReal } from '@components/formatters'
import MgMontagemEditor from './MgMontagemEditor.vue'
import MgMontagemEscolha from './MgMontagemEscolha.vue'
import MgMontagemFolhas from './MgMontagemFolhas.vue'
import {
  FOLHAS,
  DPI_MINIMO,
  MISTURADA,
  chaveDoTamanho,
  colocar,
  copiar,
  copiarPagina,
  copiarPaginas,
  dpi,
  guardarPaginas,
  layoutCabe,
  montar,
  montarTodas,
  paginasDoLayout,
  restaurarPaginas,
  soltar,
  trocarLayout,
  trocarTamanho,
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
// { folha, layout, fotos: [chaves], paginas } (o modo livre vai em cada folha; o guardado antes
// dele tinha o livre e o antes da montagem toda)
const estado = defineModel('estado', { type: Object, default: null })
// adicionar: o cliente quer foto nova (o Adicionar da vaga vazia); quem usa abre a galeria, e
// elas chegam pelo fotos. update:folha: o cliente trocou a folha nos quadros
const emit = defineEmits(['pronto', 'cancelar', 'adicionar', 'update:folha'])

const $q = useQuasar()
const router = useRouter()

const folha = computed(() => FOLHAS[props.folha])

// ---- as etapas ----
// layout (para todas) → folhas. Das folhas, o Voltar vai para o layout de todas (onde se troca a
// folha); do layout, sai
const etapa = ref('lendo')
const voltar = () => {
  if (etapa.value !== 'folhas') {
    emit('cancelar')
    return
  }
  etapa.value = 'layout'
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
        paginas.value = semAFoto(paginas.value, lida)
        if (copiaAoAbrir) copiaAoAbrir = semAFoto(copiaAoAbrir, lida)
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

// a folha no modo livre não tem vaga: elas vão para as outras. Com uma folha aberta no editor, a
// que não ficou nela é avisada
const acrescentar = (novas) => {
  // veio do Adicionar de uma vaga: a primeira vai nela, se ela continua vazia
  const v = vagaDaNova
  vagaDaNova = null
  let resto = novas
  if (v && paginas.value.includes(v.pagina) && v.pagina.vazias.includes(v.vazia)) {
    colocar(v.pagina, v.vazia, { foto: novas[0] })
    resto = novas.slice(1)
  }
  if (resto.length) encaixarNovas(paginas.value, resto)
  const aberta = paginas.value[indice.value]
  if (!aberta) return
  const fora = novas.filter((f) => !aberta.itens.some((i) => i.foto === f))
  if (!fora.length) return
  const j = paginas.value.findIndex((p) => p.itens.some((i) => fora.includes(i.foto)))
  aviso.value =
    fora.length == 1
      ? `A foto nova foi para a folha ${j + 1}`
      : `As fotos novas foram para as folhas a partir da ${j + 1}`
}

// a foto saiu: as vagas dela ficam vazias (no modo livre, somem), e a folha que ficou sem foto
// nenhuma sai junto
const semAFoto = (lista, foto) =>
  lista.filter((p) => {
    if (p.antes) p.antes = semAFoto([p.antes], foto)[0] ?? null
    const saem = p.itens.filter((i) => i.foto === foto)
    if (!saem.length) return true
    p.itens = p.itens.filter((i) => i.foto !== foto)
    if (!p.livre) p.vazias.push(...saem.map(({ x, y, w, h }) => ({ x, y, w, h })))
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
const indice = ref(null) // a folha aberta no editor
const selecionado = ref(null)
const aviso = ref('') // a foto que foi para outra folha
let copiaAoAbrir = null // as folhas como estavam ao abrir o editor: o Cancelar volta a elas

const folhasComFoto = computed(() => paginas.value.filter((p) => p.itens.length))
const totalFotos = computed(() => folhasComFoto.value.reduce((n, p) => n + p.itens.length, 0))
// as fotos que vão sair borradas, de todas as folhas
const borradas = computed(
  () => paginas.value.flatMap((p) => p.itens).filter((i) => dpi(i) < DPI_MINIMO).length,
)
const preco = computed(() =>
  props.precoFolha ? props.precoFolha * folhasComFoto.value.length : null,
)

// ---- a escolha: o layout de todas (na página) e, na folha aberta, o layout dela ou o tamanho da
// foto tocada (na tela cheia, no lugar da folha) ----
// todas as fotos nesse layout; o mesmo de antes, com as folhas já montadas, volta para elas como
// estavam
const escolherTodas = (chave) => {
  if (chave !== layout.value || !paginas.value.length) {
    layout.value = chave
    paginas.value = montarTodas(fotos.value, chave, folha.value)
  }
  selecionado.value = null
  etapa.value = 'folhas'
  window.scrollTo({ top: 0 })
}

const escolha = ref(null) // { alvo: 'folha' | 'foto', item }, na tela cheia
const escolhaAberta = ref(null)
const abrirEscolha = (alvo, item = null) => {
  aviso.value = ''
  escolha.value = { alvo, item }
}
// o que está marcado: o layout da folha aberta ou o tamanho da foto
const marcado = computed(() => {
  const e = escolha.value
  if (!e) return null
  if (e.alvo === 'folha') return paginas.value[indice.value]?.layout
  return chaveDoTamanho(Math.round(e.item.w) / 10, Math.round(e.item.h) / 10)
})
// a folha nesse layout ou a foto nesse tamanho; a tela cheia volta para a folha
const escolherNaFolha = (chave) => {
  const { alvo, item } = escolha.value
  escolha.value = null
  if (alvo === 'folha') {
    if (chave !== paginas.value[indice.value].layout) {
      const n = trocarLayout(paginas.value, indice.value, chave, folha.value)
      avisarFora(n - 1)
    }
    selecionado.value = null
  } else {
    const n = paginas.value.length
    const j = trocarTamanho(paginas.value, indice.value, item, chave, folha.value)
    avisarFora(paginas.value.length - n, j, 'A foto')
    selecionado.value = j === indice.value ? item : null
  }
}

// ---- o editor: uma folha aberta, em tela cheia ----
// a cópia das folhas é de antes de abrir, para o Cancelar voltar a ela; o como estavam ao abrir
// (com a folha nova do Mais uma folha), para o voltar do celular saber se a folha mudou
const editor = ref(null)
let comoAbriu = ''
const assinatura = () => JSON.stringify(guardarPaginas(paginas.value))
const abrirFolha = (i, copia = copiarPaginas(paginas.value)) => {
  copiaAoAbrir = copia
  selecionado.value = null
  aviso.value = ''
  indice.value = i
  comoAbriu = assinatura()
  empilhar()
}
const fecharFolha = () => {
  desempilhar()
  copiaAoAbrir = null
  escolha.value = null
  selecionado.value = null
  aviso.value = ''
  indice.value = null
  guardar()
}
// a folha que ficou sem foto nenhuma sai (menos a única folha da montagem)
const confirmarFolha = () => {
  const p = paginas.value[indice.value]
  if (p && !p.itens.length && paginas.value.length > 1) paginas.value.splice(indice.value, 1)
  fecharFolha()
}
const cancelarFolha = () => {
  if (copiaAoAbrir) paginas.value = copiaAoAbrir
  fecharFolha()
}
// tirar a folha fecha o editor e fica: o Cancelar não passa por ela
const tirarFolha = () => {
  paginas.value.splice(indice.value, 1)
  fecharFolha()
}
// fechar sem o Confirmar (o Esc) é o Cancelar; na escolha do layout ou do tamanho, é o Voltar dela
const editorAberto = computed({
  get: () => etapa.value === 'folhas' && !!paginas.value[indice.value],
  set: (aberto) => {
    if (aberto) return
    if (escolha.value) escolhaAberta.value?.voltar()
    else cancelarFolha()
  },
})

// ---- o voltar do celular, com a tela cheia aberta ----
// abrir a folha põe uma entrada no histórico, na mesma URL, e o voltar a tira: ele fecha o que
// estiver por cima da folha, volta da escolha e, na folha, só fecha se ela não mudou; se mudou,
// pergunta se descarta. Enquanto a entrada existe, o router não ouve o voltar: ele navegaria para a
// mesma página e levaria a lista de folhas para o alto (e, sem a entrada, sairia do pedido)
let noHistorico = false
let saindo = false // o Confirmar e o Cancelar tirando a entrada: o voltar que vem não é do cliente
let descartando = null
const empilhar = () => {
  if (noHistorico) return
  window.history.pushState(window.history.state, '')
  noHistorico = true
  if (router) router.listening = false
}
const desempilhar = () => {
  if (!noHistorico) return
  noHistorico = false
  saindo = true
  window.history.back()
}
// o router volta a ouvir depois que todos ouviram este voltar (a ordem entre eles muda de um
// navegador para outro), se a entrada não voltou
const ouvirDeNovo = () =>
  setTimeout(() => {
    if (router && !noHistorico) router.listening = true
  })
const aoVoltar = () => {
  if (!saindo && !noHistorico) return
  ouvirDeNovo()
  if (saindo) {
    saindo = false
    return
  }
  noHistorico = false
  if (descartando) {
    descartando.hide()
  } else if (escolhendoFoto.value) {
    escolhendoFoto.value = false
  } else if (editor.value?.fecharJanela()) {
    // fechou o Enquadrar ou a pergunta aberta por cima da folha
  } else if (escolha.value) {
    escolhaAberta.value?.voltar()
  } else if (assinatura() === comoAbriu) {
    cancelarFolha()
    return
  } else {
    descartando = $q
      .dialog({
        title: 'Descartar o que mudou nesta folha?',
        message: 'A folha volta a ficar como estava quando você abriu.',
        ok: 'Descartar',
        cancel: 'Continuar',
      })
      .onOk(cancelarFolha)
      .onDismiss(() => {
        descartando = null
      })
  }
  // a tela cheia continua aberta: o próximo voltar também fica nela
  empilhar()
}
// a mudança mandou foto para outra folha: o editor fica nesta e avisa. j é a folha onde ficou a
// foto (o que) e novas, quantas folhas apareceram logo depois desta
const avisarFora = (novas, j = indice.value, oQue = null) => {
  if (j !== indice.value) aviso.value = `${oQue} foi para a folha ${j + 1}`
  else if (novas == 1) aviso.value = `O que não coube foi para a folha ${indice.value + 2}`
  else if (novas > 1) {
    aviso.value = `O que não coube foi para as folhas ${indice.value + 2} a ${indice.value + novas + 1}`
  } else aviso.value = ''
}

const maisUmaCopia = (item) => {
  const n = paginas.value.length
  const j = copiar(paginas.value, indice.value, item, folha.value)
  avisarFora(paginas.value.length - n, j, 'A cópia')
  selecionado.value = null
}

// a folha nova vai no fim, no layout da última (a misturada não tem vagas: vem no de quem
// começou), e já abre no editor: o Cancelar faz ela não ficar
const adicionarFolha = () => {
  const copia = copiarPaginas(paginas.value)
  const ultima = paginas.value[paginas.value.length - 1]?.layout
  const l = ultima && ultima !== MISTURADA ? ultima : layout.value
  paginas.value.push(...paginasDoLayout(l, [], folha.value))
  abrirFolha(paginas.value.length - 1, copia)
}

// volta ao começo: todas as fotos no layout de todas, na ordem, como quando a montagem abriu
const montarDeNovo = () => {
  $q.dialog({
    title: 'Montar de novo?',
    message:
      'Todas as fotos voltam para as folhas como no começo, na ordem. As fotos tiradas voltam, e ' +
      'as cópias a mais e os ajustes se perdem.',
    cancel: true,
  }).onOk(() => {
    paginas.value = montarTodas(fotos.value, layout.value, folha.value)
  })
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

// modo livre da folha aberta: ela guarda como estava, para voltar ao encaixe
const entrarLivre = () => {
  soltar(paginas.value[indice.value])
  selecionado.value = null
  aviso.value = ''
}
// sem o como estava (o guardado de antes do modo livre por folha), as fotos dela se encaixam de
// novo no layout de quem começou
const voltarAoEncaixe = () => {
  const p = paginas.value[indice.value]
  const novas = p.antes
    ? [copiarPagina(p.antes)]
    : montar(
        p.itens.map((i) => i.foto),
        layout.value,
        folha.value,
      )
  paginas.value.splice(indice.value, 1, ...novas)
  avisarFora(novas.length - 1)
  selecionado.value = null
}

// ---- o estado, para quem usa guardar ----
// com uma folha aberta no editor, guarda só no Confirmar ou no Cancelar
const guardar = () => {
  if (indice.value !== null) return
  estado.value = {
    folha: props.folha,
    layout: layout.value,
    fotos: fotos.value.map((f) => f.id),
    paginas: guardarPaginas(paginas.value),
  }
}
watch([paginas, layout], guardar, { deep: true })

// a folha mudou (o cliente trocou o papel): monta de novo no mesmo layout, se ele couber
watch(
  () => props.folha,
  () => {
    if (!layout.value) return
    selecionado.value = null
    indice.value = null
    escolha.value = null
    copiaAoAbrir = null
    if (layoutCabe(layout.value, folha.value)) {
      paginas.value = montarTodas(fotos.value, layout.value, folha.value)
    } else {
      layout.value = null
      paginas.value = []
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
  window.addEventListener('popstate', aoVoltar)
  await sincronizar()
  const e = estado.value
  if (e?.paginas?.length && e.layout && e.folha === props.folha) {
    const daChave = (chave) => lidas.get(chave) || null
    layout.value = e.layout
    paginas.value = restaurarPaginas(e.paginas, daChave).filter(
      (p) => p.itens.length || p.vazias.length,
    )
    // o guardado antes do modo livre por folha: livre era a montagem toda
    if (e.livre) for (const p of paginas.value) p.livre = true
    // as fotos que chegaram depois de guardar entram no fim
    const ja = new Set(e.fotos || [])
    const novas = fotos.value.filter((f) => !ja.has(f.id))
    if (novas.length) acrescentar(novas)
    if (paginas.value.length) {
      etapa.value = 'folhas'
      return
    }
  }
  layout.value = null
  etapa.value = 'layout'
})

onBeforeUnmount(() => {
  window.removeEventListener('popstate', aoVoltar)
  if (router && (noHistorico || saindo)) router.listening = true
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

    <!-- 1. o layout de todas (e, em cima, o tamanho da folha) -->
    <MgMontagemEscolha
      v-else-if="etapa === 'layout'"
      alvo="todas"
      :folha="folha"
      :marcado="layout"
      :quantas="fotos.length"
      :folhas="folhas"
      :disable="lendo"
      @escolher="escolherTodas"
      @voltar="voltar"
      @trocar-folha="(tamanho) => emit('update:folha', tamanho)"
    />

    <!-- 2. as folhas: tocar numa abre o editor -->
    <template v-else-if="etapa === 'folhas'">
      <div class="text-body2 text-grey-7 q-mb-md">Toque numa folha para mexer nas fotos dela.</div>
      <MgMontagemFolhas
        :paginas="paginas"
        :folha="folha"
        @abrir="abrirFolha"
        @adicionar="adicionarFolha"
      />

      <div v-if="borradas" class="text-caption text-orange-9 text-center q-mt-md">
        <q-icon name="warning" />
        {{ borradas == 1 ? '1 foto vai sair borrada' : `${borradas} fotos vão sair borradas` }}
        (as folhas com !): a foto é pequena para o tamanho.
      </div>

      <div class="row justify-center q-mt-md">
        <q-btn
          flat
          no-caps
          color="primary"
          icon="restart_alt"
          label="Montar de novo"
          :disable="gerando || lendo"
          @click="montarDeNovo"
        />
      </div>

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
        <q-card flat class="column no-wrap" style="width: 600px; max-width: 100vw">
          <q-card-section>
            <div class="text-h6">Qual foto vai aqui?</div>
          </q-card-section>
          <q-card-section class="col scroll q-pt-none">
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

    <!-- a folha aberta, em tela cheia -->
    <q-dialog
      v-model="editorAberto"
      maximized
      transition-show="slide-up"
      transition-hide="slide-down"
    >
      <q-card flat class="column no-wrap full-height">
        <!-- fechando (o deslizar para baixo), a janela sai vazia: a folha já pode ter saído -->
        <!-- o layout da folha ou o tamanho da foto, no lugar da folha; o Voltar volta para ela -->
        <div v-if="indice !== null && escolha" class="col scroll">
          <MgMontagemEscolha
            ref="escolhaAberta"
            :alvo="escolha.alvo"
            :item="escolha.item"
            :folha="folha"
            :marcado="marcado"
            class="q-pa-md q-mx-auto"
            style="max-width: 1086px"
            @escolher="escolherNaFolha"
            @voltar="escolha = null"
          />
        </div>
        <MgMontagemEditor
          v-else-if="indice !== null"
          ref="editor"
          v-model:paginas="paginas"
          v-model:selecionado="selecionado"
          v-model:aviso="aviso"
          :indice="indice"
          :folha="folha"
          class="col"
          style="min-height: 0"
          @tamanho="(item) => abrirEscolha('foto', item)"
          @copia="maisUmaCopia"
          @layout="abrirEscolha('folha')"
          @vaga="abrirVaga"
          @soltar="entrarLivre"
          @reencaixar="voltarAoEncaixe"
          @tirar-folha="tirarFolha"
          @cancelar="cancelarFolha"
          @confirmar="confirmarFolha"
        />
      </q-card>
    </q-dialog>
  </div>
</template>
