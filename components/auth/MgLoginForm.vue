<script setup>
import { ref } from 'vue'
import MgInput from '../MgInput.vue'
import { useAuthStore, mensagemErroLogin } from './authStore'

// O formulário de login, o mesmo na janela (MgLoginDialog) e na tela de login do app
// (MgLoginPage) (TASK-383). Sem conexão, diz que o que não exige login continua funcionando.
defineProps({
  // a janela tem o Cancelar; a tela de login não
  cancelar: { type: Boolean, default: false },
})
const emit = defineEmits(['entrou', 'cancelar'])

const auth = useAuthStore()
const usuario = ref('')
const senha = ref('')
const mostrarSenha = ref(false)
const entrando = ref(false)
const erro = ref(null)

async function entrar() {
  if (entrando.value) return
  entrando.value = true
  erro.value = null
  try {
    await auth.login(usuario.value.trim(), senha.value)
    senha.value = ''
    emit('entrou')
  } catch (e) {
    erro.value = mensagemErroLogin(e)
  } finally {
    entrando.value = false
  }
}
</script>

<template>
  <q-form @submit.prevent="entrar">
    <q-card-section class="q-gutter-md">
      <MgInput
        v-model="usuario"
        label="Usuário"
        autofocus
        autocomplete="username"
        :rules="[(val) => !!val?.trim() || 'Informe o usuário']"
      />
      <MgInput
        v-model="senha"
        label="Senha"
        :type="mostrarSenha ? 'text' : 'password'"
        autocomplete="current-password"
        :rules="[(val) => !!val || 'Informe a senha']"
      >
        <template #append>
          <q-icon
            :name="mostrarSenha ? 'visibility_off' : 'visibility'"
            class="cursor-pointer"
            @click="mostrarSenha = !mostrarSenha"
          />
        </template>
      </MgInput>
      <div v-if="erro" class="text-negative">{{ erro }}</div>
    </q-card-section>

    <q-card-actions align="right">
      <q-btn
        v-if="cancelar"
        flat
        label="Cancelar"
        color="grey-8"
        tabindex="-1"
        @click="emit('cancelar')"
      />
      <q-btn flat label="Entrar" type="submit" color="primary" :loading="entrando" />
    </q-card-actions>
  </q-form>
</template>
