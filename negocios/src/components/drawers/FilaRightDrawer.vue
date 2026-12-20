<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { formataHora, formataTimestamp } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import MgEmptyState from '@components/MgEmptyState.vue'
import DialogClienteBalcao from 'components/atendimento/DialogClienteBalcao.vue'
import DialogContador from 'components/atendimento/DialogContador.vue'
import DialogWhatsapp from 'components/atendimento/DialogWhatsapp.vue'
import { useAcoesFila } from 'src/composables/useAcoesFila'
import { atendimentoStore, cliente, fila as filaDe, paginas } from 'stores/atendimento'
import { sincronizacaoStore } from 'stores/sincronizacao'

// O painel da direita da fila de cópias (TASK-323): o cabeçalho da tela (o setor, a listagem, o
// atualizar, a senha pelo WhatsApp e o atender sem senha), quem espera e os números do dia. Quem
// espera vem numa lista só (TASK-333), as senhas e os pedidos de quem ainda está fora da loja, na
// ordem do peso (espera ÷ meta) que o servidor manda; o ícone diz a fila de cada senha, e o
// celular cinza, quem está fora. A próxima é a primeira senha: o pedido de fora nunca é. O clique
// abre o atendimento no meio da tela; o clique duplo faz a ação: Atender ou Adiantar.
const router = useRouter()
const sAtendimento = atendimentoStore()
const sSinc = sincronizacaoStore()
const acoes = useAcoesFila()

const fila = computed(() => sAtendimento.fila)
const linhas = computed(() => fila.value?.fila || [])
const primeira = computed(() => linhas.value.find((l) => l.senha)?.codatendimento || null)
const indicadores = computed(() => fila.value?.indicadores)

const minutos = (segundos) => Math.floor((segundos || 0) / 60)
// o envio de hoje é só a hora; o de outro dia leva a data
const quando = (v) => (v.slice(0, 10) === hoje() ? `às ${formataHora(v)}` : formataTimestamp(v, 2))
// a mediana do dia; sem nenhuma senha na conta, o traço
const tempo = (valor) => (valor === null || valor === undefined ? '—' : `${valor} min`)

// de onde veio o pedido da senha: o WhatsApp ou o celular do cliente (o do balcão não diz nada)
const origem = (pedido) => {
  if (!pedido) return null
  if (pedido.whatsapp) return 'WhatsApp'
  return pedido.balcao ? null : 'celular'
}

const dialogWhatsapp = ref(false)

// o contador de cada fila: o operador zera o de uma (TASK-343)
const dialogContador = ref(false)

// o cliente chegou ao balcão sem senha (TASK-330): ela nasce em atendimento comigo e abre no meio
const dialogSemSenha = ref(false)
const aoAtenderSemSenha = (criada) => router.push(`/atendimento/${criada.codatendimento}`)

const carregar = async () => {
  try {
    await sAtendimento.carregarFila()
  } catch (e) {
    acoes.avisarErro(e, 'Não consegui carregar a fila.')
  }
}
</script>

