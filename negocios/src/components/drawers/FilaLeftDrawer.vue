<script setup>
import { computed } from 'vue'
import { formataHora, formataTimestamp } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import { useAcoesFila } from 'src/composables/useAcoesFila'
import {
  atendimentoStore,
  avatar,
  cliente,
  paginas,
  situacao as situacaoDe,
} from 'stores/atendimento'

// O painel da esquerda da fila de cópias (TASK-323): o que já está nas mãos da loja. Eu atendo,
// Outros atendem, os Prontos e as Últimas encerradas (quem espera fica no painel da direita).
// A senha com pedido mostra o cliente (nome e celular) e as páginas (TASK-333).
// O clique abre o atendimento no meio da tela (o endereço é o do detalhe); o clique duplo faz a
// ação do grupo: Assumir atendimento ou Entregue. Nas Últimas, o Reabrir e o Desfazer
// cancelamento ficam na linha do tempo e no cabeçalho do atendimento.
const sAtendimento = atendimentoStore()
const acoes = useAcoesFila()

const fila = computed(() => sAtendimento.fila)

const urlSenha = (s) => `/atendimento/senha/${s.codatendimentosenha}`

// a hora de hoje; a de outro dia leva a data
const quando = (v) => (v.slice(0, 10) === hoje() ? `às ${formataHora(v)}` : formataTimestamp(v, 2))
</script>

<template>
  <div class="full-height bg-white">
    <q-list v-if="fila">
      <!-- as senhas que eu chamei e ainda não ficaram prontas -->
      <q-item-label header class="row items-center no-wrap">
        Eu atendo
        <q-badge rounded color="grey-6" :label="fila.eu.length" class="q-ml-xs" />
      </q-item-label>
      <q-item
        v-for="s in fila.eu"
        :key="s.codatendimentosenha"
        clickable
        v-ripple
        :to="urlSenha(s)"
        exact
        active-class="bg-blue-1"
      >
        <q-item-section avatar>
          <q-avatar :color="avatar(s).cor" text-color="white" :icon="avatar(s).icone" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="text-weight-medium">{{ s.senha }}</q-item-label>
          <q-item-label v-if="s.pedido?.nome" caption>
            {{ cliente(s.pedido.nome, s.pedido.celular) }}
          </q-item-label>
          <q-item-label caption>chamada às {{ formataHora(s.chamada) }}</q-item-label>
          <q-item-label v-if="paginas(s.pedido?.impressoes)" caption>
            {{ paginas(s.pedido.impressoes) }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="!fila.eu.length">
        <q-item-section class="text-grey-6 text-caption"
          >Nenhum atendimento seu agora.</q-item-section
        >
      </q-item>

      <!-- os colegas: o clique duplo assume -->
      <template v-if="fila.outros.length">
        <q-separator spaced />
        <q-item-label header class="row items-center no-wrap">
          Outros atendem
          <q-badge rounded color="grey-6" :label="fila.outros.length" class="q-ml-xs" />
        </q-item-label>
        <q-item
          v-for="s in fila.outros"
          :key="s.codatendimentosenha"
          clickable
          v-ripple
          :to="urlSenha(s)"
          exact
          active-class="bg-blue-1"
          @dblclick="acoes.assumir(s)"
        >
          <q-item-section avatar>
            <q-avatar :color="avatar(s).cor" text-color="white" :icon="avatar(s).icone" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-medium">{{ s.senha }}</q-item-label>
            <q-item-label v-if="s.pedido?.nome" caption>
              {{ cliente(s.pedido.nome, s.pedido.celular) }}
            </q-item-label>
            <q-item-label caption>
              {{ s.usuariochamada || 'sem atendente' }} · desde {{ formataHora(s.chamada) }}
            </q-item-label>
            <q-item-label v-if="paginas(s.pedido?.impressoes)" caption>
              {{ paginas(s.pedido.impressoes) }}
            </q-item-label>
          </q-item-section>
        </q-item>
      </template>

      <!-- o serviço feito, esperando o cliente buscar (de qualquer dia): o clique duplo encerra -->
      <template v-if="fila.prontos.length">
        <q-separator spaced />
        <q-item-label header class="row items-center no-wrap">
          Prontos
          <q-badge rounded color="grey-6" :label="fila.prontos.length" class="q-ml-xs" />
        </q-item-label>
        <q-item
          v-for="s in fila.prontos"
          :key="s.codatendimentosenha"
          clickable
          v-ripple
          :to="urlSenha(s)"
          exact
          active-class="bg-blue-1"
          @dblclick="acoes.atender(s)"
        >
          <q-item-section avatar>
            <q-avatar color="teal" text-color="white" icon="inventory_2" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-medium">
              {{ s.senha }}
              <q-badge
                v-if="s.retirada"
                color="orange-8"
                :label="`chegou: ${s.retirada}`"
                class="q-ml-xs"
                align="middle"
              />
            </q-item-label>
            <q-item-label v-if="s.pedido?.nome" caption>
              {{ cliente(s.pedido.nome, s.pedido.celular) }}
            </q-item-label>
            <q-item-label caption>pronto às {{ formataHora(s.pronto) }}</q-item-label>
            <q-item-label v-if="paginas(s.pedido?.impressoes)" caption>
              {{ paginas(s.pedido.impressoes) }}
            </q-item-label>
          </q-item-section>
        </q-item>
      </template>

      <!-- as cinco que o setor encerrou por último: o clique abre, o atendimento reabre ou desfaz -->
      <q-separator spaced />
      <q-item-label header>Últimas</q-item-label>
      <q-item
        v-for="u in fila.ultimas"
        :key="u.tipo + (u.codatendimentosenha || u.codatendimentopedido)"
        clickable
        v-ripple
        :to="u.tipo === 'senha' ? urlSenha(u) : `/atendimento/pedido/${u.codatendimentopedido}`"
        exact
        active-class="bg-blue-1"
      >
        <q-item-section avatar>
          <q-avatar
            :color="situacaoDe(u.situacao).cor"
            text-color="white"
            :icon="situacaoDe(u.situacao).icone"
          />
        </q-item-section>
        <q-item-section>
          <q-item-label class="text-weight-medium">{{ u.senha || u.nome }}</q-item-label>
          <q-item-label v-if="u.senha ? u.nome || u.celular : u.celular" caption>
            {{ cliente(u.senha ? u.nome : null, u.celular) }}
          </q-item-label>
          <q-item-label caption>
            <template v-if="u.tipo === 'pedido'">pedido cancelado</template>
            <template v-else>{{ u.situacao === 'cancelado' ? 'cancelada' : 'entregue' }}</template>
            {{ quando(u.fim) }}
          </q-item-label>
          <q-item-label v-if="paginas(u.impressoes)" caption>
            {{ paginas(u.impressoes) }}
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="!fila.ultimas.length">
        <q-item-section class="text-grey-6 text-caption">Nada encerrado ainda.</q-item-section>
      </q-item>
    </q-list>

    <div v-else-if="sAtendimento.carregando" class="row justify-center q-pa-xl">
      <q-spinner color="primary" size="32px" />
    </div>
  </div>
</template>
