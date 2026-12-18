<script setup>
// A escolha da montagem de fotos (TASK-324): o layout de todas as fotos (na página, antes das
// folhas), o layout de uma folha ou o tamanho de uma foto (na tela cheia, no lugar da folha). As
// opções são N por folha (a foto sozinha não tem) e os tamanhos de porta-retrato, com o tamanho
// personalizado (largura × altura em cm) aberto aqui mesmo. A escolha feita sai no `escolher`; o
// que fazer com ela é de quem usa.
import { ref, computed, nextTick } from 'vue'
import MgInputValor from '@components/MgInputValor.vue'
import {
  TAMANHOS,
  GRADES,
  POR_FOLHA,
  DPI_MINIMO,
  MEDIDA_MINIMA,
  MISTURADA,
  area,
  cabe,
  chaveDoTamanho,
  dpiNoTamanho,
  ehGrade,
  medidaDe,
  quantasCabem,
  tamanhoDe,
  vagasDaGrade,
} from './encaixe'

const props = defineProps({
  // 'todas' (o layout de todas as fotos), 'folha' (o da folha aberta) ou 'foto' (o tamanho dela)
  alvo: { type: String, required: true },
  // { tamanho, largura, altura } em mm
  folha: { type: Object, required: true },
  // a chave do layout ou do tamanho que está valendo agora
  marcado: { type: String, default: null },
  // a foto tocada (no alvo 'foto'): a prévia em cima e o aviso de foto pequena
  item: { type: Object, default: null },
  // quantas fotos tem a montagem (no alvo 'todas')
  quantas: { type: Number, default: 0 },
  // as folhas que o cliente pode escolher, no alvo 'todas': [{ tamanho, titulo, detalhe }]; com
  // uma só (ou nenhuma), os quadros não aparecem
  folhas: { type: Array, default: () => [] },
  // o Voltar desabilitado (as fotos ainda abrindo)
  disable: { type: Boolean, default: false },
})
// escolher: a chave do layout ou do tamanho. trocarFolha: o tamanho da folha tocado nos quadros
const emit = defineEmits(['escolher', 'voltar', 'trocarFolha'])

const TITULOS = {
  todas: 'Como ficam as fotos na folha?',
  folha: 'Qual o layout desta folha?',
  foto: 'Qual o tamanho desta foto?',
}

// o personalizado e a volta dele começam no alto: o da página e, na tela cheia, o da caixa que rola
// (quem usa põe a escolha direto dentro dela)
const raiz = ref(null)
const subir = () =>
  nextTick(() => {
    window.scrollTo({ top: 0 })
    raiz.value?.parentElement?.scrollTo({ top: 0 })
  })

// ---- as opções ----
const tituloDaGrade = (chave) => {
  const g = GRADES[chave]
  return g.nome ? `${g.n} por folha, ${g.nome}` : `${g.n} por folha`
}
const cm = (mm) => (Math.round(mm) / 10).toFixed(1).replace('.', ',')

const opcoesPorFolha = computed(() =>
  POR_FOLHA.map((chave) => {
    const [v, pequena] = vagasDaGrade(chave, props.folha)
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
    const cabem = quantasCabem(t, props.folha)
    const foto = props.alvo === 'foto' ? props.item?.foto : null
    return {
      ...t,
      cabem,
      borrada: !!foto && !!cabem && dpiNoTamanho(foto, t.tamanho) < DPI_MINIMO,
      motivo: !cabem
        ? props.folha.tamanho === 'A4'
          ? 'Não cabe no A4: só no A3'
          : `Não cabe no ${props.folha.tamanho}`
        : null,
    }
  }),
)