<template>
  <div class="full-height bg-white">
    <q-item>
      <q-item-section>
        <q-item-label class="text-h6">Fila de cópias</q-item-label>
        <q-item-label caption>
          {{ fila?.setor || sSinc.pdv.setor }}
          <template v-if="sSinc.pdv.apelido"> · {{ sSinc.pdv.apelido }}</template>
        </q-item-label>
      </q-item-section>
    </q-item>
    <div class="row justify-end q-px-sm">
      <q-btn flat dense round size="sm" color="grey-7" icon="history" to="/atendimento">
        <q-tooltip>Listagem de atendimentos</q-tooltip>
      </q-btn>
      <q-btn
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="refresh"
        :loading="sAtendimento.carregando && !fila"
        @click="carregar"
      >
        <q-tooltip>Atualizar</q-tooltip>
      </q-btn>
      <q-btn
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="restart_alt"
        @click="dialogContador = true"
      >
        <q-tooltip>Zerar contador</q-tooltip>
      </q-btn>
      <q-btn
        flat
        dense
        round
        size="sm"
        color="primary"
        icon="mdi-whatsapp"
        @click="dialogWhatsapp = true"
      >
        <q-tooltip>Senha pelo WhatsApp</q-tooltip>
      </q-btn>
      <q-btn
        flat
        dense
        round
        size="sm"
        color="primary"
        icon="person_add"
        @click="dialogSemSenha = true"
      >
        <q-tooltip>Atender sem senha</q-tooltip>
      </q-btn>
    </div>

    <q-list v-if="fila">
      <!-- quem espera, numa lista só: o clique duplo atende a senha e adianta o pedido de fora -->
      <q-item-label header class="row items-center no-wrap">
        Fila
        <q-badge rounded color="grey-6" :label="linhas.length" class="q-ml-xs" />
      </q-item-label>
      <template v-for="l in linhas" :key="l.codatendimento">
        <q-item
          v-if="l.senha"
          clickable
          v-ripple
          :to="`/atendimento/${l.codatendimento}`"
          exact
          active-class="bg-blue-1"
          @dblclick="acoes.chamar(l)"
        >
          <q-item-section avatar>
            <q-avatar :color="filaDe(l.fila).cor" text-color="white" :icon="filaDe(l.fila).icone">
              <q-tooltip>{{ filaDe(l.fila).label }}</q-tooltip>
            </q-avatar>
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-medium">
              {{ l.senha }}
              <q-badge
                v-if="l.codatendimento === primeira"
                color="green-6"
                label="próxima"
                class="q-ml-xs"
                align="middle"
              />
            </q-item-label>
            <q-item-label v-if="l.pedido?.nome" caption>
              {{ cliente(l.pedido.nome, l.pedido.celular) }}
            </q-item-label>
            <q-item-label caption>
              <template v-if="origem(l.pedido)">{{ origem(l.pedido) }} · </template>
              espera {{ minutos(l.espera) }} de {{ l.meta }} min
              <template v-if="l.retorno"> · voltou às {{ formataHora(l.retorno) }}</template>
            </q-item-label>
            <q-item-label v-if="paginas(l.pedido?.impressoes)" caption>
              {{ paginas(l.pedido.impressoes) }}
            </q-item-label>
          </q-item-section>
        </q-item>
        <q-item
          v-else
          clickable
          v-ripple
          :to="`/atendimento/${l.codatendimento}`"
          exact
          active-class="bg-blue-1"
          @dblclick="acoes.adiantar(l)"
        >
          <q-item-section avatar>
            <q-avatar color="grey-6" text-color="white" icon="smartphone">
              <q-tooltip>Fora da loja</q-tooltip>
            </q-avatar>
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-medium">{{ l.pedido.nome }}</q-item-label>
            <q-item-label v-if="l.pedido.celular" caption>
              {{ cliente(null, l.pedido.celular) }}
            </q-item-label>
            <q-item-label caption>
              fora da loja
              <template v-if="l.pedido.whatsapp"> · WhatsApp</template>
              · enviado {{ quando(l.pedido.criacao) }}
            </q-item-label>
            <q-item-label v-if="paginas(l.pedido.impressoes)" caption>
              {{ paginas(l.pedido.impressoes) }}
            </q-item-label>
          </q-item-section>
        </q-item>
      </template>
      <MgEmptyState v-if="!linhas.length" icon="confirmation_number" plain>
        Ninguém esperando na fila.
      </MgEmptyState>

      <!-- os números do dia: quem está sendo atendido, o pronto de qualquer dia, o fechado hoje e
           os indicadores (os tempos são a mediana: o pronto marcado em lote puxa a média) -->
      <q-separator spaced />
      <div class="row q-col-gutter-md q-px-md q-pb-md">
        <div class="col-6">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Em atendimento</div>
            <div class="text-h6">{{ fila.eu.length + fila.outros.length }}</div>
          </q-card>
        </div>
        <div class="col-6">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Prontos</div>
            <div class="text-h6">{{ fila.prontos.length }}</div>
            <div class="text-caption text-grey-7">esperando o cliente</div>
          </q-card>
        </div>
        <div class="col-6">
          <q-card bordered flat class="q-py-sm text-center full-height">
            <div class="text-caption text-grey-7">Entregues hoje</div>
            <div class="text-h6">{{ fila.atendidas }}</div>
          </q-card>
        </div>
        <template v-if="indicadores">
          <div class="col-6">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Senhas hoje</div>
              <div class="text-h6">{{ indicadores.emitidas }}</div>
            </q-card>
          </div>
          <div class="col-6">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Espera</div>
              <div class="text-h6">{{ tempo(indicadores.espera) }}</div>
              <div class="text-caption text-grey-7">
                {{ indicadores.dentrodameta }} de {{ indicadores.chamadas }} na meta
              </div>
            </q-card>
          </div>
          <div class="col-6">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Atendimento</div>
              <div class="text-h6">{{ tempo(indicadores.atendimento) }}</div>
              <div class="text-caption text-grey-7">da chamada ao pronto</div>
            </q-card>
          </div>
          <div class="col-6">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Retirada</div>
              <div class="text-h6">{{ tempo(indicadores.retirada) }}</div>
              <div class="text-caption text-grey-7">do pronto à entrega</div>
            </q-card>
          </div>
          <div class="col-6">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Desistências</div>
              <div class="text-h6">{{ indicadores.canceladas }}</div>
              <div class="text-caption text-grey-7">canceladas hoje</div>
            </q-card>
          </div>
          <div class="col-6">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">P&amp;B</div>
              <div class="text-h6">{{ indicadores.impressoes.pb }}</div>
              <div class="text-caption text-grey-7">páginas entregues</div>
            </q-card>
          </div>
          <div class="col-6">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Coloridas</div>
              <div class="text-h6">{{ indicadores.impressoes.cor }}</div>
              <div class="text-caption text-grey-7">páginas entregues</div>
            </q-card>
          </div>
          <div class="col-6">
            <q-card bordered flat class="q-py-sm text-center full-height">
              <div class="text-caption text-grey-7">Outros papéis</div>
              <div class="text-h6">{{ indicadores.impressoes.outros }}</div>
              <div class="text-caption text-grey-7">A3, cartão e foto</div>
            </q-card>
          </div>
        </template>
      </div>
    </q-list>

    <DialogWhatsapp v-model="dialogWhatsapp" />
    <DialogContador v-model="dialogContador" />
    <DialogClienteBalcao v-model="dialogSemSenha" @salvo="aoAtenderSemSenha" />
  </div>
</template>
