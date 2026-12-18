<script setup>
import { onUnmounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useQuasar } from 'quasar'
import { extrairErro } from '@components/extrairErro'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataCodigo, formataReal, formataTimestamp } from '@components/formatters'
import { atendimentoStore, fila as filaDe, situacao as situacaoDe } from 'stores/atendimento'

// Listagem de atendimentos de cópias (TASK-323): cada linha é um atendimento (a senha do balcão,
// a do pedido pelo celular ou o pedido que nunca chegou), do mais novo para o mais antigo, nos
// filtros do painel lateral (nenhum por padrão). A linha só navega; reabrir e desfazer o
// cancelamento ficam no detalhe.
const $q = useQuasar()
const sAtendimento = atendimentoStore()
const { filtros, atendimentos, carregandoListagem } = storeToRefs(sAtendimento)
const scrollRef = ref(null)

const carregarMais = async (pagina, done) => {
  try {
    done(!(await sAtendimento.carregarListagem(pagina)))
  } catch (e) {
    $q.notify({ color: 'red-5', message: extrairErro(e, 'Não consegui carregar os atendimentos.') })
    done(true)
  }
}

const endereco = (a) =>
  a.codatendimentosenha
    ? `/atendimento/senha/${a.codatendimentosenha}`
    : `/atendimento/pedido/${a.codatendimentopedido}`

// Filtro mudou: volta o scroll para a página 1. Uma espera só para o filtro inteiro, porque o
// campo de número emite a cada tecla.
let timer = null
watch(
  filtros,
  () => {
    clearTimeout(timer)
    timer = setTimeout(() => {
      atendimentos.value = []
      scrollRef.value.reset()
      scrollRef.value.resume()
      scrollRef.value.trigger()
    }, 500)
  },
  { deep: true },
)
onUnmounted(() => clearTimeout(timer))
</script>

<template>
  <q-page>
    <q-infinite-scroll ref="scrollRef" @load="carregarMais" :offset="250">
      <div class="q-pa-md" style="max-width: 1086px; margin: auto">
        <MgEmptyState v-if="!carregandoListagem && !atendimentos.length" icon="history">
          Nenhum atendimento nos filtros escolhidos.
        </MgEmptyState>

        <q-card v-else flat bordered>
          <q-list separator>
            <q-item
              v-for="a in atendimentos"
              :key="(a.codatendimentosenha || 0) + '-' + (a.codatendimentopedido || 0)"
              clickable
              :to="endereco(a)"
              class="q-py-xs"
            >
              <q-item-section avatar>
                <q-icon v-if="a.whatsapp" name="mdi-whatsapp" color="green-7" />
                <q-icon
                  v-else-if="a.senha"
                  :name="filaDe(a.fila).icone"
                  :color="filaDe(a.fila).cor"
                />
                <q-icon v-else name="smartphone" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <div class="row items-start full-width">
                  <div class="col-4 col-sm-2 q-pr-sm">
                    <div class="text-body2 text-weight-medium ellipsis">
                      {{ a.senha || 'Sem senha' }}
                    </div>
                    <div class="text-caption text-grey-7 ellipsis">
                      <template v-if="a.codatendimentopedido">
                        Pedido {{ formataCodigo(a.codatendimentopedido) }}
                      </template>
                      <template v-else>{{ a.setor }}</template>
                    </div>
                  </div>
                  <div class="col-8 col-sm-4 q-pr-sm">
                    <div class="text-body2 ellipsis">{{ a.nome || 'Balcão' }}</div>
                    <div class="text-caption text-grey-7 ellipsis">
                      <template v-if="a.usuarioatendida"
                        >Entregue por {{ a.usuarioatendida }}</template
                      >
                      <template v-else-if="a.usuariochamada">
                        Chamada por {{ a.usuariochamada }}
                      </template>
                      <template v-else>{{ a.filadescricao || 'Fora da loja' }}</template>
                    </div>
                  </div>
                  <div
                    class="col-5 col-sm-2 q-pr-sm text-body2 ellipsis"
                    :class="`text-${situacaoDe(a.situacao).cor}`"
                  >
                    <q-icon :name="situacaoDe(a.situacao).icone" size="xs" class="q-mr-xs gt-xs" />
                    {{ a.situacaodescricao }}
                  </div>
                  <div class="col-3 col-sm-2 q-pr-sm text-body2 text-right">
                    <template v-if="a.valor">{{ formataReal(a.valor) }}</template>
                  </div>
                  <div class="col-4 col-sm-2 text-body2 text-right ellipsis">
                    {{ formataTimestamp(a.inicio, 2) }}
                  </div>
                  <!-- o recado do cliente e a anotação do atendimento (TASK-330) -->
                  <div
                    v-if="a.observacoes || a.observacoesatendimento"
                    class="col-12 text-caption text-grey-7 ellipsis"
                  >
                    <q-icon name="chat" size="xs" class="q-mr-xs" />
                    {{ [a.observacoes, a.observacoesatendimento].filter(Boolean).join(' · ') }}
                  </div>
                </div>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>
      </div>

      <template #loading>
        <div class="row justify-center q-my-md">
          <q-spinner-dots color="primary" size="32px" />
        </div>
      </template>
    </q-infinite-scroll>
  </q-page>
</template>
