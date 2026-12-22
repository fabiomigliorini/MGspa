<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgSelectPortador from '@components/MgSelectPortador.vue'
import { usuarioStore } from 'src/stores/usuario'

// A janela do portador no detalhe do usuário (TASK-99): o papel do usuário no portador. Altera
// o gestor do portador ou o Administrador, como no detalhe do portador no Contas; por isso o
// select só traz os portadores em que quem está logado é gestor. No +, escolher um portador que o
// usuário já tem mostra o papel de hoje, para trocar ou tirar.

const props = defineProps({
  codusuario: { type: Number, required: true },
  // a linha da etiqueta; sem ela, o + (escolhe o portador)
  portador: { type: Object, default: null },
  // os portadores que o usuário já tem (a lista do card)
  atuais: { type: Array, default: () => [] },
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

const form = ref(null)
const codportador = ref(null)
const papel = ref(null)
const salvando = ref(false)

// o papel de hoje no portador escolhido, se o usuário já está nele
const atual = computed(
  () => props.portador ?? props.atuais.find((l) => l.codportador === codportador.value) ?? null,
)

const obrigatorio = (v) => !!v || 'Escolha o portador'
const escolhido = (v) => !!v || 'Escolha o papel'

const notificaErro = (error, fallback) => {
  const data = error.response?.data
  const message = data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message
  $q.notify({ color: 'red-5', textColor: 'white', icon: 'error', message: message || fallback })
}

watch(dialog, async (aberto) => {
  if (!aberto) return
  codportador.value = props.portador?.codportador ?? null
  papel.value = props.portador?.papel ?? null
  // sem o aviso vermelho antes de tentar salvar
  await nextTick()
  form.value?.resetValidation()
})

// no +, o portador escolhido traz o papel que o usuário tem nele hoje (ou nenhum)
watch(codportador, () => {
  if (props.portador) return
  papel.value = atual.value?.papel ?? null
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
    message: `Tirar o usuário de ${atual.value.portador}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Tirar', color: 'red-5', flat: true },
  }).onOk(async () => {
    salvando.value = true
    try {
      const lista = await sUsuario.portadorTirar(props.codusuario, atual.value.codportador)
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
      <q-form ref="form" @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ atual ? 'Alterar papel' : 'Acrescentar portador' }}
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
            :hint="atual && !portador ? `Hoje é ${atual.papeldescricao} neste portador` : undefined"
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
            v-if="atual"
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
