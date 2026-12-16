<script setup>
// Montagem de fotos para imprimir (TASK-324): o cliente escolhe a folha (A4 ou A3), as fotos da
// galeria e, para cada foto, o tamanho: um tamanho padrão (10x15, 13x18…) ou N por folha, com a
// foto inteira ou preenchendo a vaga. A foto que vai ser cortada passa pela tela de corte, com a
// moldura no meio. A escolha da foto anterior já vem marcada, e um atalho usa a mesma escolha em
// todas as que faltam. O encaixe na folha é automático (encaixe.js), e o editor mostra as folhas
// para o cliente ajustar. No fim, o PDF das folhas sai no evento `pronto`; o que fazer com ele
// (subir num pedido, imprimir) é de quem usa.
import { ref, reactive, computed, watch, onBeforeUnmount } from 'vue'
import { useQuasar } from 'quasar'
import MgInput from '@components/MgInput.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgMontagemCorte from './MgMontagemCorte.vue'
import MgMontagemEditor from './MgMontagemEditor.vue'
import {
  FOLHAS,
  TAMANHOS,
  GRADES,
  POR_FOLHA,
  DPI_MINIMO,
  MEDIDA_MINIMA,
  area,
  cabe,
  chaveDoTamanho,
  corteCentral,
  deitada,
  dpiDaEscolha,
  medidaDe,
  montar,
  proporcaoDoCorte,
  quantasCabem,
  tamanhoDe,
  vagasDaGrade,
} from './encaixe'
import { lerFoto, liberarFoto, gerarPdf } from './imagens'

const props = defineProps({
  // o maior PDF que quem usa aceita, em bytes (o envio do pedido tem limite)
  tamanhoMaximo: { type: Number, default: null },
})
const emit = defineEmits(['pronto', 'cancelar'])

const $q = useQuasar()

// ---- as etapas ----
// folha → fotos → (para cada foto: tamanho ou N por folha → [encaixe] → [corte] → copias) → editor
const etapa = ref('folha')
const historico = ref([]) // [{ etapa, indice }]
const indice = ref(0) // a foto da vez
const ir = (proxima) => {
  historico.value.push({ etapa: etapa.value, indice: indice.value })
  etapa.value = proxima
  window.scrollTo({ top: 0 })
}
const voltar = () => {
  const anterior = historico.value.pop()
  if (!anterior) {
    emit('cancelar')
    return
  }
  etapa.value = anterior.etapa
  indice.value = anterior.indice
  window.scrollTo({ top: 0 })
}
const ETAPAS_DA_FOTO = ['tamanho', 'personalizado', 'encaixe', 'corte', 'copias']

// ---- a folha ----
const chaveFolha = ref(null)
const folha = computed(() => FOLHAS[chaveFolha.value] || null)

const escolherFolha = (chave) => {
  if (chave !== chaveFolha.value) {
    chaveFolha.value = chave
    // o tamanho que não cabe na folha nova volta a ser escolhido; o recorte que preenche a vaga
    // segue a vaga nova
    for (const f of fotos.value) {
      if (f.modo === 'tamanho' && !cabe(tamanhoDe(f.tamanho), folha.value)) f.definida = false
      else if (f.modo === 'grade') ajustarCorte(f)
    }
  }
  ir('fotos')
  // a primeira vez, o toque já abre a galeria
  if (!fotos.value.length) escolherFotos()
}

// ---- as fotos ----
// { id, arquivo, nome, largura, altura, previa, modo: 'tamanho' | 'grade', tamanho, porFolha,
//   preencher, girada, corte, copias, definida }
const fotos = ref([])
const fotoAtual = computed(() => fotos.value[indice.value] || null)
const inputFotos = ref(null)
const lendo = ref(false)
let contador = 0

const escolherFotos = () => inputFotos.value?.click()

