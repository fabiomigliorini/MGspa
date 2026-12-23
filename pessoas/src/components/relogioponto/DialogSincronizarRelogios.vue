<script setup>
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRouter } from 'vue-router'
import { formataData, formataHora, formataPisPasep } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import { relogioPontoStore } from 'stores/relogioPonto'

// Sincronizar com os relógios (TASK-358 e TASK-359), no lugar do Secullum. Recebe os
// relógios: do cabeçalho da tela vêm todos os da rede, do card de um relógio vem só ele.
// Um card por relógio, que lê a lista dele sozinho: o que não responde mostra o erro no
// card, e os outros seguem. Em cada card, em ordem alfabética, uma linha por pessoa ou
// ficha que não bate com o sistema, e nela cada problema com os botões que o resolvem.
// Cada clique faz na hora, e o feito fica verde no lugar do problema. Os cliques de um
// relógio vão um de cada vez, na ordem: o relógio atende uma conversa só.

const dialog = defineModel({ type: Boolean, default: false })

const props = defineProps({
  relogios: { type: Array, default: () => [] },
})

const $q = useQuasar()
const router = useRouter()
const sRelogio = relogioPontoStore()

const cards = ref([])
// a fila de cada relógio, pelo código: um clique espera o anterior terminar
const filas = {}

const titulo = computed(() =>
  props.relogios.length === 1
    ? `Sincronizar com o relógio ${props.relogios[0].relogioponto}`
    : 'Sincronizar com os relógios',
)

const ler = async (card) => {
  card.carregando = true
  card.erro = null
  const ret = await sRelogio.sincronizacao(card.relogio.codrelogioponto)
  card.dados = ret.dados || null
  card.erro = ret.erro || null
  card.carregando = false
}

watch(dialog, (aberto) => {
  if (!aberto) return
  cards.value = props.relogios.map((relogio) => ({
    relogio,
    carregando: true,
    erro: null,
    dados: null,
    pendentes: 0,
  }))
  cards.value.forEach((card) => ler(card))
})

// --- textos ---

// o cadastro da pessoa abre em outra aba: a janela fica, e o RH relê o relógio na volta
const linkPessoa = (l) => router.resolve({ name: 'pessoaView', params: { id: l.codpessoa } }).href

// O PIS de 12 dígitos (o que o Secullum inventa para quem não tem) não cabe na máscara
const pis = (valor) => (valor && String(valor).length > 11 ? String(valor) : formataPisPasep(valor))

// 'hoje às 13:26' ou 'em 21/12/2026 às 18:10'
const quando = (ts) =>
  ts.slice(0, 10) === hoje()
    ? `hoje às ${formataHora(ts)}`
    : `em ${formataData(ts)} às ${formataHora(ts)}`

// o que falta no cadastro para a ficha ir ao relógio
const falta = (l) => {
  if (!l.pispasep && !l.numeroponto) return 'o PIS e o Número Ponto'
  if (!l.pispasep) return 'o PIS'
  if (!l.numeroponto) return 'o Número Ponto'
  return null
}

const textoSemAmarracao = (card, l) => {
  if (l.recente) return 'No relógio, sem amarração'
  if (l.ultimabatida) {
    return `No relógio, sem amarração · bateu por último em ${formataData(l.ultimabatida)}`
  }
  if (card.dados.batidasdesde) {
    return `No relógio, sem amarração · não bateu desde ${formataData(card.dados.batidasdesde, 0)}`
  }
  return 'No relógio, sem amarração'
}

// a ficha que sobrou: de quem é no sistema, achada pelo PIS ou pelo Número Ponto
const textoAvulsa = (p) => {
  if (!p.pessoa) return 'Cadastro não localizado no sistema'
  if (p.ativo) return `Outra ficha de ${p.pessoa}: tem o Número Ponto, mas não o PIS do cadastro`
  if (p.saiu) return `Não é colaborador ativo: saiu em ${formataData(p.saiu)}`
  return `Não é colaborador: ${p.pessoa} não tem contrato`
}

const dicaCadastrar = (l, p) => {
  if (falta(l)) return `Cadastrar no relógio: falta ${falta(l)} no cadastro`
  if (p.referenciade) {
    return `Cadastrar no relógio: o Número Ponto ${l.numeroponto} já é de ${p.referenciade} neste relógio`
  }
  return 'Cadastrar no relógio'
}

// por que a ficha do sistema não pode ir ao relógio na atualização, ou null
const impedeAtualizar = (l) => {
  if (falta(l)) return `falta ${falta(l)} no cadastro`
  if (!l.pisvalido) return 'o PIS do sistema é inválido'
  return null
}

