<script setup>
import { computed, ref, watch } from 'vue'
import { Notify } from 'quasar'
import { formataPisPasep } from '@components/formatters'
import { relogioPontoStore } from 'stores/relogioPonto'

// Sincronizar com os relógios (TASK-358), no lugar do Secullum. Lê a lista de cada
// relógio da rede e mostra, numa linha por pessoa, tudo o que falta: trazer do relógio
// o PIS e o Número Ponto, gravar o Número Ponto padrão, trocar no relógio o PIS que o
// RH corrigiu no cadastro e mandar ao relógio. Tudo vem desmarcado: o RH marca o que
// quer, um a um ou todos no botão. Faz um por um, com a barra de progresso; o erro de um
// vira aviso e segue. No fim, relê os relógios e a lista volta desmarcada. Só a troca do
// PIS tira do relógio, e só a ficha velha; a digital se cadastra no próprio relógio.

const dialog = defineModel({ type: Boolean, default: false })

const sRelogio = relogioPontoStore()

const carregando = ref(false)
const relogios = ref([])
const itens = ref([])
const enviando = ref(false)
const feitos = ref(0)
const total = ref(0)
const atual = ref('')

const carregar = async () => {
  carregando.value = true
  const ret = await sRelogio.sincronizacao()
  carregando.value = false
  relogios.value = ret?.relogios || []
  // nada vem marcado: quem escolhe é o RH
  itens.value = (ret?.itens || []).map((i) => ({ ...i, marcado: false }))
}

watch(dialog, (aberto) => {
  if (!aberto) return
  feitos.value = 0
  total.value = 0
  relogios.value = []
  itens.value = []
  carregar()
})

const marcados = computed(() => itens.value.filter((i) => i.marcado))

// Número Ponto com mais de uma opção: escolher já marca a linha
const escolherNumero = (item, valor) => {
  item.numero.valor = valor
  item.marcado = true
}

// PIS diferente entre o relógio e o cadastro: escolher já marca a linha
const escolherPis = (item, valor) => {
  item.escolhaPis = valor
  item.marcado = true
}

// trocar no relógio o PIS da ficha pelo do cadastro (sem a opção de trazer, é a única)
const vaiTrocar = (item) => !!item.trocar && (!item.pis || item.escolhaPis === 'cadastro')

// trazer para o cadastro o PIS do relógio
const vaiTrazer = (item) => !!item.pis && (!item.trocar || item.escolhaPis === 'relogio')

const podeMarcar = (item) =>
  !item.motivo &&
  !(item.numero && !item.numero.valor) &&
  !(item.pis && item.trocar && !item.escolhaPis)

// o botão marca quem pode ir; quem ainda tem o que escolher fica de fora
const marcaveis = computed(() => itens.value.filter((i) => podeMarcar(i)))

const todosMarcados = computed(
  () => marcaveis.value.length > 0 && marcaveis.value.every((i) => i.marcado),
)

const marcarTodos = () => {
  const marcar = !todosMarcados.value
  marcaveis.value.forEach((i) => (i.marcado = marcar))
}

// 'Botânico, Depósito e Imperial'
const juntar = (nomes) =>
  nomes.length > 1 ? `${nomes.slice(0, -1).join(', ')} e ${nomes[nomes.length - 1]}` : nomes[0]

// O PIS de 12 dígitos (o que o Secullum inventa para quem não tem) não cabe na máscara
const pis = (valor) => (valor && String(valor).length > 11 ? String(valor) : formataPisPasep(valor))

const textoNumero = (item) => {
  const n = item.numero
  if (n.padrao) return `Gravar o Número Ponto padrão ${n.valor}`
  if (item.numeroponto)
    return `Trocar o Número Ponto ${item.numeroponto} pelo ${n.valor} do relógio`
  return `Trazer o Número Ponto ${n.valor} do relógio`
}

const nomesTrocar = (item) => juntar(item.trocar.relogios.map((r) => r.relogioponto))

// a troca no relógio deixa o cadastro como está
const gravaCadastro = (item) => !vaiTrocar(item) && (vaiTrazer(item) || !!item.numero)