const aoEscolher = async (evento) => {
  const arquivos = [...(evento.target.files || [])]
  evento.target.value = ''
  if (!arquivos.length) return
  lendo.value = true
  const novas = []
  try {
    for (const arquivo of arquivos) {
      try {
        const lida = await lerFoto(arquivo)
        novas.push(
          reactive({
            id: ++contador,
            ...lida,
            modo: null,
            tamanho: null,
            porFolha: null,
            preencher: null,
            girada: false,
            corte: null,
            copias: 1,
            definida: false,
          }),
        )
      } catch (e) {
        $q.notify({
          color: 'red-5',
          message: e.aviso ? e.message : `Não consegui abrir a foto ${arquivo.name}.`,
          timeout: 6000,
        })
      }
    }
  } finally {
    lendo.value = false
  }
  if (!novas.length) return
  fotos.value.push(...novas)
  abrirFoto(fotos.value.indexOf(novas[0]))
}

const tirarFoto = (foto) => {
  liberarFoto(foto)
  fotos.value = fotos.value.filter((f) => f !== foto)
  historico.value = historico.value.filter((h) => h.etapa === 'folha' || h.etapa === 'fotos')
}

// o recorte casa com a proporção pedida; se não casa (mudou o tamanho ou a folha), vai para o meio
const ajustarCorte = (foto) => {
  const p = proporcaoDoCorte(foto, folha.value)
  const c = foto.corte
  if (!p) {
    foto.corte = { x: 0, y: 0, w: 1, h: 1 }
    return
  }
  const atual = c ? (c.w * foto.largura) / (c.h * foto.altura) : null
  if (!atual || Math.abs(atual - p) > 0.01) foto.corte = corteCentral(foto, p)
}

// no N por folha a moldura começa na da vaga; no mosaico, segue a foto (a deitada vai numa vaga
// deitada)
const giradaDaGrade = (foto) => !!GRADES[foto.porFolha].mosaico && deitada(foto)

// a escolha da foto anterior já vem marcada; a moldura segue a foto (deitada no tamanho padrão)
const anteriorDe = (i) =>
  [...fotos.value.slice(0, i)].reverse().find((f) => f.definida) ||
  fotos.value.find((f, j) => j !== i && f.definida) ||
  null

const copiarEscolha = (foto, modelo) => {
  foto.modo = modelo.modo
  foto.tamanho = modelo.tamanho
  foto.porFolha = modelo.porFolha
  foto.preencher = modelo.preencher
  foto.copias = modelo.copias
  foto.girada = foto.modo === 'tamanho' ? deitada(foto) : giradaDaGrade(foto)
  foto.corte = null
  ajustarCorte(foto)
}

const abrirFoto = (i) => {
  indice.value = i
  const foto = fotos.value[i]
  const modelo = anteriorDe(i)
  if (!foto.definida && modelo) copiarEscolha(foto, modelo)
  ir('tamanho')
}

// a foto terminou: a próxima que falta, ou as folhas
const proxima = () => {
  const depois = fotos.value.findIndex((f, j) => j > indice.value && !f.definida)
  const qualquer = fotos.value.findIndex((f) => !f.definida)
  const j = depois >= 0 ? depois : qualquer
  if (j >= 0) abrirFoto(j)
  else abrirEditor()
}

const continuar = () => {
  const j = fotos.value.findIndex((f) => !f.definida)
  if (j >= 0) abrirFoto(j)
  else abrirEditor()
}

const faltam = computed(() => fotos.value.filter((f) => !f.definida).length)
const modeloDaVez = computed(() => (fotoAtual.value ? anteriorDe(indice.value) : null))

// o atalho: a escolha da anterior em todas as que faltam, com o recorte no meio (o editor ajusta)
const usarEmTodas = () => {
  const modelo = modeloDaVez.value
  for (const f of fotos.value.filter((x) => !x.definida)) {
    copiarEscolha(f, modelo)
    f.definida = true
  }
  abrirEditor()
}

const descricao = (foto) => {
  if (!foto.modo) return null
  let texto
  if (foto.modo === 'tamanho') {
    texto = medidaDe(foto.tamanho)
  } else {
    texto = `${tituloDaGrade(foto.porFolha)} · ${foto.preencher ? 'preenchendo a vaga' : 'inteira'}`
  }
  return `${texto} · ${foto.copias == 1 ? '1 cópia' : `${foto.copias} cópias`}`
}