const dicaAtualizar = (l, oQue) =>
  impedeAtualizar(l)
    ? `Atualizar no relógio com ${oQue} do sistema: ${impedeAtualizar(l)}`
    : `Atualizar no relógio com ${oQue} do sistema`

const dicaExcluir = (l) =>
  l.recente ? 'Excluir do relógio: bateu neste relógio nos últimos 30 dias' : 'Excluir do relógio'

// --- ações ---

// Põe a ação na fila do relógio. O botão clicado gira até ela terminar; os outros da
// linha ficam parados, para não brigarem com ela.
const fazer = (card, l, p, botao, acao) => {
  const cod = card.relogio.codrelogioponto
  p.fazendo = botao
  l.ocupada = true
  card.pendentes++
  filas[cod] = (filas[cod] || Promise.resolve()).then(async () => {
    try {
      await acao()
    } finally {
      p.fazendo = null
      l.ocupada = false
      card.pendentes--
    }
  })
}

const gravarPadrao = (card, l, p) =>
  fazer(card, l, p, 'pin', async () => {
    if (await sRelogio.gravarCadastro(l.codcolaborador, { numeroponto: p.padrao })) {
      l.numeroponto = p.padrao
      p.feito = `Número Ponto ${p.padrao} gravado no sistema`
    }
  })

const cadastrar = (card, l, p) =>
  fazer(card, l, p, 'person_add', async () => {
    const ret = await sRelogio.incluirColaborador(card.relogio.codrelogioponto, l.codcolaborador)
    if (!ret) return
    p.feito =
      ret.situacao === 'ja_estava'
        ? 'Já estava no relógio'
        : 'Cadastrado no relógio: a digital se cadastra no próprio relógio'
  })

const desamarrar = (card, l, p) =>
  fazer(card, l, p, 'link_off', async () => {
    if (await sRelogio.desamarrar(card.relogio.codrelogioponto, l.codcolaborador)) {
      p.feito = 'Amarração com este relógio tirada'
    }
  })

const amarrar = (card, l, p) =>
  fazer(card, l, p, 'link', async () => {
    if (await sRelogio.amarrar(card.relogio.codrelogioponto, l.codcolaborador)) {
      p.feito = 'Amarrado a este relógio'
    }
  })

const trazerPis = (card, l, p) =>
  fazer(card, l, p, 'download', async () => {
    if (await sRelogio.gravarCadastro(l.codcolaborador, { pispasep: p.relogio })) {
      l.pispasep = p.relogio
      l.pisvalido = true
      p.feito = `PIS ${pis(p.relogio)} gravado no sistema`
    }
  })

const trazerNumero = (card, l, p) =>
  fazer(card, l, p, 'download', async () => {
    if (await sRelogio.gravarCadastro(l.codcolaborador, { numeroponto: p.relogio })) {
      l.numeroponto = p.relogio
      p.feito = `Número Ponto ${p.relogio} gravado no sistema`
    }
  })

// O relógio não altera uma ficha: exclui e cadastra de novo com o nome, o PIS e o
// Número Ponto do sistema. Resolve juntos o PIS, o número e o nome diferentes.
const atualizar = (card, l, p) => {
  $q.dialog({
    title: 'Atualizar no relógio',
    message:
      `O relógio não altera uma ficha: a de ${l.nome} sai e entra de novo com o nome, o PIS ` +
      'e o Número Ponto do sistema. A digital precisa ser cadastrada de novo no relógio.',
    cancel: true,
  }).onOk(() =>
    fazer(card, l, p, 'upload', async () => {
      const ret = await sRelogio.atualizarColaborador(
        card.relogio.codrelogioponto,
        l.codcolaborador,
        l.pisficha,
      )
      if (!ret) return
      l.pisficha = l.pispasep
      l.problemas
        .filter((q) => ['pis', 'numero', 'nome'].includes(q.tipo) && !q.feito)
        .forEach((q) => (q.feito = 'Atualizado no relógio: a digital se cadastra de novo'))
    }),
  )
}

