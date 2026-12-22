<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgInput from '@components/MgInput.vue'
import { usuarioStore } from 'src/stores/usuario'

// O usuário troca a própria senha, com a senha antiga (Meu perfil e o próprio detalhe, TASK-99).
// A senha de outro usuário, o RH troca sem a antiga, pela janela do CabecalhoUsuario.

const model = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sUsuario = usuarioStore()

const isPwd = ref(true)
const senha = ref({ senha_antiga: '', senha: '', senha_confirmacao: '' })
const salvando = ref(false)

const obrigatoria = (val) => !!val || 'Digite a senha antiga'
const senhaValida = (val) => (String(val).length >= 6 ? true : 'Mínimo 6 caracteres')
const confirmacaoValida = (val) => (val === senha.value.senha ? true : 'Senhas não conferem!')

watch(model, (aberta) => {
  if (aberta) {
    senha.value = { senha_antiga: '', senha: '', senha_confirmacao: '' }
    isPwd.value = true
  }
})

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    await sUsuario.alterarMinhaSenha(senha.value)
    $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Senha alterada!' })
    model.value = false
  } catch (error) {
    const errors = error.response?.data?.errors
    const mensagem =
      errors?.senha_antiga?.[0] ||
      errors?.senha?.[0] ||
      error.response?.data?.message ||
      'Erro ao alterar a senha'
    $q.notify({ color: 'red-5', textColor: 'white', icon: 'error', message: mensagem })
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="model">
    <q-card bordered flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">Alterar minha senha</q-item-label>

        <q-separator inset />

        <q-card-section class="q-gutter-md">
          <MgInput
            autofocus
            v-model="senha.senha_antiga"
            label="Senha antiga"
            :type="isPwd ? 'password' : 'text'"
            :rules="[obrigatoria]"
          >
            <template #prepend>
              <q-icon name="lock" />
            </template>
            <template #append>
              <q-icon
                :name="isPwd ? 'visibility_off' : 'visibility'"
                class="cursor-pointer"
                @click="isPwd = !isPwd"
              />
            </template>
          </MgInput>

          <MgInput
            v-model="senha.senha"
            label="Nova senha"
            :type="isPwd ? 'password' : 'text'"
            :rules="[senhaValida]"
          >
            <template #prepend>
              <q-icon name="lock_open" />
            </template>
            <template #append>
              <q-icon
                :name="isPwd ? 'visibility_off' : 'visibility'"
                class="cursor-pointer"
                @click="isPwd = !isPwd"
              />
            </template>
          </MgInput>

          <MgInput
            v-model="senha.senha_confirmacao"
            label="Confirmar nova senha"
            :type="isPwd ? 'password' : 'text'"
            :rules="[confirmacaoValida]"
          >
            <template #prepend>
              <q-icon name="lock_open" />
            </template>
            <template #append>
              <q-icon
                :name="isPwd ? 'visibility_off' : 'visibility'"
                class="cursor-pointer"
                @click="isPwd = !isPwd"
              />
            </template>
          </MgInput>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" color="primary" type="submit" :loading="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