// ---- o tamanho da foto ----
const tituloDaGrade = (chave) => {
  const g = GRADES[chave]
  return g.nome ? `${g.n} por folha, ${g.nome}` : `${g.n} por folha`
}
const cm = (mm) => (Math.round(mm) / 10).toFixed(1).replace('.', ',')

const cabemPorTamanho = computed(() =>
  folha.value
    ? Object.fromEntries(TAMANHOS.map((t) => [t.tamanho, quantasCabem(t, folha.value)]))
    : {},
)

// tamanho que não cabe na folha fica desabilitado, com o motivo; foto pequena avisa, sem impedir
const opcoesTamanho = computed(() =>
  TAMANHOS.map((t) => {
    const cabem = cabemPorTamanho.value[t.tamanho]
    const borrada =
      !!fotoAtual.value &&
      dpiDaEscolha(fotoAtual.value, { modo: 'tamanho', tamanho: t.tamanho }, folha.value) <
        DPI_MINIMO
    return {
      ...t,
      cabem,
      borrada,
      desabilitado: !cabem,
      motivo: !cabem
        ? chaveFolha.value === 'A4'
          ? 'Não cabe no A4: só no A3'
          : `Não cabe no ${chaveFolha.value}`
        : null,
    }
  }),
)

const escolherTamanho = (t) => {
  if (t.desabilitado) return
  const foto = fotoAtual.value
  if (foto.modo !== 'tamanho' || foto.tamanho !== t.tamanho) {
    foto.modo = 'tamanho'
    foto.tamanho = t.tamanho
    foto.girada = deitada(foto)
  }
  ajustarCorte(foto)
  ir('corte')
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

// o ícone do mosaico: a folha deitada, com a vaga grande de pé e as duas deitadas
const desenhoDoMosaico = () => {
  const [grande, pequena] = vagasDaGrade('mosaico', folha.value)
  const W = folha.value.altura / 10
  const H = folha.value.largura / 10
  const borda = H * 0.07
  const espaco = H * 0.06
  const r = (v) => +v.toFixed(2)
  const larguras = W - 2 * borda - 3 * espaco
  const wg = (larguras * grande.w) / (grande.w + pequena.w)
  const wp = larguras - wg
  const hg = H - 2 * borda - 2 * espaco
  const hp = (hg - espaco) / 2
  const x = borda + espaco
  const y = borda + espaco
  const vagas = [
    [x, y, wg, hg],
    [x + wg + espaco, y, wp, hp],
    [x + wg + espaco, y + hp + espaco, wp, hp],
  ]
  let d = `M0,0H${r(W)}V${r(H)}H0Z M${r(borda)},${r(borda)}V${r(H - borda)}H${r(W - borda)}V${r(borda)}Z`
  for (const [vx, vy, vw, vh] of vagas) d += ` M${r(vx)},${r(vy)}h${r(vw)}v${r(vh)}h${r(-vw)}Z`
  return `${d}@@fill-rule:evenodd|0 0 ${r(W)} ${r(H)}`
}

// ---- o tamanho personalizado: largura × altura em cm, que funciona igual aos padrões ----
const personalizado = ref({ largura: null, altura: null })
const personalizadoDaFoto = computed(() => {
  const foto = fotoAtual.value
  if (foto?.modo !== 'tamanho') return null
  const t = tamanhoDe(foto.tamanho)
  return t.personalizado ? t : null
})

const abrirPersonalizado = () => {
  const t = personalizadoDaFoto.value
  personalizado.value = t
    ? { largura: t.largura / 10, altura: t.altura / 10 }
    : { largura: null, altura: null }
  ir('personalizado')
}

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
    dpiDaEscolha(fotoAtual.value, { modo: 'tamanho', tamanho: medida.value.tamanho }, folha.value) <
      DPI_MINIMO,
)

const confirmarPersonalizado = () => {
  if (!medidaCabe.value) return
  escolherTamanho(medida.value)
}

