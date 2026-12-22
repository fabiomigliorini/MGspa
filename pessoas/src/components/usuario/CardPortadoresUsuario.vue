<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgEmptyState from '@components/MgEmptyState.vue'
import { usuarioStore } from 'src/stores/usuario'
import DialogUsuarioPortador from 'components/usuario/DialogUsuarioPortador.vue'

// Os portadores do usuário e o papel em cada um (TASK-99). O mesmo papel se altera também no
// detalhe do portador no Contas; aqui, o lápis só aparece onde quem está logado é gestor do
// portador (ou Administrador).

const props = defineProps({
  codusuario: { type: Number, required: true },
})

const $q = useQuasar()
const sUsuario = usuarioStore()

const portadores = ref([])
const carregando = ref(false)
const dialog = ref(false)
const portador = ref(null)

const carregar = async () => {
  carregando.value = true
  try {
    portadores.value = await sUsuario.portadores(props.codusuario)
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data?.message || 'Erro ao carregar os portadores',
    })
  } finally {
    carregando.value = false
  }
}

watch([() => props.codusuario, () => sUsuario.portadoresAlterados], carregar, { immediate: true })

const abrir = (linha) => {
  portador.value = linha
  dialog.value = true
}
</script>

<template>
  <q-card bordered flat>
    <q-item-label header class="row items-center no-wrap">
      Portadores
      <q-space />
      <q-btn flat dense round size="sm" color="primary" icon="add" @click="abrir(null)">
        <q-tooltip>Acrescentar portador</q-tooltip>
      </q-btn>
    </q-item-label>

    <q-inner-loading :showing="carregando" />

    <q-list v-if="portadores.length">
      <q-item v-for="linha in portadores" :key="linha.codportadorusuario">
        <q-item-section avatar>
          <q-icon name="wallet" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="ellipsis">{{ linha.portador }}</q-item-label>
          <q-item-label caption>
            {{ linha.papeldescricao }}
            <template v-if="linha.inativo"> · portador inativo</template>
          </q-item-label>
        </q-item-section>
        <q-item-section side v-if="linha.podealterar">
          <q-btn flat dense round size="sm" color="grey-7" icon="edit" @click="abrir(linha)">
            <q-tooltip>Alterar</q-tooltip>
          </q-btn>
        </q-item-section>
      </q-item>
    </q-list>

    <MgEmptyState v-else-if="!carregando" plain icon="wallet"> Nenhum portador. </MgEmptyState>
  </q-card>

  <DialogUsuarioPortador
    v-model="dialog"
    :codusuario="codusuario"
    :portador="portador"
    @salvou="(lista) => (portadores = lista)"
  />
</template>
