<script setup>
import { ref, computed, onMounted } from 'vue'
import { formataCodigo, formataTimestamp } from '@components/formatters'
import { atendimentoStore } from 'stores/atendimento'
import { distancia, formataDistancia, pegarLocalizacao } from 'src/utils/localizacao'

// A entrada do app: o QR da senha e o do totem levam direto à página certa. Aqui ficam os
// atendimentos que este aparelho abriu e ainda não acabaram, e os setores com fila para
// escolher onde fazer o pedido, do mais perto para o mais longe (TASK-324).
const sAtendimento = atendimentoStore()

const setores = ref([])
const carregando = ref(true)
const erro = ref(false)
const local = ref(null)

// com a localização, do mais perto para o mais longe; sem ela, na ordem do nome
const lista = computed(() => {
  const comDistancia = setores.value.map((s) => ({
    ...s,
    metros:
      local.value && s.latitude !== null
        ? distancia(local.value.latitude, local.value.longitude, s.latitude, s.longitude)
        : null,
  }))
  if (!local.value) return comDistancia
  return comDistancia.sort((a, b) => (a.metros ?? Infinity) - (b.metros ?? Infinity))
})

onMounted(async () => {
  try {
    setores.value = await sAtendimento.listarSetores()
  } catch {
    erro.value = true
  } finally {
    carregando.value = false
  }
  try {
    // para pôr em ordem, a posição do último minuto serve
    local.value = await pegarLocalizacao(10000, 60000)
  } catch {
    // sem localização: fica na ordem do nome
  }
})
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 600px; margin: auto">
      <q-card v-if="sAtendimento.pedidosEmAberto.length" flat bordered class="q-mb-md">
        <q-item-label header>Seus pedidos</q-item-label>
        <q-list separator>
          <q-item
            v-for="p in sAtendimento.pedidosEmAberto"
            :key="p.token"
            :to="`/atendimento/${p.token}`"
          >
            <q-item-section avatar>
              <q-avatar icon="description" color="primary" text-color="white" />
            </q-item-section>
            <q-item-section>
              <q-item-label>
                Atendimento {{ formataCodigo(p.codatendimento ?? p.codatendimentopedido) }}
              </q-item-label>
              <q-item-label caption>Desde {{ formataTimestamp(p.criacao) }}</q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-icon name="chevron_right" />
            </q-item-section>
          </q-item>
        </q-list>
      </q-card>

      <q-card flat bordered>
        <q-item-label header>Onde você vai buscar as cópias?</q-item-label>
        <div v-if="carregando" class="row justify-center q-pa-lg">
          <q-spinner color="primary" size="32px" />
        </div>
        <div v-else-if="erro" class="text-center text-grey-7 q-pa-lg">
          <q-icon name="wifi_off" color="grey-5" size="40px" />
          <div class="text-body2 q-mt-sm">Sem conexão. Recarregue a página.</div>
        </div>
        <q-list v-else separator>
          <q-item v-for="s in lista" :key="s.codsetor" :to="`/setor/${s.codsetor}`" class="q-py-md">
            <q-item-section avatar>
              <q-avatar icon="print" color="primary" text-color="white" />
            </q-item-section>
            <q-item-section>
              <q-item-label class="text-body1">{{ s.setor }}</q-item-label>
              <q-item-label caption>{{ s.unidade }}</q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-item-label v-if="s.metros !== null" class="text-grey-8">
                {{ formataDistancia(s.metros) }}
              </q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-icon name="chevron_right" />
            </q-item-section>
          </q-item>
        </q-list>
      </q-card>

      <div class="text-body2 text-grey-7 text-center q-mt-md">
        Já tem senha? Leia com a câmera do celular o QR do papel ou da tela do totem para acompanhar
        a sua vez.
      </div>
    </div>
  </q-page>
</template>