const opcoesPorFolha = computed(() =>
  POR_FOLHA.map((chave) => {
    const [v, pequena] = vagasDaGrade(chave, folha.value)
    const foto = fotoAtual.value
    const borrada =
      !!foto &&
      dpiDaEscolha(foto, { modo: 'grade', porFolha: chave, preencher: true }, folha.value) <
        DPI_MINIMO
    return {
      chave,
      titulo: tituloDaGrade(chave),
      icone: desenhoDaGrade(chave),
      medida: GRADES[chave].mosaico
        ? `Uma de pé de ${cm(v.w)} × ${cm(v.h)} cm e duas deitadas de ` +
          `${cm(pequena.w)} × ${cm(pequena.h)} cm`
        : `Vagas de ${cm(v.w)} × ${cm(v.h)} cm`,
      borrada,
    }
  }),
)

const escolherPorFolha = (chave) => {
  const foto = fotoAtual.value
  if (foto.modo !== 'grade' || foto.porFolha !== chave) {
    foto.modo = 'grade'
    foto.porFolha = chave
    foto.girada = giradaDaGrade(foto)
  }
  ir('encaixe')
}

// os ícones da foto na vaga (não existem prontos): a vaga em pé, com a foto deitada inteira no
// meio, ou cheia, com as sobras cortadas apagadas dos lados
const ICONE_INTEIRA =
  'M5,1.5H19V22.5H5Z M6.4,2.9V21.1H17.6V2.9ZM7.6,8.3H16.4V15.7H7.6ZM8.66,14.66L10.94,11.41L12.53,13.48L13.76,12.3L15.34,14.66ZM13.13,10.52a0.81,0.81 0 1 0 1.62,0a0.81,0.81 0 1 0 -1.62,0Z@@fill-rule:evenodd|0 0 24 24'
const ICONE_PREENCHER =
  'M5,1.5H19V22.5H5ZM6.8,19.6L10.2,11.2L12.8,15.6L14.6,13L17.2,19.6ZM14.2,6.8a1.5,1.5 0 1 0 3,0a1.5,1.5 0 1 0 -3,0Z@@fill-rule:evenodd&&M0,1.5H4.3V22.5H0Z M19.7,1.5H24V22.5H19.7Z@@opacity:0.3|0 0 24 24'

const escolherEncaixe = (preencher) => {
  const foto = fotoAtual.value
  foto.preencher = preencher
  ajustarCorte(foto)
  ir(preencher ? 'corte' : 'copias')
}

// ---- o corte ----
const girarMoldura = () => {
  const foto = fotoAtual.value
  foto.girada = !foto.girada
  foto.corte = corteCentral(foto, proporcaoDoCorte(foto, folha.value))
}
const alturaCorte = computed(() => Math.round(Math.min(460, $q.screen.height * 0.55)))
// a foto da vez, grande o bastante para conferir, sem empurrar as opções para longe
const alturaFoto = computed(() => Math.round(Math.max(180, Math.min(360, $q.screen.height * 0.32))))

// ---- as cópias ----
const MAXIMO_COPIAS = 100
const quantidade = ref(1)
const regraCopias = (v) =>
  (v >= 1 && v <= MAXIMO_COPIAS && Number.isInteger(+v)) || `De 1 a ${MAXIMO_COPIAS} cópias`

// a etapa começa na quantidade que a foto já tem (a da anterior, na primeira vez)
// a quantidade que vem no campo: a da foto, se ela já foi escolhida. No N por folha, a foto que
// abre uma folha nova vem com a folha inteira (N) e a que entra numa folha começada vem com 1. O
// mosaico junta fotos diferentes: não enche a folha com a mesma.
const sugestaoDeCopias = (foto) => {
  if (foto.definida || foto.modo !== 'grade' || GRADES[foto.porFolha].mosaico) {
    return foto.copias || 1
  }
  const ocupadas = fotos.value
    .filter((f) => f !== foto && f.definida && f.modo === 'grade' && f.porFolha === foto.porFolha)
    .reduce((soma, f) => soma + (parseInt(f.copias) || 0), 0)
  const { n } = GRADES[foto.porFolha]
  return ocupadas % n === 0 ? n : 1
}

watch([etapa, indice], () => {
  if (etapa.value === 'copias' && fotoAtual.value) {
    quantidade.value = sugestaoDeCopias(fotoAtual.value)
  }
})

const somarCopias = (n) => {
  const atual = parseInt(quantidade.value) || 0
  quantidade.value = Math.min(MAXIMO_COPIAS, Math.max(1, atual + n))
}

