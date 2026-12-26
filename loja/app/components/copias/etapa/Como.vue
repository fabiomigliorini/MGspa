<script setup lang="ts">
// "Como vai sair?": cópias, tamanho, tipo de papel, cor, lados, encadernação e plastificação,
// com o preço de cada escolha e a conta do arquivo. Cada escolha vale na hora no arquivo.
import type { OpcaoEscolha } from '../Escolha.vue'
import type { ItemConta } from '~/composables/useOrcamento'

const pedido = usePedidoCopias()
const { setor, ordem, documentos, calculando, papelDo, aplicarRestricoes, motivoTinta, contaDo, completo, seguir } = pedido
const item = pedido.itemAtual.value!
const toast = useToast()

const fotos = item.tipo === 'montagem'
const porUnidade = fotos ? 'a folha' : 'a página'

// ---- papel = tamanho + tipo, escolhidos à parte; na montagem o tamanho é o da folha
const papel = computed(() => papelDo(item))
const tamanho = ref<Tamanho | null>(fotos ? item.folha : (papel.value?.tamanho ?? null))
const tipo = ref<TipoPapel | null>(papel.value ? tipoDoPapel(papel.value.papel) : null)
const tentou = ref(false)

function definirPapel() {
  item.opcoes.papel = papelDe(setor.value, tamanho.value, tipo.value)?.papel ?? null
  aplicarRestricoes(item, tamanho.value)
}

// o tipo que não existe no tamanho novo sai
function trocarTamanho(novo: Tamanho) {
  tamanho.value = novo
  if (!papelDe(setor.value, novo, tipo.value)) tipo.value = null
  definirPapel()
}

// o PDF ainda não escolhido começa no tamanho da página dele (o do anterior não vale)
if (!fotos && !item.configurado && item.formato && item.formato !== tamanho.value) trocarTamanho(item.formato)
else if (fotos && tipo.value) definirPapel()
else aplicarRestricoes(item, tamanho.value)

// ---- cópias: só passam a valer quando o número é válido
const copias = ref<number | null>(item.opcoes.copias)
watch(copias, (c) => {
  if (copiasValidas(c)) item.opcoes.copias = c!
})
const erroCopias = computed(() => (copiasValidas(copias.value) ? undefined : 'De 1 a 100 cópias'))
const textoCopias = computed(() => {
  const p = item.paginas
  const c = item.opcoes.copias
  if (!p) return ''
  return c === 1
    ? `1 cópia de ${plural(p, 'página', 'páginas')}`
    : `${c} cópias de ${plural(p, 'página', 'páginas')} = total de ${c * p} páginas`
})

// ---- tamanho e tipo
const tamanhos = computed<OpcaoEscolha[]>(() =>
  tamanhosDoSetor(setor.value).map(t => ({ value: t, label: t, linhas: [MEDIDAS[t]] }))
)

// a marca do catálogo: o papel que não leva foto nem impressão carregada (o sulfite: encharca e
// enrosca na copiadora). Sem o tamanho, vale quando nenhum papel do tipo leva
function naoLevaFoto(t: TipoPapel): boolean {
  const p = papelDe(setor.value, tamanho.value, t)
  return p ? !p.foto : setor.value.papeis.filter(x => tipoDoPapel(x.papel) === t).every(x => !x.foto)
}

function motivoDoTipo(t: TipoPapel): string | null {
  if (fotos && naoLevaFoto(t)) return 'Indisponível para fotos'
  if (!tamanho.value) return null
  const p = papelDe(setor.value, tamanho.value, t)
  if (!p) return `Não tem no ${tamanho.value}`
  // o A3 vai todo para a jato de tinta: o papel que não leva impressão carregada espera a tinta
  if (!p.foto && tamanho.value === 'A3') return motivoTinta(item, 'A3', false)
  return null
}

function precoDoTipo(t: TipoPapel): string[] {
  const p = papelDe(setor.value, tamanho.value, t)
  if (p?.temcor) return [`${formataMoeda(p.preco.pb)} preto e branco`, `${formataMoeda(p.preco.cor)} colorido`]
  if (p) return [`${formataMoeda(p.preco.unico)} ${porUnidade}`]
  const precos = setor.value.papeis
    .filter(x => tipoDoPapel(x.papel) === t)
    .map(menorPreco)
    .filter((v): v is number => v !== null)
  return [`a partir de ${formataMoeda(precos.length ? Math.min(...precos) : null)} ${porUnidade}`]
}

