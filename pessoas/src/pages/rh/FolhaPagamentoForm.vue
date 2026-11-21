<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataCnpjCpf, formataNumero } from '@components/formatters'
import { folhaPagamentoStore, TIPOS_FOLHA } from 'src/stores/folhaPagamento'

// Lote da folha (TASK-291): o mesmo formulário cria e altera. A lista traz os
// colaboradores ativos da filial para digitar o líquido; quem fica sem valor
// não entra no lote.

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sFolha = folhaPagamentoStore()
const { colaboradores, salvando } = storeToRefs(sFolha)

const codfolhapagamento = computed(() =>
  route.params.codfolhapagamento ? Number(route.params.codfolhapagamento) : null,
)
const editando = computed(() => !!codfolhapagamento.value)

const form = ref({ codfilial: null, tipo: 1, pagamento: null, observacao: null })
const linhas = ref([])
const busca = ref('')
const carregando = ref(false)

const rotaVoltar = computed(() =>
  editando.value
    ? { name: 'rhFolhaPagamento', params: { codfolhapagamento: codfolhapagamento.value } }
    : { name: 'rhFolhaPagamentoLista' },
)

// --- LINHAS ---

// Ativos da filial + quem já tem valor (lote em alteração, rescindido incluído).
const montarLinhas = (valores = {}) => {
  linhas.value = colaboradores.value
    .filter((c) => c.ativo || valores[c.codcolaborador] != null)
    .map((c) => ({ ...c, valor: valores[c.codcolaborador] ?? null }))
}

const linhasVisiveis = computed(() => {
  const termo = (busca.value || '').trim().toLowerCase()
  if (!termo) return linhas.value
  return linhas.value.filter(
    (l) =>
      (l.nome || '').toLowerCase().includes(termo) ||
      (l.pdf?.nome || '').toLowerCase().includes(termo) ||
      String(l.numerocontabilidade || '').includes(termo),
  )
})

// Linha do PDF ainda sem colaborador escolhido não entra no lote.
const comValor = computed(() => linhas.value.filter((l) => l.codcolaborador && Number(l.valor) > 0))
const pendentes = computed(() =>
  linhas.value.filter((l) => !l.codcolaborador && Number(l.valor) > 0),
)
const total = computed(() =>
  linhas.value.reduce((s, l) => s + (Number(l.valor) > 0 ? Number(l.valor) : 0), 0),
)

const rotuloColaborador = (c) =>
  c.nome +
  (c.numerocontabilidade ? ' (' + c.numerocontabilidade + ')' : '') +
  (c.ativo ? '' : ' — rescindido')

// Linha do colaborador na lista; acrescenta quem não está (o rescindido).
const linhaDoColaborador = (codcolaborador) => {
  const l = linhas.value.find((x) => x.codcolaborador === codcolaborador)
  if (l) return l
  const c = colaboradores.value.find((x) => x.codcolaborador === codcolaborador)
  if (!c) return null
  linhas.value.push({ ...c, valor: null })
  return linhas.value[linhas.value.length - 1]
}

const trocarFilial = async (codfilial) => {
  await sFolha.carregarColaboradores(codfilial)
  montarLinhas()
}

// --- + COLABORADOR ---

const dialogColaborador = ref(false)
const codcolaboradorNovo = ref(null)
const termoColaborador = ref('')

const opcoesColaborador = computed(() => {
  const naLista = new Set(linhas.value.map((l) => l.codcolaborador))
  const termo = termoColaborador.value.trim().toLowerCase()
  return colaboradores.value
    .filter((c) => !naLista.has(c.codcolaborador))
    .filter((c) => !termo || (c.nome || '').toLowerCase().includes(termo))
    .map((c) => ({ value: c.codcolaborador, label: rotuloColaborador(c) }))
})

const filtrarColaborador = (val, update) => {
  update(() => {
    termoColaborador.value = val || ''
  })
}

const abrirColaborador = () => {
  codcolaboradorNovo.value = null
  termoColaborador.value = ''
  dialogColaborador.value = true
}

const incluirColaborador = () => {
  linhaDoColaborador(codcolaboradorNovo.value)
  dialogColaborador.value = false
}

// --- IMPORTAR PDF ---

const inputPdf = ref(null)
const importando = ref(false)

const escolherPdf = () => inputPdf.value?.click()

const importarPdf = async (evento) => {
  const arquivo = evento.target.files?.[0]
  evento.target.value = ''
  if (!arquivo || importando.value) return
  importando.value = true
  try {
    const ret = await sFolha.importarPdf(form.value.codfilial, arquivo)
    if (ret) aplicarPdf(ret)
  } finally {
    importando.value = false
  }
}