const confirmarQuantidade = () => {
  if (regraCopias(quantidade.value) !== true) return
  const foto = fotoAtual.value
  foto.copias = parseInt(quantidade.value)
  foto.definida = true
  proxima()
}

// a foto já recortada, como vai sair no papel, para conferir junto das cópias
const LADO_RECORTE = 900
const recorte = computed(() => {
  const foto = fotoAtual.value
  if (etapa.value !== 'copias' || !foto?.corte) return null
  const img = foto.previa
  const sw = foto.corte.w * img.naturalWidth
  const sh = foto.corte.h * img.naturalHeight
  const escala = Math.min(1, LADO_RECORTE / Math.max(sw, sh))
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(sw * escala))
  canvas.height = Math.max(1, Math.round(sh * escala))
  const ctx = canvas.getContext('2d')
  ctx.drawImage(
    img,
    foto.corte.x * img.naturalWidth,
    foto.corte.y * img.naturalHeight,
    sw,
    sh,
    0,
    0,
    canvas.width,
    canvas.height,
  )
  return canvas.toDataURL('image/jpeg', 0.85)
})

// ---- o editor ----
const paginas = ref([])
const livre = ref(false)
let montada = null

// o que muda as folhas: mudou, monta de novo (o que foi ajustado no editor se perde)
const assinatura = () =>
  JSON.stringify([
    chaveFolha.value,
    fotos.value.map((f) => [
      f.id,
      f.modo,
      f.tamanho,
      f.porFolha,
      f.preencher,
      f.girada,
      f.corte,
      f.copias,
    ]),
  ])

const remontar = () => {
  paginas.value = montar(
    fotos.value.filter((f) => f.definida),
    folha.value,
  )
  livre.value = false
  montada = assinatura()
}

const abrirEditor = () => {
  if (assinatura() !== montada) remontar()
  ir('editor')
}

const totalFotos = computed(() => paginas.value.reduce((n, p) => n + p.itens.length, 0))

// ---- o PDF ----
const gerando = ref(false)
const progresso = ref({ atual: 0, total: 0 })