const tipos = computed<OpcaoEscolha[]>(() =>
  tiposDoSetor(setor.value).map((t) => {
    const { nome, icone } = TIPOS.find(x => x.tipo === t)!
    const motivo = motivoDoTipo(t)
    return { value: t, label: nome, icon: icone, disabled: !!motivo, linhas: motivo ? [motivo] : precoDoTipo(t) }
  })
)

const modeloTamanho = computed({
  get: () => tamanho.value ?? undefined,
  set: v => v && trocarTamanho(v as Tamanho)
})
const modeloTipo = computed({
  get: () => tipo.value ?? undefined,
  set: (v) => {
    tipo.value = (v as TipoPapel) ?? null
    definirPapel()
  }
})

// ---- cor (só o papel que tem preto e branco e colorido)
const motivoColorido = computed(() => (papel.value && !papel.value.foto ? motivoTinta(item, papel.value.tamanho, true) : null))
const cores = computed<OpcaoEscolha[]>(() => [
  { value: 'pb', label: 'Preto e branco', icon: 'i-lucide-contrast', linhas: [`${formataMoeda(papel.value?.preco.pb)} a página`] },
  {
    value: 'cor',
    label: 'Colorido',
    icon: 'i-lucide-palette',
    disabled: !!motivoColorido.value,
    linhas: [motivoColorido.value ?? `${formataMoeda(papel.value?.preco.cor)} a página`]
  }
])
const modeloCor = computed({
  get: () => (item.opcoes.cor === null ? undefined : item.opcoes.cor ? 'cor' : 'pb'),
  set: (v) => {
    item.opcoes.cor = v === 'cor'
    item.opcoes.paginascor = null
  }
})

// ---- lados (o papel que tem frente e verso, no arquivo de mais de uma página)
const mostraLados = computed(() => !!papel.value?.frenteverso && item.paginas !== 1)
const lados = computed<OpcaoEscolha[]>(() => {
  const p = item.paginas
  return [
    { value: 'frente', label: 'Só frente', icon: 'i-lucide-file', linhas: p ? [`${plural(p, 'folha', 'folhas')} por cópia`] : [] },
    {
      value: 'verso',
      label: 'Frente e verso',
      icon: 'i-lucide-flip-horizontal-2',
      linhas: p ? [`${plural(Math.ceil(p / 2), 'folha', 'folhas')} por cópia`] : []
    }
  ]
})
const modeloLados = computed({
  get: () => (item.opcoes.frenteverso === null ? undefined : item.opcoes.frenteverso ? 'verso' : 'frente'),
  set: (v) => {
    item.opcoes.frenteverso = v === 'verso'
  }
})

// ---- encadernação: é do tamanho. O "junto" põe vários arquivos numa encadernação só: o kit
// sai uma vez, pela soma das folhas do grupo.
const doTamanho = computed(() => papelDoTamanho(setor.value, tamanho.value))
const maximo = computed(() => doTamanho.value?.encadernacaofolhas ?? null)
const kits = computed(() => (maximo.value ? (doTamanho.value?.encadernacao ?? []) : []))
const folhas = computed(() => (item.paginas ? folhasPorCopia(item.paginas, item.opcoes.frenteverso) : null))

const posicao = computed(() => ordem.value.indexOf(item))
const anterior = computed(() => (posicao.value > 0 ? ordem.value[posicao.value - 1]! : null))

function tamanhoDe(i: ItemPedido): Tamanho | null {
  return papelDo(i)?.tamanho ?? (i.tipo === 'montagem' ? i.folha : null)
}

// o anterior e, para trás, os que também estão "junto", até o que começou
const grupo = computed(() => {
  const lista: ItemPedido[] = []
  for (let k = posicao.value - 1; k >= 0; k--) {
    const i = ordem.value[k]!
    lista.unshift(i)
    if (!i.opcoes.encadernacaoanterior) break
  }
  return lista
})
const folhasGrupo = computed(() =>
  grupo.value.reduce((soma, i) => soma + (i.paginas ? folhasPorCopia(i.paginas, i.opcoes.frenteverso) : 0), 0)
)

