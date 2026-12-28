<script setup>
// Os destinos do dinheiro do portador em espécie (TASK-276): para onde este caixa pode mandar
// dinheiro. A transferência em espécie só vai para um destino da lista, no negocios e no contas, e
// o destino da lista não pede papel de depositante. Só o Financeiro abre (o botão no cabeçalho do
// detalhe, ao lado do cadeado dos usuários).
// A lista é um formulário, como a dos usuários: incluir e tirar mexem só aqui; o Salvar manda a
// lista inteira e o Cancelar descarta.
import { ref, computed, watch } from 'vue'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import { periodoStore } from '@components/stores/periodoStore'

const store = periodoStore()

const lista = ref([])
const novo = ref(null)
// fora do select: este portador e os que já estão na lista
const excluir = computed(() => [
  store.portador?.codportador,
  ...lista.value.map((d) => d.codportador),
])

watch(
  () => store.dialogDestinos,
  async (aberto) => {
    if (!aberto) return
    lista.value = []
    novo.value = null
    await store.buscarDestinos()
    lista.value = store.destinos.map((d) => ({ ...d }))
  },
)

// quem entra vai para o topo, à vista
function incluir(opt) {
  if (!opt) return
  lista.value.unshift({
    codportador: opt.codportador,
    portador: opt.portador,
    tipo: opt.tipo,
    filial: opt.filial,
    banco: opt.banco,
    inativo: opt.inativo,
  })
  novo.value = null
}

function tirar(d) {
  lista.value = lista.value.filter((x) => x !== d)
}

async function salvar() {
  if (await store.salvarDestinos(lista.value)) store.dialogDestinos = false
}
</script>

<template>
  <q-dialog v-model="store.dialogDestinos">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw; max-height: 90vh">
      <q-item-label header class="col-auto text-h6">
        Destinos de {{ store.portador?.portador }}
      </q-item-label>
      <q-separator inset />
      <q-card-section class="col-auto text-caption text-grey-7 q-pb-none">
        Para onde este caixa pode mandar dinheiro. A transferência em espécie só vai para um destino
        da lista, sem pedir papel no destino.
      </q-card-section>

      <q-card-section class="col-auto">
        <MgSelectPortador
          v-model="novo"
          label="Incluir destino"
          :tipos="['E', 'B']"
          :excluir="excluir"
          autofocus
          @select="incluir"
        />
      </q-card-section>

      <q-card-section class="col scroll q-pt-none">
        <q-list separator>
          <q-item v-for="d in lista" :key="d.codportador">
            <q-item-section avatar>
              <q-icon :name="d.tipo === 'E' ? 'savings' : 'account_balance'" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label :class="d.inativo ? 'text-grey-6' : ''">
                {{ d.portador }}
                <q-badge v-if="d.inativo" color="orange-7" class="q-ml-xs">Inativo</q-badge>
              </q-item-label>
              <q-item-label caption>
                {{ [d.filial, d.banco].filter(Boolean).join(' · ') }}
              </q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-btn flat dense round size="sm" color="grey-7" icon="close" @click="tirar(d)">
                <q-tooltip>Tirar da lista</q-tooltip>
              </q-btn>
            </q-item-section>
          </q-item>
          <q-item v-if="!lista.length">
            <q-item-section class="text-grey-7">
              Nenhum destino: este caixa não manda dinheiro para lugar nenhum.
            </q-item-section>
          </q-item>
        </q-list>
      </q-card-section>

      <q-separator inset />
      <q-card-actions align="right" class="col-auto">
        <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" v-close-popup />
        <q-btn flat label="Salvar" color="primary" :loading="store.salvando" @click="salvar" />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
