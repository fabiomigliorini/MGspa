<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgSelectUsuario from '@components/MgSelectUsuario.vue'
import { usuarioStore } from 'src/stores/usuario'

// Copiar as permissões de outro usuário (TASK-99): este fica com os mesmos grupos, filiais e
// papéis nos portadores do escolhido, substituindo o que tinha. O grupo Administrador (para quem
// não é Administrador) e os portadores de que quem está logado não é gestor ficam como estavam.

const dialog = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sUsuario = usuarioStore()

const codusuarioorigem = ref(null)
const salvando = ref(false)

watch(dialog, (aberto) => {
  if (aberto) codusuarioorigem.value = null
})

const obrigatorio = (v) => !!v || 'Escolha de quem copiar'
const outro = (v) => v !== sUsuario.detalheUsuarios?.codusuario || 'Escolha outro usuário'

const copiar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    const avisos = await sUsuario.copiarPermissoes(
      sUsuario.detalheUsuarios.codusuario,
      codusuarioorigem.value,
    )
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: 'Permissões copiadas!',
    })
    avisos.forEach((message) =>
      $q.notify({
        color: 'orange-8',
        textColor: 'white',
        icon: 'warning',
        timeout: 10000,
        message,
      }),
    )
    dialog.value = false
  } catch (error) {
    const data = error.response?.data
    const message = data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: message || 'Erro ao copiar as permissões',
    })
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="copiar()">
        <q-item-label header class="text-h6">Copiar permissões</q-item-label>
        <q-separator inset />
        <q-card-section class="text-caption text-grey-7 q-pb-none">
          {{ sUsuario.detalheUsuarios?.usuario }} fica com os mesmos grupos, filiais e portadores do
          usuário escolhido. O que tem a mais sai.
        </q-card-section>
        <q-card-section class="col scroll">
          <MgSelectUsuario
            v-model="codusuarioorigem"
            label="Copiar de"
            autofocus
            :rules="[obrigatorio, outro]"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Copiar"
            color="primary"
            type="submit"
            :loading="salvando"
            :disable="salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
