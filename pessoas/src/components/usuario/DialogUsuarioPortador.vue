<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import { usuarioStore } from 'src/stores/usuario'

// A janela do portador no detalhe do usuário (TASK-99): o papel do usuário no portador. Altera
// o gestor do portador ou o Administrador, como no detalhe do portador no Contas; por isso o
// select só traz os portadores em que quem está logado é gestor.

const props = defineProps({
  codusuario: { type: Number, required: true },
  // a linha do lápis; sem ela, o + (escolhe o portador)
  portador: { type: Object, default: null },
})
const emit = defineEmits(['salvou'])
const dialog = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sUsuario = usuarioStore()

const PAPEIS = [
  { label: 'Depositante', value: 'D' },
  { label: 'Operador', value: 'O' },
  { label: 'Gestor', value: 'G' },
]

const codportador = ref(null)
const papel = ref(null)
const salvando = ref(false)

const obrigatorio = (v) => !!v || 'Escolha o portador'
const escolhido = (v) => !!v || 'Escolha o papel'

const notificaErro = (error, fallback) => {
  const data = error.response?.data
  const message = data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message
  $q.notify({ color: 'red-5', textColor: 'white', icon: 'error', message: message || fallback })
}

watch(dialog, (aberto) => {
  if (!aberto) return
  codportador.value = props.portador?.codportador ?? null
  papel.value = props.portador?.papel ?? null
})

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    const lista = await sUsuario.portadorPapel(props.codusuario, codportador.value, papel.value)
    $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Papel salvo!' })
    dialog.value = false
    emit('salvou', lista)
  } catch (error) {
    notificaErro(error, 'Erro ao salvar o papel')
  } finally {
    salvando.value = false
  }
}

const tirar = () => {
  $q.dialog({
    title: 'Tirar do portador',
    message: `Tirar o usuário de ${props.portador.portador}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Tirar', color: 'red-5', flat: true },
  }).onOk(async () => {
    salvando.value = true
    try {
      const lista = await sUsuario.portadorTirar(props.codusuario, props.portador.codportador)
      $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Tirado!' })
      dialog.value = false
      emit('salvou', lista)
    } catch (error) {
      notificaErro(error, 'Erro ao tirar do portador')
    } finally {
      salvando.value = false
    }
  })
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ portador ? 'Alterar papel' : 'Acrescentar portador' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section>
          <MgSelectPortador
            v-model="codportador"
            papel="G"
            :inativos="!!portador"
            :readonly="!!portador"
            :autofocus="!portador"
            :rules="[obrigatorio]"
          />
          <q-field :model-value="papel" borderless :rules="[escolhido]">
            <template #control>
              <q-option-group v-model="papel" :options="PAPEIS" />
            </template>
          </q-field>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn
            v-if="portador"
            flat
            label="Tirar"
            color="red-5"
            :disable="salvando"
            @click="tirar()"
          />
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" :loading="salvando" :disable="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