const sincronizar = async () => {
  const fila = marcados.value
  enviando.value = true
  feitos.value = 0
  total.value = fila.reduce(
    (soma, i) =>
      soma +
      (gravaCadastro(i) ? 1 : 0) +
      (vaiTrocar(i) ? i.trocar.relogios.length : 0) +
      i.incluir.length,
    0,
  )
  let incluidos = 0
  for (const item of fila) {
    if (gravaCadastro(item)) {
      atual.value = `${item.pessoa}: cadastro`
      const ok = await sRelogio.gravarCadastro(item.codcolaborador, {
        pispasep: vaiTrazer(item) ? item.pis.valor : null,
        numeroponto: item.numero?.valor ?? null,
      })
      feitos.value++
      if (!ok) {
        // sem o cadastro, não vai ao relógio
        feitos.value += item.incluir.length
        continue
      }
    }
    if (vaiTrocar(item)) {
      for (const r of item.trocar.relogios) {
        atual.value = `${item.pessoa}: PIS no ${r.relogioponto}`
        const ret = await sRelogio.trocarPis(r.codrelogioponto, item.codcolaborador, item.trocar.de)
        if (ret?.situacao === 'trocado') incluidos++
        feitos.value++
      }
    }
    for (const r of item.incluir) {
      atual.value = `${item.pessoa} no ${r.relogioponto}`
      const ret = await sRelogio.incluirColaborador(r.codrelogioponto, item.codcolaborador)
      if (ret?.situacao === 'incluido') incluidos++
      feitos.value++
    }
  }
  enviando.value = false
  atual.value = ''
  Notify.create({
    type: 'positive',
    color: 'green-5',
    message: incluidos
      ? `Sincronizado: ${incluidos} cadastro${incluidos > 1 ? 's' : ''} nos relógios. A digital se cadastra no próprio relógio.`
      : 'Sincronizado',
  })
  // o que sobrou é erro ou o que o RH deixou de fora: volta desmarcado
  await carregar()
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 700px; max-width: 95vw">
      <q-item-label header class="text-h6">Sincronizar com os relógios</q-item-label>
      <q-separator inset />

      <div v-if="carregando" class="q-pa-xl flex flex-center column">
        <q-spinner color="primary" size="40px" />
        <div class="text-caption text-grey-7 q-mt-sm">Lendo a lista de cada relógio…</div>
      </div>

      <q-card-section v-else class="scroll" style="max-height: 70vh">
        <!-- um card por relógio -->
        <div class="row q-col-gutter-sm q-mb-md">
          <div v-for="r in relogios" :key="r.codrelogioponto" class="col-xs-12 col-sm-4">
            <q-card bordered flat class="full-height q-pa-sm">
              <div class="text-body2">{{ r.relogioponto }}</div>
              <div v-if="r.erro" class="text-caption text-negative">{{ r.erro }}</div>
              <template v-else>
                <div class="text-caption text-grey-7">{{ r.cadastrados }} cadastrados</div>
                <div v-if="!r.incluir && !r.trocar" class="text-caption text-positive">
                  <q-icon name="task_alt" /> Tudo ok, nada pra fazer nesse relógio
                </div>
                <div v-if="r.incluir" class="text-caption">{{ r.incluir }} para mandar</div>
                <div v-if="r.trocar" class="text-caption">{{ r.trocar }} com PIS diferente</div>
              </template>
            </q-card>
          </div>
        </div>

        <!-- uma linha por pessoa, com tudo o que vai ser feito -->
        <q-card v-if="itens.length" bordered flat>
          <q-item-label header class="row items-center no-wrap">
            Colaboradores
            <q-space />
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              :icon="todosMarcados ? 'remove_done' : 'done_all'"
              :disable="enviando || !marcaveis.length"
              @click="marcarTodos()"
            >
              <q-tooltip>{{ todosMarcados ? 'Desmarcar todos' : 'Marcar todos' }}</q-tooltip>
            </q-btn>
          </q-item-label>

          <q-list separator>
            <q-item v-for="item in itens" :key="item.codcolaborador">
              <q-item-section side top>
                <q-checkbox v-model="item.marcado" :disable="enviando || !podeMarcar(item)" />
              </q-item-section>
              <q-item-section>
                <q-item-label :class="item.motivo ? 'text-grey-6' : ''">
                  {{ item.pessoa }}
                </q-item-label>
                <q-item-label caption>{{ item.filial }}</q-item-label>

                <q-item-label v-if="item.motivo" caption class="text-orange-8">
                  {{ item.motivo }}
                </q-item-label>

                <!-- o RH marca o PIS que vale; nenhum vem marcado -->
                <template v-if="item.pis && item.trocar">
                  <q-item-label caption class="text-grey-9">
                    PIS diferente no relógio e no sistema:
                  </q-item-label>
                  <q-item-label caption class="text-grey-9">
                    <q-radio
                      :model-value="item.escolhaPis"
                      val="relogio"
                      size="xs"
                      style="margin-left: -7px"
                      :disable="enviando"
                      @update:model-value="(v) => escolherPis(item, v)"
                    >
                      Vale o do relógio: <span class="text-no-wrap">{{ pis(item.pis.valor) }}</span>
                    </q-radio>
                  </q-item-label>
                  <q-item-label caption class="text-grey-9">
                    <q-radio
                      :model-value="item.escolhaPis"
                      val="cadastro"
                      size="xs"
                      style="margin-left: -7px"
                      :disable="enviando"
                      @update:model-value="(v) => escolherPis(item, v)"
                    >
                      Vale o do sistema:
                      <span class="text-no-wrap">{{ pis(item.trocar.para) }}</span>
                    </q-radio>
                  </q-item-label>
                  <q-item-label v-if="vaiTrazer(item)" caption class="text-grey-9">
                    Trazer o PIS {{ pis(item.pis.valor) }} do relógio
                  </q-item-label>
                  <q-item-label v-if="vaiTrocar(item)" caption class="text-grey-9">
                    Trocar o PIS no {{ nomesTrocar(item) }} pelo {{ pis(item.trocar.para) }}
                  </q-item-label>
                </template>
                <q-item-label v-else-if="item.pis" caption class="text-grey-9">
                  Trazer o PIS {{ pis(item.pis.valor) }} do relógio
                  <template v-if="item.pispasep">(no cadastro: {{ pis(item.pispasep) }})</template>
                </q-item-label>
                <q-item-label v-else-if="item.trocar" caption class="text-grey-9">
                  Trocar no {{ nomesTrocar(item) }} o PIS {{ pis(item.trocar.de) }}, que é inválido,
                  pelo {{ pis(item.trocar.para) }} do cadastro
                </q-item-label>
                <q-item-label v-if="vaiTrocar(item)" caption class="text-orange-8">
                  A ficha velha sai do relógio: a digital precisa ser cadastrada de novo
                </q-item-label>

                <template v-if="item.numero">
                  <q-item-label v-if="item.numero.opcoes.length === 1" caption class="text-grey-9">
                    {{ textoNumero(item) }}
                  </q-item-label>
                  <template v-else>
                    <!-- o RH marca o Número Ponto que vale; nenhum vem marcado -->
                    <q-item-label caption class="text-grey-9">
                      Número Ponto diferente entre os relógios:
                    </q-item-label>
                    <q-item-label
                      v-for="o in item.numero.opcoes"
                      :key="o.valor"
                      caption
                      class="text-grey-9"
                    >
                      <q-radio
                        :model-value="item.numero.valor"
                        :val="o.valor"
                        size="xs"
                        style="margin-left: -7px"
                        :disable="enviando"
                        @update:model-value="(v) => escolherNumero(item, v)"
                      >
                        Vale o do {{ juntar(o.relogios) }}:
                        <span class="text-no-wrap">{{ o.valor }}</span>
                      </q-radio>
                    </q-item-label>
                  </template>
                </template>

                <q-item-label v-if="item.incluir.length" caption class="text-grey-9">
                  Mandar ao {{ juntar(item.incluir.map((r) => r.relogioponto)) }}
                </q-item-label>

                <q-item-label
                  v-for="aviso in item.avisos"
                  :key="aviso"
                  caption
                  class="text-orange-8"
                >
                  {{ aviso }}
                </q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>

        <div v-else-if="relogios.length" class="text-center text-positive q-pa-md">
          <q-icon name="task_alt" size="sm" /> Tudo ok: cadastro e relógios em dia
        </div>
      </q-card-section>

      <q-card-section v-if="enviando || feitos" class="q-pt-none">
        <q-linear-progress
          :value="total ? feitos / total : 0"
          color="primary"
          rounded
          size="8px"
          class="q-mb-xs"
        />
        <div class="text-caption text-grey-7">
          {{ feitos }} de {{ total }}<template v-if="atual"> · {{ atual }}</template>
        </div>
      </q-card-section>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
        <q-btn
          flat
          :label="`Sincronizar (${marcados.length})`"
          :loading="enviando"
          :disable="enviando || carregando || !marcados.length"
          @click="sincronizar()"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