const motivoSozinha = computed(() => {
  if (!kits.value.length) return `Não existe no ${tamanho.value}`
  if (folhas.value !== null && folhas.value > maximo.value!) {
    return `No ${tamanho.value}, até ${maximo.value} folhas por cópia; este arquivo tem ${folhas.value}`
  }
  return null
})

const motivoJunto = computed(() => {
  const a = anterior.value
  if (!a) return null
  const n = posicao.value
  if (!kits.value.length) return motivoSozinha.value
  if (!a.opcoes.encadernacao) return `O arquivo ${n} não tem encadernação`
  if (tamanhoDe(a) !== tamanho.value) return `O arquivo ${n} é ${tamanhoDe(a)}`
  if (a.opcoes.copias !== item.opcoes.copias) return `As cópias têm que ser as do arquivo ${n} (${a.opcoes.copias})`
  const juntos = folhasGrupo.value + (folhas.value ?? 0)
  if (juntos > maximo.value!) return `No ${tamanho.value}, até ${maximo.value} folhas por cópia; juntos são ${juntos}`
  return null
})

function precoSozinha(): string[] {
  if (folhas.value === null) {
    return [`a partir de ${formataMoeda(kits.value[0]?.preco)} a cópia`]
  }
  const kit = kitDasFolhas(doTamanho.value!, folhas.value)
  return [`${formataMoeda(kit?.preco)} a cópia`, `+ ${formataMoeda((kit?.preco ?? 0) * item.opcoes.copias)} neste arquivo`]
}

function precoJunto(): string[] {
  const juntos = folhasGrupo.value + (folhas.value ?? 0)
  const kitJuntos = kitDasFolhas(doTamanho.value!, juntos)
  const kitGrupo = kitDasFolhas(doTamanho.value!, folhasGrupo.value)
  const diferenca = ((kitJuntos?.preco ?? 0) - (kitGrupo?.preco ?? 0)) * item.opcoes.copias
  return [
    `Uma encadernação só, com ${juntos} folhas por cópia`,
    `${formataMoeda(kitJuntos?.preco)} a cópia`,
    diferenca > 0 ? `+ ${formataMoeda(diferenca)} neste arquivo` : 'sem custo a mais neste arquivo'
  ]
}

const modeloEncadernacao = computed({
  get: () => {
    const o = item.opcoes
    if (o.encadernacao === null) return undefined
    return !o.encadernacao ? 'nao' : o.encadernacaoanterior ? 'junto' : 'sim'
  },
  set: (v) => {
    item.opcoes.encadernacao = v !== 'nao'
    item.opcoes.encadernacaoanterior = v === 'junto'
  }
})

const encadernacoes = computed<OpcaoEscolha[]>(() => {
  const marcada = modeloEncadernacao.value
  const lista: OpcaoEscolha[] = [
    { value: 'nao', label: 'Sem encadernação', icon: 'i-lucide-file-text' },
    {
      value: 'sim',
      label: 'Encadernação',
      icon: 'i-lucide-book-open',
      disabled: !!motivoSozinha.value,
      erro: !!motivoSozinha.value && marcada === 'sim',
      linhas: motivoSozinha.value ? [motivoSozinha.value] : precoSozinha()
    }
  ]
  if (anterior.value) {
    lista.push({
      value: 'junto',
      label: `Junto com o arquivo ${posicao.value}`,
      icon: 'i-lucide-library-big',
      disabled: !!motivoJunto.value,
      erro: !!motivoJunto.value && marcada === 'junto',
      linhas: motivoJunto.value ? [motivoJunto.value] : precoJunto()
    })
  }
  return lista
})

// a marcada que não cabe mais fica marcada, com o motivo em vermelho
const encadernacaoNaoCabe = computed(() =>
  (modeloEncadernacao.value === 'sim' && !!motivoSozinha.value)
  || (modeloEncadernacao.value === 'junto' && !!motivoJunto.value)
)

const explicacaoEncadernacao = computed(() => {
  if (!kits.value.length) return null
  return tamanho.value === 'A3'
    ? `Espiral com capa na borda menor, até ${maximo.value} folhas por cópia`
    : `Espiral com capa, até ${maximo.value} folhas por cópia`
})

