<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { formataHora } from '@components/formatters'
import MgEmptyState from '@components/MgEmptyState.vue'
import DialogClienteBalcao from 'components/atendimento/DialogClienteBalcao.vue'
import DialogWhatsapp from 'components/atendimento/DialogWhatsapp.vue'
import { useAcoesFila } from 'src/composables/useAcoesFila'
import { atendimentoStore, avatar, FILAS } from 'stores/atendimento'
import { sincronizacaoStore } from 'stores/sincronizacao'

// O painel da direita da fila de cópias (TASK-323): o cabeçalho da tela (o setor, a listagem, o
// atualizar, a senha pelo WhatsApp e o atender sem senha), quem espera e os números do dia. Quem
// espera vem por fila, cada uma com a meta; dentro dela, a ordem do peso (espera ÷ meta), e a
// primeira de todas é a próxima. No fim, os pedidos de quem ainda está fora da loja, na ordem do
// envio. O clique abre o atendimento no meio da tela; o clique duplo faz a ação: Atender ou
// Adiantar.
const router = useRouter()
const sAtendimento = atendimentoStore()
const sSinc = sincronizacaoStore()
const acoes = useAcoesFila()

const fila = computed(() => sAtendimento.fila)
const esperando = computed(() => (fila.value?.fila || []).filter((f) => f.tipo === 'senha'))
const primeira = computed(() => esperando.value[0]?.codatendimentosenha)

// preferencial e normal sempre (são as do totem); rápido e retirada só com senha
const porFila = computed(() =>
  FILAS.map((f) => ({
    ...f,
    senhas: esperando.value.filter((s) => s.fila === f.value),
    meta: fila.value?.filas.find((r) => r.fila === f.value)?.meta,
  })).filter((f) => ['preferencial', 'normal'].includes(f.value) || f.senhas.length > 0),
)
const foraDaLoja = computed(() => (fila.value?.fila || []).filter((f) => f.tipo === 'pedido'))

const minutos = (segundos) => Math.floor((segundos || 0) / 60)

const dialogWhatsapp = ref(false)

// o cliente chegou ao balcão sem senha (TASK-330): ela nasce em atendimento comigo e abre no meio
const dialogSemSenha = ref(false)
const aoAtenderSemSenha = (criada) =>
  router.push(`/atendimento/senha/${criada.codatendimentosenha}`)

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
      <!-- quem espera, por fila: o clique duplo atende -->
      <template v-for="f in porFila" :key="f.value">
        <q-item-label header class="row items-center no-wrap">
          {{ f.label }}
          <q-badge rounded color="grey-6" :label="f.senhas.length" class="q-ml-xs" />
          <span class="q-ml-xs">· meta {{ f.meta }} min</span>
        </q-item-label>
        <q-item
          v-for="s in f.senhas"
          :key="s.codatendimentosenha"
          clickable
          v-ripple
          :to="`/atendimento/senha/${s.codatendimentosenha}`"
          exact
          active-class="bg-blue-1"
          @dblclick="acoes.chamar(s)"
        >
          <q-item-section avatar>
            <q-avatar :color="avatar(s).cor" text-color="white" :icon="avatar(s).icone" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-medium">
              {{ s.senha }}
              <q-badge
                v-if="s.codatendimentosenha === primeira"
                color="green-6"
                label="próxima"
                class="q-ml-xs"
                align="middle"
              />
            </q-item-label>
            <q-item-label caption>
              <template v-if="s.pedido?.nome">{{ s.pedido.nome }} · </template>
              espera {{ minutos(s.espera) }} de {{ f.meta }} min
              <template v-if="s.retorno"> · voltou às {{ formataHora(s.retorno) }}</template>
            </q-item-label>
          </q-item-section>
        </q-item>
      </template>

      <!-- quem mandou o pedido e ainda não chegou: o clique duplo adianta -->
      <template v-if="foraDaLoja.length">
        <q-item-label header class="row items-center no-wrap">
          Fora da loja
          <q-badge rounded color="grey-6" :label="foraDaLoja.length" class="q-ml-xs" />
        </q-item-label>
        <q-item
          v-for="f in foraDaLoja"
          :key="f.pedido.codatendimentopedido"
          clickable
          v-ripple
          :to="`/atendimento/pedido/${f.pedido.codatendimentopedido}`"
          exact
          active-class="bg-blue-1"
          @dblclick="acoes.adiantar(f.pedido)"
        >
          <q-item-section avatar>
            <q-avatar color="grey-6" text-color="white" icon="smartphone" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-medium">{{ f.pedido.nome }}</q-item-label>
            <q-item-label caption>enviado às {{ formataHora(f.pedido.criacao) }}</q-item-label>
          </q-item-section>
        </q-item>
      </template>
      <MgEmptyState v-if="!fila.fila.length" icon="confirmation_number" plain>
        Ninguém esperando na fila.
      </MgEmptyState>

      <!-- quem está sendo atendido, o pronto de qualquer dia e o fechado hoje -->
      <q-separator spaced />
      <q-item>
        <q-item-section avatar>
          <q-icon name="campaign" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ fila.eu.length + fila.outros.length }}</q-item-label>
          <q-item-label caption>Em atendimento</q-item-label>
        </q-item-section>
      </q-item>
      <q-item>
        <q-item-section avatar>
          <q-icon name="inventory_2" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ fila.prontos.length }}</q-item-label>
          <q-item-label caption>Prontos, esperando o cliente</q-item-label>
        </q-item-section>
      </q-item>
      <q-item>
        <q-item-section avatar>
          <q-icon name="done_all" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ fila.atendidas }}</q-item-label>
          <q-item-label caption>Entregues hoje</q-item-label>
        </q-item-section>
      </q-item>
    </q-list>

    <DialogWhatsapp v-model="dialogWhatsapp" />
    <DialogClienteBalcao v-model="dialogSemSenha" @salvo="aoAtenderSemSenha" />
  </div>
</template>