// o ícone da opção: a folha em pé com as N vagas cheias. As medidas são as da folha (em cm), mas
// a borda e o espaço entre as vagas são exagerados para aparecer no tamanho de um ícone.
const desenhoDaGrade = (chave) => {
  if (GRADES[chave].mosaico) return desenhoDoMosaico()
  const vagas = vagasDaGrade(chave, props.folha)
  const colunas = new Set(vagas.map((v) => v.x)).size
  const linhas = new Set(vagas.map((v) => v.y)).size
  const W = props.folha.largura / 10
  const H = props.folha.altura / 10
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
  const [grande, pequena] = vagasDaGrade('mosaico', props.folha)
  const W = props.folha.largura / 10
  const H = props.folha.altura / 10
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
const personalizando = ref(false)
const personalizado = ref({ largura: null, altura: null })
const abrirPersonalizado = () => {
  const t = props.marcado && !ehGrade(props.marcado) ? tamanhoDe(props.marcado) : null
  personalizado.value = t?.personalizado
    ? { largura: t.largura / 10, altura: t.altura / 10 }
    : { largura: null, altura: null }
  personalizando.value = true
  subir()
}
const personalizadoMarcado = computed(() => {
  const m = props.marcado
  if (!m || ehGrade(m) || m === MISTURADA) return null
  const t = tamanhoDe(m)
  return t.personalizado ? t : null
})

const regraMedida = (v) => (!!v && v >= MEDIDA_MINIMA) || `No mínimo ${MEDIDA_MINIMA} cm`
// o maior que cabe na folha, para dizer antes de recusar
const maximoDaFolha = computed(() => {
  const a = area(props.folha)
  const cm = (mm) => String(mm / 10).replace('.', ',')
  return `${cm(a.largura)} × ${cm(a.altura)} cm`
})
const medida = computed(() => {
  const { largura, altura } = personalizado.value
  if (regraMedida(largura) !== true || regraMedida(altura) !== true) return null
  return tamanhoDe(chaveDoTamanho(largura, altura))
})
const medidaCabe = computed(() => !!medida.value && cabe(medida.value, props.folha))
const medidaBorrada = computed(
  () =>
    medidaCabe.value &&
    props.alvo === 'foto' &&
    !!props.item &&
    dpiNoTamanho(props.item.foto, medida.value.tamanho) < DPI_MINIMO,
)

const confirmarPersonalizado = () => {
  if (!medidaCabe.value) return
  emit('escolher', medida.value.tamanho)
}

// do personalizado, o Voltar volta às opções; das opções, para quem usa
const voltar = () => {
  if (personalizando.value) {
    personalizando.value = false
    subir()
    return
  }
  emit('voltar')
}

defineExpose({ voltar })
</script>

<template>
  <div ref="raiz">
    <!-- o tamanho personalizado -->
    <q-form v-if="personalizando" @submit.prevent="confirmarPersonalizado">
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

    <!-- as opções -->
    <template v-else>
      <div v-if="alvo === 'foto' && item" class="q-mb-md">
        <q-card flat bordered class="bg-grey-3 q-pa-sm">
          <q-img
            :src="item.foto.previa.src"
            :alt="item.foto.nome"
            fit="contain"
            style="height: 180px"
          />
        </q-card>
      </div>
      <div class="text-h6">{{ TITULOS[alvo] }}</div>
      <div class="text-body2 text-grey-7 q-mb-md">
        <template v-if="alvo === 'todas'">
          {{ quantas }} {{ quantas == 1 ? 'foto' : 'fotos' }} na folha {{ folha.tamanho }}. Vale
          para todas; depois você muda o que quiser, folha por folha ou foto por foto.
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
              :class="{ 'bg-blue-1': folha.tamanho === f.tamanho }"
              @click="emit('trocarFolha', f.tamanho)"
            >
              <q-icon
                v-if="folha.tamanho === f.tamanho"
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
                @click="emit('escolher', o.chave)"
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
                @click="t.cabem && emit('escolher', t.tamanho)"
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
          :disable="disable"
          @click="voltar"
        />
      </div>
    </template>
  </div>
</template>