// ---- plastificação: também do tamanho, uma por folha
const precoPlastificacao = computed(() => doTamanho.value?.plastificacao ?? null)
const plastificacoes = computed<OpcaoEscolha[]>(() => {
  const preco = precoPlastificacao.value
  const linhas = preco === null
    ? [`Não existe no ${tamanho.value}`]
    : [
        'Cada folha plastificada',
        `${formataMoeda(preco)} a folha`,
        ...(folhas.value ? [`+ ${formataMoeda(preco * folhas.value * item.opcoes.copias)} neste arquivo`] : [])
      ]
  return [
    { value: 'nao', label: 'Sem plastificação', icon: 'i-lucide-file-text' },
    { value: 'sim', label: 'Plastificação', icon: 'i-lucide-layers', disabled: preco === null, linhas }
  ]
})
const modeloPlastificacao = computed({
  get: () => (item.opcoes.plastificacao === null ? undefined : item.opcoes.plastificacao ? 'sim' : 'nao'),
  set: (v) => {
    item.opcoes.plastificacao = v === 'sim'
  }
})

// ---- a tinta: achada a página carregada, mesmo com a conferência no meio, o que não pode é
// desmarcado e o cliente escolhe outro. Enquanto confere sem achar, fica marcado e o Continuar
// espera
const pesada = (motivo: string | null) => !!motivo && !motivo.startsWith('Conferindo')
watchEffect(() => {
  if (!tamanho.value) return
  if (papel.value && !papel.value.foto && tamanho.value === 'A3' && pesada(motivoTinta(item, 'A3', false))) {
    tipo.value = null
    definirPapel()
  }
  if (papel.value?.temcor && item.opcoes.cor && pesada(motivoColorido.value)) {
    item.opcoes.cor = null
    item.opcoes.paginascor = null
  }
})

const conferindo = computed(() =>
  !!papel.value
  && !papel.value.foto
  && item.tinta === 'medindo'
  && !!tamanho.value
  && !!motivoTinta(item, tamanho.value, !!item.opcoes.cor)?.startsWith('Conferindo')
)

// ---- a conta deste arquivo
const conta = computed(() => contaDo(item))
const alturaPrevia = useAlturaPrevia()

function nomeDaConta(i: ItemConta): string {
  if (i.tipo === 'encadernacao') return 'Encadernação'
  if (i.tipo === 'plastificacao') return 'Plastificação'
  return i.cor === 'pb' ? 'Impressão preto e branco' : i.cor === 'cor' ? 'Impressão colorida' : 'Impressão'
}

function quantidadeDaConta(i: ItemConta): string {
  if (i.tipo === 'encadernacao') return plural(i.quantidade, 'kit', 'kits')
  if (i.tipo === 'plastificacao' || fotos) return plural(i.quantidade, 'folha', 'folhas')
  return plural(i.quantidade, 'página', 'páginas')
}

const legendaTotal = computed(() => {
  if (!completo(item)) return { texto: 'Escolha as opções para ver o total', erro: false }
  if (item.envio.erro) return { texto: item.envio.erro, erro: true }
  if (!item.envio.token) return { texto: 'Calcula quando o arquivo terminar de subir', erro: false }
  if (conta.value?.erro) return { texto: conta.value.erro, erro: true }
  return null
})

// ---- Continuar
function continuar() {
  if (!copiasValidas(copias.value)) return
  if (conferindo.value) {
    toast.add({ title: 'Aguarde: estamos conferindo as páginas do arquivo.', color: 'neutral' })
    return
  }
  const o = item.opcoes
  const falta = [
    !tamanho.value && 'o tamanho',
    !papel.value && 'o papel',
    papel.value?.temcor && o.cor === null && 'a cor',
    o.frenteverso === null && 'os lados',
    (o.encadernacao === null || encadernacaoNaoCabe.value) && 'a encadernação',
    o.plastificacao === null && 'a plastificação'
  ].filter((f): f is string => !!f)
  if (falta.length) {
    tentou.value = true
    toast.add({ title: `Escolha ${juntaLista(falta)}.`, color: 'error' })
    return
  }
  item.configurado = true
  seguir()
}
</script>