// O último PDF manda: troca o tipo, escreve a referência na observação e
// substitui o valor de quem está nele. Quem não foi achado (ou achou mais de
// um) vira uma linha para escolher o colaborador.
const aplicarPdf = (ret) => {
  if (ret.tipo) form.value.tipo = ret.tipo
  if (ret.referencia) form.value.observacao = ret.referencia
  let preenchidos = 0
  let escolher = 0
  ret.linhas.forEach((p) => {
    const pdf = { codigo: p.codigo, nome: p.nome }
    const l = p.codcolaborador ? linhaDoColaborador(p.codcolaborador) : null
    if (l) {
      l.valor = p.valor
      l.pdf = pdf
      preenchidos++
      return
    }
    escolher++
    const pendente = linhas.value.find(
      (x) => !x.codcolaborador && x.pdf?.codigo === p.codigo && x.pdf?.nome === p.nome,
    )
    if (pendente) {
      pendente.valor = p.valor
      return
    }
    linhas.value.push({
      chave: 'pdf-' + (p.codigo || '') + '-' + p.nome,
      codcolaborador: null,
      nome: null,
      cpf: null,
      fisica: true,
      ativo: true,
      numerocontabilidade: null,
      valor: p.valor,
      pdf,
      candidatos: p.candidatos || [],
    })
  })
  ret.avisos.forEach((message) => $q.notify({ type: 'warning', message }))
  $q.notify({
    type: 'positive',
    color: 'green-5',
    message:
      'PDF lido: ' +
      preenchidos +
      ' preenchidos' +
      (escolher ? ', ' + escolher + ' para escolher o colaborador' : ''),
  })
}

// Linha do PDF sem colaborador: o select mostra os candidatos (mesmo nome) ou
// a filial inteira.
const termoPendente = ref({})
const opcoesPendente = (l) => {
  const termo = (termoPendente.value[l.chave] || '').trim().toLowerCase()
  const lista = l.candidatos?.length
    ? colaboradores.value.filter((c) => l.candidatos.includes(c.codcolaborador))
    : colaboradores.value
  return lista
    .filter((c) => !termo || (c.nome || '').toLowerCase().includes(termo))
    .map((c) => ({ value: c.codcolaborador, label: rotuloColaborador(c) }))
}
const filtrarPendente = (l, val, update) =>
  update(() => {
    termoPendente.value[l.chave] = val || ''
  })

const escolherColaborador = (pendente, codcolaborador) => {
  const l = linhaDoColaborador(codcolaborador)
  if (!l) return
  l.valor = pendente.valor
  l.pdf = pendente.pdf
  const i = linhas.value.indexOf(pendente)
  if (i >= 0) linhas.value.splice(i, 1)
}

// --- CORRIGIR CÓDIGO ---

const mesmoCodigo = (a, b) =>
  String(a ?? '')
    .trim()
    .replace(/^0+/, '') ===
  String(b ?? '')
    .trim()
    .replace(/^0+/, '')

// Aviso ao lado de quem está sem o código do escritório no cadastro, ou com
// um código diferente do PDF.
const codigoDivergente = (l) =>
  !!l.codcolaborador &&
  (!l.numerocontabilidade || (!!l.pdf?.codigo && !mesmoCodigo(l.pdf.codigo, l.numerocontabilidade)))

const dialogCodigo = ref(false)
const linhaCodigo = ref(null)
const codigoNovo = ref('')
const gravandoCodigo = ref(false)

const abrirCodigo = (l) => {
  linhaCodigo.value = l
  codigoNovo.value = l.pdf?.codigo || l.numerocontabilidade || ''
  dialogCodigo.value = true
}

const gravarCodigo = async () => {
  if (gravandoCodigo.value || !linhaCodigo.value) return
  gravandoCodigo.value = true
  try {
    const c = await sFolha.corrigirCodigo(linhaCodigo.value.codcolaborador, codigoNovo.value)
    if (c) {
      linhaCodigo.value.numerocontabilidade = c.numerocontabilidade
      dialogCodigo.value = false
    }
  } finally {
    gravandoCodigo.value = false
  }
}

// --- SALVAR ---

