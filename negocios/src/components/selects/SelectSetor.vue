<script setup>
import { ref, onMounted } from 'vue'
import { db } from 'boot/db'
import { sincronizacaoStore } from 'stores/sincronizacao'
import MgSelect from '@components/MgSelect.vue'

// setor do negócio (TASK-292), offline como o SelectEstoqueLocal: só os ativos
const sSinc = sincronizacaoStore()

const opcoes = ref([])
const filtrado = ref([])

const carregar = async () => {
  opcoes.value = (await db.setor.orderBy('setor').toArray()).filter((s) => s.inativo == null)
  filtrado.value = opcoes.value
}

onMounted(async () => {
  await carregar()
  // aparelho que ainda não sincronizou depois da atualização: a tabela está vazia
  if (!opcoes.value.length && (await sSinc.silentSincronizarSetor())) {
    await carregar()
  }
})

const pesquisa = (val, update) => {
  update(() => {
    const termo = val.toLowerCase()
    filtrado.value = termo
      ? opcoes.value.filter((s) => s.setor.toLowerCase().includes(termo))
      : opcoes.value
  })
}
</script>
<template>
  <MgSelect
    :options="filtrado"
    use-input
    @filter="pesquisa"
    emit-value
    map-options
    option-value="codsetor"
    option-label="setor"
    v-bind="$attrs"
    options-cover
  >
    <template v-slot:option="scope">
      <q-item v-bind="scope.itemProps">
        <q-item-section avatar>
          <q-icon name="groups" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ scope.opt.setor }}</q-item-label>
          <q-item-label caption>{{ scope.opt.unidadenegocio }}</q-item-label>
        </q-item-section>
      </q-item>
    </template>
  </MgSelect>
</template>
