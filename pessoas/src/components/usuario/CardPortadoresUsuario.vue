<script setup>
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgEmptyState from '@components/MgEmptyState.vue'
import { usuarioStore } from 'src/stores/usuario'
import { useAuthStore } from 'src/stores'
import DialogUsuarioPortador from 'components/usuario/DialogUsuarioPortador.vue'

// Os portadores do usuário e o papel em cada um (TASK-99): um card por papel, com os portadores
// em etiquetas. O mesmo papel se altera também no detalhe do portador no Contas; aqui, a etiqueta
// só abre a janela para o RH e onde quem está logado é gestor do portador (ou Administrador). No
// Meu perfil de quem não é do RH, a lista é só para ver.

const props = defineProps({
  codusuario: { type: Number, required: true },
})

const $q = useQuasar()
const sUsuario = usuarioStore()
const user = useAuthStore()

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

// a API já manda na ordem Gestor, Operador, Depositante
const papeis = computed(() => {
  const ret = []
  for (const linha of portadores.value) {
    let papel = ret.find((p) => p.papel === linha.papel)
    if (!papel) {
      papel = { papel: linha.papel, descricao: linha.papeldescricao, portadores: [] }
      ret.push(papel)
    }
    papel.portadores.push(linha)
  }
  return ret
})

watch([() => props.codusuario, () => sUsuario.portadoresAlterados], carregar, { immediate: true })

const podeAlterar = (linha) => linha.podealterar && user.temPermissao('Recursos Humanos')

const abrir = (linha) => {
  portador.value = linha
  dialog.value = true
}
</script>

<template>
  <div class="row q-col-gutter-md">
    <div class="col-12">
      <div class="row items-center no-wrap text-subtitle1 text-grey-8">
        Portadores
        <q-space />
        <q-btn
          v-if="user.temPermissao('Recursos Humanos')"
          flat
          dense
          round
          size="sm"
          color="primary"
          icon="add"
          @click="abrir(null)"
        >
          <q-tooltip>Acrescentar portador</q-tooltip>
        </q-btn>
      </div>
    </div>

    <div v-for="papel in papeis" :key="papel.papel" class="col-12 col-md-6 col-lg-4">
      <q-card bordered flat class="full-height">
        <q-item-label header>{{ papel.descricao }}</q-item-label>
        <q-card-section class="q-pt-none">
          <q-chip
            v-for="linha in papel.portadores"
            :key="linha.codportadorusuario"
            outline
            :clickable="podeAlterar(linha)"
            :class="{ 'text-grey-6': linha.inativo }"
            :label="linha.inativo ? linha.portador + ' · inativo' : linha.portador"
            @click="podeAlterar(linha) && abrir(linha)"
          />
        </q-card-section>
      </q-card>
    </div>

    <div v-if="!carregando && !portadores.length" class="col-12">
      <MgEmptyState icon="wallet">Nenhum portador.</MgEmptyState>
    </div>
  </div>

  <DialogUsuarioPortador
    v-model="dialog"
    :codusuario="codusuario"
    :portador="portador"
    :atuais="portadores"
    @salvou="(lista) => (portadores = lista)"
  />
</template>