<template>
  <div class="space-y-5">
    <p class="text-sm text-center text-muted">
      <template v-if="fotos">
        Páginas para imprimir ({{ item.paginas }})
      </template>
      <template v-else>
        Arquivo {{ documentos.indexOf(item) + 1 }} de {{ documentos.length }}
      </template>
    </p>

    <CopiasPrevia
      v-if="item.arquivo"
      :arquivo="item.arquivo"
      :altura="alturaPrevia"
    />

    <h2 class="text-lg font-semibold text-highlighted">
      Como vai sair?
    </h2>

    <p
      v-if="item.antiga"
      class="text-sm text-muted"
    >
      Estas folhas foram montadas antes: dá para mudar só as opções. Para mexer nas fotos, tire do pedido e monte de novo.
    </p>

    <UFormField
      :label="fotos ? 'Cópias de todas as folhas' : 'Cópias'"
      :error="erroCopias"
      :help="textoCopias"
      :ui="{ label: 'text-base font-semibold text-highlighted' }"
    >
      <UInputNumber
        v-model="copias"
        :min="1"
        :max="LIMITE_COPIAS"
        size="xl"
        :ui="{ base: 'text-center' }"
        class="w-48"
      />
    </UFormField>

    <CopiasEscolha
      v-if="!fotos"
      v-model="modeloTamanho"
      titulo="Tamanho"
      :opcoes="tamanhos"
      :erro="tentou && !tamanho ? 'Escolha o tamanho' : null"
    />

    <CopiasEscolha
      v-model="modeloTipo"
      titulo="Escolha o Tipo de Papel"
      :opcoes="tipos"
      :erro="tentou && !papel ? 'Escolha o papel' : null"
      :dica="`A partir de ${setor.faixas.B} páginas do mesmo papel no pedido, a página sai mais barata.`"
    />

    <CopiasEscolha
      v-if="papel?.temcor"
      v-model="modeloCor"
      titulo="Cor"
      :opcoes="cores"
      :erro="tentou && item.opcoes.cor === null ? 'Escolha preto e branco ou colorido' : null"
    />

    <CopiasEscolha
      v-if="mostraLados"
      v-model="modeloLados"
      titulo="Lados"
      :opcoes="lados"
      :erro="tentou && item.opcoes.frenteverso === null ? 'Escolha só frente ou frente e verso' : null"
    />

    <template v-if="tamanho">
      <CopiasEscolha
        v-model="modeloEncadernacao"
        titulo="Encadernar"
        :opcoes="encadernacoes"
        :erro="tentou && item.opcoes.encadernacao === null ? 'Escolha se vai encadernar' : null"
        :dica="explicacaoEncadernacao"
      />

      <CopiasEscolha
        v-model="modeloPlastificacao"
        titulo="Plastificar"
        :opcoes="plastificacoes"
        :erro="tentou && item.opcoes.plastificacao === null ? 'Escolha se vai plastificar' : null"
        :dica="`Acima de ${setor.plastificacaob} folhas plastificadas no pedido, a folha sai mais barata.`"
      />
    </template>

    <UCard :ui="{ body: 'p-0 sm:p-0' }">
      <ul class="divide-y divide-default">
        <template v-if="completo(item) && conta && !calculando">
          <li
            v-for="(linha, i) in conta.itens"
            :key="i"
            class="flex items-center gap-3 px-4 py-2"
          >
            <div class="flex-1 min-w-0">
              <p class="text-sm text-highlighted">
                {{ nomeDaConta(linha) }}
              </p>
              <p class="text-xs text-muted">
                {{ quantidadeDaConta(linha) }} × {{ formataMoeda(linha.preco) }}
              </p>
            </div>
            <span class="text-sm text-highlighted">{{ formataMoeda(linha.total) }}</span>
          </li>
        </template>
        <li class="flex items-center gap-3 px-4 py-3">
          <div class="flex-1 min-w-0">
            <p class="font-semibold text-highlighted">
              Total deste arquivo
            </p>
            <p
              v-if="legendaTotal"
              class="text-sm"
              :class="legendaTotal.erro ? 'text-error' : 'text-muted'"
            >
              {{ legendaTotal.texto }}
            </p>
          </div>
          <span
            v-if="completo(item) && conta && !calculando"
            class="font-semibold text-highlighted"
          >{{ formataMoeda(conta.valor) }}</span>
          <UIcon
            v-else-if="completo(item) && !item.envio.erro"
            name="i-lucide-loader-circle"
            class="size-5 animate-spin text-muted"
          />
        </li>
      </ul>
    </UCard>

    <CopiasRodape
      rotulo="Continuar"
      :desabilitado="!tipo"
      @continuar="continuar"
    />
  </div>
</template>