const salvar = async () => {
  if (salvando.value) return
  if (pendentes.value.length) {
    $q.notify({
      type: 'warning',
      message: 'Escolha o colaborador das linhas do PDF que ficaram sem cadastro.',
    })
    return
  }
  const itens = comValor.value.map((l) => ({
    codcolaborador: l.codcolaborador,
    valor: Number(l.valor),
  }))
  if (!itens.length) {
    $q.notify({ type: 'warning', message: 'Nenhum colaborador com valor no lote.' })
    return
  }
  const payload = { ...form.value, itens }
  const lote = editando.value
    ? await sFolha.alterarLote(codfolhapagamento.value, payload)
    : await sFolha.criarLote(payload)
  if (lote) {
    router.replace({
      name: 'rhFolhaPagamento',
      params: { codfolhapagamento: lote.codfolhapagamento },
    })
  }
}

// --- CARREGAR ---

onMounted(async () => {
  if (!editando.value) {
    sFolha.colaboradores = []
    return
  }
  carregando.value = true
  try {
    const lote = await sFolha.carregarLote(codfolhapagamento.value)
    if (!lote) return
    if (!lote.editavel) {
      $q.notify({
        type: 'warning',
        message: 'Este lote não pode mais ser alterado (inativo ou título com baixa).',
      })
      router.replace(rotaVoltar.value)
      return
    }
    form.value = {
      codfilial: lote.codfilial,
      tipo: lote.tipo,
      pagamento: lote.pagamento ? String(lote.pagamento).slice(0, 10) : null,
      observacao: lote.observacao,
    }
    await sFolha.carregarColaboradores(lote.codfilial)
    const valores = {}
    lote.colaboradores.forEach((c) => {
      valores[c.codcolaborador] = Number(c.valor)
    })
    montarLinhas(valores)
  } finally {
    carregando.value = false
  }
})
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">{{ editando ? 'Alterar lote da folha' : 'Novo lote da folha' }}</span>
    </template>

    <template #botaoVoltar>
      <q-btn flat dense round :to="rotaVoltar" icon="arrow_back" aria-label="Voltar" />
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <q-inner-loading :showing="carregando" />

          <q-form v-if="!carregando" @submit.prevent="salvar()">
            <!-- CABEÇALHO DO LOTE -->
            <q-card flat bordered class="q-mb-md">
              <q-card-section class="text-grey-9 text-overline">LOTE DA FOLHA</q-card-section>
              <q-card-section class="q-pt-none">
                <div class="row q-col-gutter-md">
                  <div class="col-12 col-sm-6">
                    <MgSelectFilial
                      v-model="form.codfilial"
                      :readonly="editando"
                      :autofocus="!editando"
                      :rules="[(v) => !!v || 'Escolha a filial']"
                      @update:model-value="trocarFilial"
                    />
                  </div>
                  <div class="col-12 col-sm-3">
                    <MgSelect
                      v-model="form.tipo"
                      :options="TIPOS_FOLHA"
                      label="Tipo"
                      emit-value
                      map-options
                      :rules="[(v) => !!v || 'Escolha o tipo']"
                    />
                  </div>
                  <div class="col-12 col-sm-3">
                    <MgInputData
                      v-model="form.pagamento"
                      label="Pagar em"
                      :rules="[(v) => !!v || 'Informe a data de pagamento']"
                    />
                  </div>
                  <div class="col-12">
                    <MgInput v-model="form.observacao" label="Observação" maxlength="500" />
                  </div>
                </div>
              </q-card-section>
            </q-card>

            <!-- COLABORADORES -->
            <q-card flat bordered class="q-mb-md">
              <q-card-section class="text-grey-9 text-overline row items-center">
                COLABORADORES
                <q-space />
                <span class="text-caption text-grey-7 q-mr-md">
                  {{ comValor.length }} com valor · Total R$ {{ formataNumero(total) }}
                </span>
                <template v-if="form.codfilial">
                  <input
                    ref="inputPdf"
                    type="file"
                    accept="application/pdf,.pdf"
                    class="hidden"
                    @change="importarPdf"
                  />
                  <q-btn
                    flat
                    round
                    size="sm"
                    icon="upload_file"
                    color="grey-7"
                    :loading="importando"
                    @click="escolherPdf()"
                  >
                    <q-tooltip>Importar PDF do escritório (preenche os valores)</q-tooltip>
                  </q-btn>
                  <q-btn
                    flat
                    round
                    size="sm"
                    icon="person_add"
                    color="primary"
                    @click="abrirColaborador()"
                  >
                    <q-tooltip>Acrescentar colaborador da filial (ex.: rescindido)</q-tooltip>
                  </q-btn>
                </template>
              </q-card-section>

              <template v-if="linhas.length">
                <q-card-section class="q-pt-none">
                  <MgInput v-model="busca" label="Pesquisar nome ou código" clearable>
                    <template #prepend><q-icon name="search" /></template>
                  </MgInput>
                </q-card-section>

                <q-markup-table flat separator="horizontal" wrap-cells>
                  <thead>
                    <tr class="text-left">
                      <th class="gt-xs">Código</th>
                      <th>Colaborador</th>
                      <th class="gt-xs">CPF</th>
                      <th class="text-right" style="width: 170px">Líquido</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="l in linhasVisiveis" :key="l.codcolaborador || l.chave">
                      <td class="text-grey-7 gt-xs">{{ l.numerocontabilidade || '—' }}</td>
                      <td v-if="l.codcolaborador" style="width: 100%; max-width: 0">
                        {{ l.nome }}
                        <q-badge v-if="!l.ativo" color="grey" label="Rescindido" class="q-ml-xs" />
                        <div
                          v-if="codigoDivergente(l)"
                          class="row items-center text-caption text-orange-9"
                        >
                          <q-icon name="warning" class="q-mr-xs" />
                          <span v-if="l.numerocontabilidade">
                            Código do PDF {{ l.pdf.codigo }} diferente do cadastro
                          </span>
                          <span v-else>Sem código do escritório no cadastro</span>
                          <q-btn
                            flat
                            no-caps
                            size="sm"
                            color="orange-9"
                            label="Corrigir código"
                            tabindex="-1"
                            class="q-ml-sm"
                            @click="abrirCodigo(l)"
                          />
                        </div>
                      </td>
                      <td v-else style="width: 100%; max-width: 0">
                        <MgSelect
                          :model-value="null"
                          :options="opcoesPendente(l)"
                          label="Colaborador"
                          emit-value
                          map-options
                          use-input
                          hide-selected
                          fill-input
                          input-debounce="0"
                          @filter="(val, update) => filtrarPendente(l, val, update)"
                          @update:model-value="(v) => escolherColaborador(l, v)"
                        />
                        <div class="text-caption text-grey-7 q-mt-xs">
                          PDF: {{ l.pdf.codigo }} {{ l.pdf.nome }}
                        </div>
                      </td>
                      <td class="text-grey-7 gt-xs">
                        {{ l.codcolaborador ? formataCnpjCpf(l.cpf, l.fisica) : '' }}
                      </td>
                      <td style="min-width: 120px">
                        <MgInputValor v-model="l.valor" :min="0" />
                      </td>
                    </tr>
                  </tbody>
                </q-markup-table>
              </template>

              <MgEmptyState v-else icon="groups">
                {{
                  form.codfilial ? 'Nenhum colaborador ativo nesta filial.' : 'Escolha a filial.'
                }}
              </MgEmptyState>

              <q-separator />
              <q-card-actions align="right">
                <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" :to="rotaVoltar" />
                <q-btn
                  flat
                  color="primary"
                  type="submit"
                  :label="editando ? 'Salvar' : 'Finalizar'"
                  :loading="salvando"
                />
              </q-card-actions>
            </q-card>
          </q-form>
        </div>
      </q-page>
    </template>
  </MGLayout>

  <!-- CORRIGIR CÓDIGO -->
  <q-dialog v-model="dialogCodigo">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-card-section class="text-grey-9 text-overline">CÓDIGO DO ESCRITÓRIO</q-card-section>
      <q-form @submit.prevent="gravarCodigo()">
        <q-card-section class="q-pt-none">
          <div class="text-caption text-grey-7 q-mb-sm">{{ linhaCodigo?.nome }}</div>
          <MgInput v-model="codigoNovo" label="Código no escritório" maxlength="20" autofocus />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
          <q-btn flat label="Gravar" color="primary" type="submit" :loading="gravandoCodigo" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <!-- + COLABORADOR -->
  <q-dialog v-model="dialogColaborador">
    <q-card flat style="width: 600px; max-width: 90vw">
      <q-card-section class="text-grey-9 text-overline">ACRESCENTAR COLABORADOR</q-card-section>
      <q-card-section class="q-pt-none">
        <MgSelect
          v-model="codcolaboradorNovo"
          :options="opcoesColaborador"
          label="Colaborador da filial"
          emit-value
          map-options
          use-input
          fill-input
          hide-selected
          input-debounce="0"
          autofocus
          @filter="filtrarColaborador"
        />
      </q-card-section>
      <q-card-actions align="right">
        <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
        <q-btn
          flat
          label="Acrescentar"
          color="primary"
          :disable="!codcolaboradorNovo"
          @click="incluirColaborador()"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