const concluir = async () => {
  if (gerando.value || !paginas.value.length) return
  gerando.value = true
  progresso.value = { atual: 0, total: paginas.value.length }
  try {
    const pdf = await gerarPdf(paginas.value, folha.value, {
      tamanhoMaximo: props.tamanhoMaximo,
      aoProgredir: (atual, total) => {
        progresso.value = { atual, total }
      },
    })
    const n = paginas.value.length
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

onBeforeUnmount(() => {
  for (const f of fotos.value) liberarFoto(f)
})
</script>

<template>
  <div>
    <input
      ref="inputFotos"
      type="file"
      multiple
      accept="image/jpeg,image/png,image/webp"
      class="hidden"
      @change="aoEscolher"
    />

    <!-- a foto da vez em cima de cada escolha dela: inteira, e já recortada nas cópias (no corte, a
    própria tela mostra) -->
    <div v-if="fotoAtual && ETAPAS_DA_FOTO.includes(etapa)" class="q-mb-md">
      <q-card v-if="etapa !== 'corte'" flat bordered class="bg-grey-3 q-pa-sm">
        <q-img
          :src="recorte || fotoAtual.previa.src"
          :alt="fotoAtual.nome"
          fit="contain"
          :style="{ height: `${alturaFoto}px` }"
        />
      </q-card>
      <div class="q-mt-xs">
        <div class="text-body2 ellipsis">{{ fotoAtual.nome }}</div>
        <div class="text-caption text-grey-7">
          Foto {{ indice + 1 }} de {{ fotos.length }} · folha {{ folha.tamanho }}
        </div>
      </div>
    </div>

    <!-- 1. a folha -->
    <template v-if="etapa === 'folha'">
      <div class="text-h6">Em qual folha?</div>
      <div class="text-body2 text-grey-7 q-mb-md">
        Você escolhe as fotos e o tamanho de cada uma, e elas se encaixam sozinhas na folha.
      </div>
      <q-list bordered separator class="rounded-borders bg-white">
        <q-item
          v-for="f in Object.values(FOLHAS)"
          :key="f.tamanho"
          v-ripple
          clickable
          :active="chaveFolha === f.tamanho"
          active-class="bg-blue-1 text-primary"
          class="q-py-md"
          @click="escolherFolha(f.tamanho)"
        >
          <q-item-section avatar>
            <q-icon name="crop_portrait" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-body1">{{ f.tamanho }}</q-item-label>
            <q-item-label caption>
              {{ String(f.largura / 10).replace('.', ',') }} ×
              {{ String(f.altura / 10).replace('.', ',') }} cm
            </q-item-label>
          </q-item-section>
          <q-item-section side>
            <q-icon
              :name="chaveFolha === f.tamanho ? 'check_circle' : 'chevron_right'"
              :color="chaveFolha === f.tamanho ? 'primary' : 'grey-5'"
            />
          </q-item-section>
        </q-item>
      </q-list>
    </template>

    <!-- 2. as fotos -->
    <template v-else-if="etapa === 'fotos'">
      <div v-if="lendo" class="text-center q-pa-xl">
        <q-spinner color="primary" size="40px" />
        <div class="text-body2 text-grey-7 q-mt-sm">Abrindo as fotos…</div>
      </div>

      <q-card v-else-if="!fotos.length" flat bordered class="q-pa-lg text-center">
        <q-icon name="add_photo_alternate" color="primary" size="64px" />
        <div class="text-h6 q-mt-sm">Quais fotos?</div>
        <div class="text-body2 text-grey-7 q-mt-sm">
          Marque uma ou várias fotos na galeria. Depois você escolhe o tamanho de cada uma.
        </div>
        <q-btn
          unelevated
          color="primary"
          size="lg"
          icon="photo_library"
          label="Escolher fotos"
          class="q-mt-lg full-width"
          @click="escolherFotos"
        />
      </q-card>

      <template v-else>
        <div class="text-h6 q-mb-sm">Suas fotos · folha {{ folha.tamanho }}</div>
        <div class="row q-col-gutter-sm">
          <div v-for="(f, i) in fotos" :key="f.id" class="col-6 col-sm-4">
            <q-card flat bordered>
              <q-img :src="f.previa.src" :ratio="1" class="cursor-pointer" @click="abrirFoto(i)" />
              <q-item dense class="q-px-sm">
                <q-item-section>
                  <q-item-label caption :class="f.definida ? 'text-grey-8' : 'text-orange-9'">
                    {{ f.definida ? descricao(f) : 'Falta escolher o tamanho' }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="close"
                    :aria-label="`Tirar a foto ${i + 1}`"
                    @click="tirarFoto(f)"
                  >
                    <q-tooltip>Tirar a foto</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
            </q-card>
          </div>
        </div>

        <q-btn
          outline
          color="primary"
          size="lg"
          icon="add"
          label="Adicionar fotos"
          class="full-width q-mt-md"
          @click="escolherFotos"
        />
      </template>
    </template>

    <!-- 3. o tamanho da foto: várias por folha à esquerda, os tamanhos padrão à direita -->
    <template v-else-if="etapa === 'tamanho'">
      <div class="text-h6 q-mb-sm">Qual o tamanho desta foto?</div>
      <div class="row q-col-gutter-md">
        <div class="col-12 col-sm-6">
          <q-card flat bordered>
            <q-item-label header>Várias por folha</q-item-label>
            <q-list separator>
              <q-item
                v-for="o in opcoesPorFolha"
                :key="o.chave"
                v-ripple
                clickable
                :active="fotoAtual.modo === 'grade' && fotoAtual.porFolha === o.chave"
                active-class="bg-blue-1 text-primary"
                class="q-py-md"
                @click="escolherPorFolha(o.chave)"
              >
                <q-item-section avatar>
                  <q-icon
                    :name="o.icone"
                    size="40px"
                    :color="
                      fotoAtual.modo === 'grade' && fotoAtual.porFolha === o.chave
                        ? 'primary'
                        : 'grey-6'
                    "
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-body1">{{ o.titulo }}</q-item-label>
                  <q-item-label caption>{{ o.medida }}</q-item-label>
                  <q-item-label v-if="o.borrada" caption class="text-orange-9">
                    Foto pequena para este tamanho: vai sair borrada
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon
                    :name="
                      fotoAtual.modo === 'grade' && fotoAtual.porFolha === o.chave
                        ? 'check_circle'
                        : 'chevron_right'
                    "
                    :color="
                      fotoAtual.modo === 'grade' && fotoAtual.porFolha === o.chave
                        ? 'primary'
                        : 'grey-5'
                    "
                  />
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
        <div class="col-12 col-sm-6">
          <q-card flat bordered>
            <q-item-label header>Tamanho padrão</q-item-label>
            <q-list separator>
              <q-item
                v-for="t in opcoesTamanho"
                :key="t.tamanho"
                v-ripple
                clickable
                :disable="t.desabilitado"
                :active="fotoAtual.modo === 'tamanho' && fotoAtual.tamanho === t.tamanho"
                active-class="bg-blue-1 text-primary"
                class="q-py-md"
                @click="escolherTamanho(t)"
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
                  <q-item-label v-if="t.borrada && !t.desabilitado" caption class="text-orange-9">
                    Foto pequena para este tamanho: vai sair borrada
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon
                    :name="
                      fotoAtual.modo === 'tamanho' && fotoAtual.tamanho === t.tamanho
                        ? 'check_circle'
                        : 'chevron_right'
                    "
                    :color="
                      fotoAtual.modo === 'tamanho' && fotoAtual.tamanho === t.tamanho
                        ? 'primary'
                        : 'grey-5'
                    "
                  />
                </q-item-section>
              </q-item>
              <q-item
                v-ripple
                clickable
                :active="!!personalizadoDaFoto"
                active-class="bg-blue-1 text-primary"
                class="q-py-md"
                @click="abrirPersonalizado"
              >
                <q-item-section>
                  <q-item-label class="text-body1">Tamanho personalizado</q-item-label>
                  <q-item-label caption>
                    <template v-if="personalizadoDaFoto">
                      {{ medidaDe(personalizadoDaFoto.tamanho) }}
                    </template>
                    <template v-else>Você digita a largura e a altura</template>
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon
                    :name="personalizadoDaFoto ? 'check_circle' : 'chevron_right'"
                    :color="personalizadoDaFoto ? 'primary' : 'grey-5'"
                  />
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>
        </div>
      </div>

      <q-btn
        v-if="modeloDaVez && faltam > 1"
        outline
        no-caps
        color="primary"
        class="full-width q-mt-md q-py-sm"
        @click="usarEmTodas"
      >
        <div>
          <div>Usar em todas as que faltam ({{ faltam }})</div>
          <div class="text-caption text-grey-7">{{ descricao(modeloDaVez) }}</div>
        </div>
      </q-btn>
    </template>

    <!-- 3a. o tamanho personalizado -->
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
    </q-form>

    <!-- 3b. a foto na vaga: dois quadros lado a lado -->
    <template v-else-if="etapa === 'encaixe'">
      <div class="text-h6 q-mb-sm">Como a foto fica na vaga?</div>
      <div class="row q-col-gutter-md">
        <div class="col-6">
          <q-card
            v-ripple
            flat
            bordered
            class="cursor-pointer full-height q-pa-md text-center"
            :class="{ 'bg-blue-1': fotoAtual.preencher === false }"
            @click="escolherEncaixe(false)"
          >
            <q-icon :name="ICONE_INTEIRA" color="primary" size="72px" />
            <div class="text-h6 text-weight-bold text-primary q-mt-sm">Foto inteira</div>
            <div class="text-body2 text-grey-8 q-mt-xs">
              Aparece toda, e sobra borda branca na vaga
            </div>
          </q-card>
        </div>
        <div class="col-6">
          <q-card
            v-ripple
            flat
            bordered
            class="cursor-pointer full-height q-pa-md text-center"
            :class="{ 'bg-blue-1': fotoAtual.preencher === true }"
            @click="escolherEncaixe(true)"
          >
            <q-icon :name="ICONE_PREENCHER" color="primary" size="72px" />
            <div class="text-h6 text-weight-bold text-primary q-mt-sm">Preencher a vaga</div>
            <div class="text-body2 text-grey-8 q-mt-xs">
              Ocupa a vaga toda: as sobras da foto são cortadas, sem distorcer
            </div>
          </q-card>
        </div>
      </div>
    </template>

    <!-- 4. o corte -->
    <template v-else-if="etapa === 'corte'">
      <div class="text-h6 q-mb-sm">Enquadre a foto</div>
      <MgMontagemCorte
        v-model:corte="fotoAtual.corte"
        :imagem="fotoAtual.previa"
        :proporcao="proporcaoDoCorte(fotoAtual, folha)"
        :altura="alturaCorte"
        pode-girar
        @girar="girarMoldura"
      />
    </template>

    <!-- 5. as cópias -->
    <q-form
      v-else-if="etapa === 'copias'"
      id="mg-montagem-copias"
      @submit.prevent="confirmarQuantidade"
    >
      <div class="text-h6 q-mb-sm">Quantas cópias desta foto?</div>
      <q-card flat bordered class="q-mb-md">
        <q-card-section>
          <MgInput
            v-model.number="quantidade"
            type="number"
            inputmode="numeric"
            input-class="text-center text-h6"
            hide-bottom-space
            :rules="[regraCopias]"
          >
            <template #before>
              <q-btn
                round
                outline
                color="primary"
                icon="remove"
                tabindex="-1"
                aria-label="Uma cópia a menos"
                :disable="quantidade <= 1"
                @click="somarCopias(-1)"
              />
            </template>
            <template #after>
              <q-btn
                round
                outline
                color="primary"
                icon="add"
                tabindex="-1"
                aria-label="Uma cópia a mais"
                :disable="quantidade >= MAXIMO_COPIAS"
                @click="somarCopias(1)"
              />
            </template>
          </MgInput>
        </q-card-section>
      </q-card>
    </q-form>

    <!-- 6. as folhas -->
    <template v-else-if="etapa === 'editor'">
      <MgMontagemEditor
        v-model:paginas="paginas"
        v-model:livre="livre"
        :folha="folha"
        @reencaixar="remontar"
      />
      <div class="text-body2 text-grey-8 text-center q-mt-sm">
        {{ paginas.length }} {{ paginas.length == 1 ? 'folha' : 'folhas' }} {{ folha.tamanho }} ·
        {{ totalFotos }} {{ totalFotos == 1 ? 'foto' : 'fotos' }}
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
      <q-btn
        v-else
        outline
        color="primary"
        size="lg"
        icon="photo_library"
        label="Adicionar ou trocar fotos"
        class="full-width q-mt-md"
        @click="ir('fotos')"
      />
    </template>

    <!-- o rodapé fixo, que não some no scroll: o Voltar e a ação principal da etapa -->
    <div class="q-py-xl" />
    <q-page-sticky position="bottom" expand>
      <div class="full-width bg-white shadow-up-2">
        <div class="row items-center no-wrap q-pa-sm" style="max-width: 600px; margin: auto">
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
            v-if="etapa === 'fotos' && fotos.length && !lendo"
            unelevated
            color="primary"
            size="lg"
            :label="faltam ? 'Continuar' : 'Ver as folhas'"
            class="col q-ml-sm"
            @click="continuar"
          />
          <q-btn
            v-else-if="etapa === 'personalizado'"
            unelevated
            color="primary"
            size="lg"
            label="Continuar"
            type="submit"
            form="mg-montagem-personalizado"
            class="col q-ml-sm"
          />
          <q-btn
            v-else-if="etapa === 'corte'"
            unelevated
            color="primary"
            size="lg"
            label="Pronto"
            class="col q-ml-sm"
            @click="ir('copias')"
          />
          <q-btn
            v-else-if="etapa === 'copias'"
            unelevated
            color="primary"
            size="lg"
            label="Continuar"
            type="submit"
            form="mg-montagem-copias"
            class="col q-ml-sm"
          />
          <q-btn
            v-else-if="etapa === 'editor'"
            unelevated
            color="primary"
            size="lg"
            label="Concluir"
            class="col q-ml-sm"
            :disable="!paginas.length"
            :loading="gerando"
            @click="concluir"
          />
        </div>
      </div>
    </q-page-sticky>
  </div>
</template>