const excluir = (card, l, p) => {
  $q.dialog({
    title: 'Excluir do relógio',
    message: `A ficha de ${l.nome} e a digital saem do relógio ${card.relogio.relogioponto}.`,
    cancel: true,
  }).onOk(() =>
    fazer(card, l, p, 'person_remove', async () => {
      const ret = await sRelogio.excluirFicha(card.relogio.codrelogioponto, l.pisficha)
      if (!ret) return
      l.problemas = [
        {
          tipo: 'excluido',
          feito: ret.situacao === 'ja_saiu' ? 'Já tinha saído do relógio' : 'Excluído do relógio',
        },
      ]
    }),
  )
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 700px; max-width: 95vw; max-height: 90vh">
      <q-item-label header class="text-h6">{{ titulo }}</q-item-label>
      <q-separator inset />

      <q-card-section class="col scroll">
        <!-- um card por relógio, cada um lê a lista dele -->
        <q-card
          v-for="card in cards"
          :key="card.relogio.codrelogioponto"
          bordered
          flat
          class="q-mb-md"
        >
          <q-item-label header class="row items-center no-wrap">
            <div class="col overflow-hidden">
              <div class="ellipsis">{{ card.relogio.relogioponto }}</div>
              <div v-if="card.dados" class="text-caption text-grey-7 ellipsis">
                {{ card.dados.fichas }} fichas no relógio · {{ card.dados.amarrados }} amarrados ·
                {{ card.dados.emdia }} em dia
              </div>
            </div>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="refresh"
              :disable="card.carregando || card.pendentes > 0"
              @click="ler(card)"
            >
              <q-tooltip>
                {{
                  card.pendentes > 0
                    ? 'Espere terminar o que está em andamento'
                    : 'Ler o relógio de novo'
                }}
              </q-tooltip>
            </q-btn>
          </q-item-label>

          <div v-if="card.carregando" class="q-pa-lg flex flex-center column">
            <q-spinner color="primary" size="32px" />
            <div class="text-caption text-grey-7 q-mt-sm">Lendo a lista do relógio…</div>
          </div>

          <div v-else-if="card.erro" class="q-px-md q-pb-md text-caption text-negative">
            {{ card.erro }}
          </div>

          <div
            v-else-if="card.dados && !card.dados.linhas.length"
            class="q-px-md q-pb-md text-caption text-positive"
          >
            <q-icon name="task_alt" /> Tudo em dia: o relógio e o sistema batem
          </div>

          <!-- uma linha por pessoa ou ficha, em ordem alfabética; nela, cada problema -->
          <q-list v-else-if="card.dados" separator>
            <q-item v-for="l in card.dados.linhas" :key="l.chave">
              <q-item-section>
                <q-item-label v-if="l.codpessoa">
                  <a :href="linkPessoa(l)" target="_blank" class="text-primary">{{ l.nome }}</a>
                </q-item-label>
                <q-item-label v-else>{{ l.nome }}</q-item-label>
                <q-item-label v-if="l.codcolaborador && l.setor" caption>
                  {{ l.setor }}
                </q-item-label>
                <q-item-label v-if="!l.codcolaborador" caption>
                  PIS {{ pis(l.pisficha) }}
                </q-item-label>

                <template v-for="p in l.problemas" :key="p.tipo">
                  <!-- resolvido -->
                  <q-item-label v-if="p.feito" caption class="text-positive">
                    <q-icon name="task_alt" /> {{ p.feito }}
                  </q-item-label>

                  <!-- amarrado, fora do relógio e sem Número Ponto -->
                  <div v-else-if="p.tipo === 'sem_numero'" class="row items-center no-wrap">
                    <div class="col">
                      <q-item-label caption class="text-grey-9">
                        Sem Número Ponto no cadastro
                      </q-item-label>
                    </div>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="pin"
                      :loading="p.fazendo === 'pin'"
                      :disable="l.ocupada"
                      @click="gravarPadrao(card, l, p)"
                    >
                      <q-tooltip>Gravar no sistema o Número Ponto padrão {{ p.padrao }}</q-tooltip>
                    </q-btn>
                  </div>

                  <!-- amarrado e fora do relógio -->
                  <div v-else-if="p.tipo === 'fora'" class="row items-center no-wrap">
                    <div class="col">
                      <q-item-label caption class="text-grey-9">Não está no relógio</q-item-label>
                      <q-item-label v-if="!l.pispasep" caption class="text-orange-8">
                        {{
                          l.numeroponto
                            ? 'Sem PIS no cadastro'
                            : 'Sem PIS e sem Número Ponto no cadastro'
                        }}
                      </q-item-label>
                    </div>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="person_add"
                      :loading="p.fazendo === 'person_add'"
                      :disable="l.ocupada || !!falta(l) || !!p.referenciade"
                      @click="cadastrar(card, l, p)"
                    >
                      <q-tooltip>{{ dicaCadastrar(l, p) }}</q-tooltip>
                    </q-btn>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="link_off"
                      :loading="p.fazendo === 'link_off'"
                      :disable="l.ocupada"
                      @click="desamarrar(card, l, p)"
                    >
                      <q-tooltip>Tirar a amarração com este relógio</q-tooltip>
                    </q-btn>
                  </div>

                  <!-- ativo, no relógio e sem amarração -->
                  <div v-else-if="p.tipo === 'sem_amarracao'" class="row items-center no-wrap">
                    <div class="col">
                      <q-item-label caption class="text-grey-9">
                        {{ textoSemAmarracao(card, l) }}
                      </q-item-label>
                      <q-item-label v-if="l.recente" caption class="text-orange-8">
                        Bateu neste relógio {{ quando(l.ultimabatida) }}
                      </q-item-label>
                    </div>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="link"
                      :loading="p.fazendo === 'link'"
                      :disable="l.ocupada"
                      @click="amarrar(card, l, p)"
                    >
                      <q-tooltip>Amarrar a este relógio</q-tooltip>
                    </q-btn>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="person_remove"
                      :loading="p.fazendo === 'person_remove'"
                      :disable="l.ocupada || l.recente"
                      @click="excluir(card, l, p)"
                    >
                      <q-tooltip>{{ dicaExcluir(l) }}</q-tooltip>
                    </q-btn>
                  </div>

                  <!-- PIS diferente -->
                  <div v-else-if="p.tipo === 'pis'" class="row items-center no-wrap">
                    <div class="col">
                      <q-item-label caption class="text-grey-9">
                        PIS: no sistema {{ p.sistema ? pis(p.sistema) : 'vazio' }}, no relógio
                        {{ pis(p.relogio) }}
                      </q-item-label>
                    </div>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="download"
                      :loading="p.fazendo === 'download'"
                      :disable="l.ocupada || !p.valido"
                      @click="trazerPis(card, l, p)"
                    >
                      <q-tooltip>
                        {{
                          p.valido
                            ? 'Trazer o PIS do relógio para o sistema'
                            : 'Trazer o PIS do relógio para o sistema: o PIS do relógio é inválido'
                        }}
                      </q-tooltip>
                    </q-btn>
                    <q-btn
                      v-if="p.sistema"
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="upload"
                      :loading="p.fazendo === 'upload'"
                      :disable="l.ocupada || !!impedeAtualizar(l)"
                      @click="atualizar(card, l, p)"
                    >
                      <q-tooltip>{{ dicaAtualizar(l, 'o PIS') }}</q-tooltip>
                    </q-btn>
                  </div>

                  <!-- Número Ponto diferente -->
                  <div v-else-if="p.tipo === 'numero'" class="row items-center no-wrap">
                    <div class="col">
                      <q-item-label caption class="text-grey-9">
                        Número Ponto: no sistema {{ p.sistema || 'vazio' }}, no relógio
                        {{ p.relogio }}
                      </q-item-label>
                    </div>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="download"
                      :loading="p.fazendo === 'download'"
                      :disable="l.ocupada"
                      @click="trazerNumero(card, l, p)"
                    >
                      <q-tooltip>Trazer o Número Ponto do relógio para o sistema</q-tooltip>
                    </q-btn>
                    <q-btn
                      v-if="p.sistema"
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="upload"
                      :loading="p.fazendo === 'upload'"
                      :disable="l.ocupada || !!impedeAtualizar(l) || !!p.referenciade"
                      @click="atualizar(card, l, p)"
                    >
                      <q-tooltip>
                        {{
                          p.referenciade
                            ? `Atualizar no relógio com o Número Ponto do sistema: o ${p.sistema} já é de ${p.referenciade} neste relógio`
                            : dicaAtualizar(l, 'o Número Ponto')
                        }}
                      </q-tooltip>
                    </q-btn>
                  </div>

                  <!-- nome diferente -->
                  <div v-else-if="p.tipo === 'nome'" class="row items-center no-wrap">
                    <div class="col">
                      <q-item-label caption class="text-grey-9">
                        Nome no relógio: {{ p.relogio }}
                      </q-item-label>
                    </div>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="upload"
                      :loading="p.fazendo === 'upload'"
                      :disable="l.ocupada || !!impedeAtualizar(l)"
                      @click="atualizar(card, l, p)"
                    >
                      <q-tooltip>{{ dicaAtualizar(l, 'o nome') }}</q-tooltip>
                    </q-btn>
                  </div>

                  <!-- ficha que sobrou: de desligado, de ninguém no sistema ou outra de um ativo -->
                  <div v-else-if="p.tipo === 'avulsa'" class="row items-center no-wrap">
                    <div class="col">
                      <q-item-label caption class="text-grey-9">{{ textoAvulsa(p) }}</q-item-label>
                      <q-item-label v-if="l.recente" caption class="text-orange-8">
                        Bateu neste relógio {{ quando(l.ultimabatida) }}
                      </q-item-label>
                    </div>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="person_remove"
                      :loading="p.fazendo === 'person_remove'"
                      :disable="l.ocupada || l.recente"
                      @click="excluir(card, l, p)"
                    >
                      <q-tooltip>{{ dicaExcluir(l) }}</q-tooltip>
                    </q-btn>
                  </div>
                </template>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>
      </q-card-section>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
