<script setup>
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgInput from '@components/MgInput.vue'
import { usuarioStore } from 'stores/usuario'

// Gera o usuário da pessoa física pela tela da pessoa (TASK-99): o RH cadastra a pessoa e já gera
// o login dela, escolhendo uma das três senhas sorteadas. Nasce sem grupo; as permissões que
// faltarem se ajustam depois no cadastro do usuário.

const props = defineProps({
  codpessoa: { type: Number, required: true },
})
const emit = defineEmits(['gerado'])
const dialog = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sUsuario = usuarioStore()

const usuario = ref(null)
const senha = ref(null)
const senhas = ref([])
const sorteando = ref(false)
const salvando = ref(false)

const opcoesSenha = computed(() => senhas.value.map((s) => ({ label: s, value: s })))

// as mesmas regras do cadastro do usuário (components/usuario/DialogUsuario.vue)
const usuarioValido = (v) => {
  if (String(v ?? '').length < 4) return 'No mínimo 4 caracteres!'
  if (!/^[a-z0-9_.]+$/.test(v)) return 'Somente letras minúsculas, números, ponto e sublinhado!'
  return true
}
const escolhida = (v) => !!v || 'Escolha uma das senhas'

const notificaErro = (error, fallback) => {
  const data = error.response?.data
  const message = data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message
  $q.notify({ color: 'red-5', textColor: 'white', icon: 'error', message: message || fallback })
}

const sortear = async (comUsuario) => {
  sorteando.value = true
  try {
    const ret = await sUsuario.sugestaoDaPessoa(props.codpessoa)
    if (comUsuario) usuario.value = ret.usuario
    senhas.value = ret.senhas
    senha.value = null
  } catch (error) {
    notificaErro(error, 'Erro ao sugerir o usuário')
    dialog.value = false
  } finally {
    sorteando.value = false
  }
}

watch(dialog, (aberto) => {
  if (!aberto) return
  usuario.value = null
  senha.value = null
  senhas.value = []
  sortear(true)
})

const gerar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    const ret = await sUsuario.gerarDaPessoa(props.codpessoa, {
      usuario: usuario.value,
      senha: senha.value,
    })
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      timeout: 10000,
      message: `Usuário ${ret.usuario} gerado com a senha ${senha.value}`,
    })
    dialog.value = false
    emit('gerado', ret)
  } catch (error) {
    notificaErro(error, 'Erro ao gerar o usuário')
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="gerar()">
        <q-item-label header class="text-h6">Gerar usuário</q-item-label>
        <q-separator inset />
        <q-card-section>
          <MgInput
            v-model="usuario"
            label="Usuário"
            maxlength="20"
            autofocus
            :rules="[usuarioValido]"
          />
          <div class="row items-center">
            <div class="text-caption text-grey-7">Senha</div>
            <q-space />
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="refresh"
              :loading="sorteando"
              @click="sortear(false)"
            >
              <q-tooltip>Sortear outras</q-tooltip>
            </q-btn>
          </div>
          <q-field :model-value="senha" borderless :rules="[escolhida]">
            <template #control>
              <q-option-group v-model="senha" :options="opcoesSenha" />
            </template>
          </q-field>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Gerar" type="submit" :loading="salvando" :disable="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
