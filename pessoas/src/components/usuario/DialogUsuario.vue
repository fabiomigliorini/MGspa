<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRouter } from 'vue-router'
import MgInput from '@components/MgInput.vue'
import MgSelectPessoa from '@components/MgSelectPessoa.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import { usuarioStore } from 'src/stores/usuario'

// Criar e editar usuário numa janela só (TASK-99): o lápis do detalhe e o + da lista. Os grupos
// e os portadores se dão nos cards do detalhe; a senha, só ao criar (depois, a chave do detalhe).

const props = defineProps({
  // o usuário do detalhe; sem ele, novo
  codusuario: { type: Number, default: null },
})
const dialog = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const router = useRouter()
const sUsuario = usuarioStore()

const model = ref({})
const usuarioOriginal = ref(null)
const verSenha = ref(false)
const salvando = ref(false)

watch(dialog, (aberto) => {
  if (!aberto) return
  const u = props.codusuario ? sUsuario.detalheUsuarios : {}
  model.value = {
    codusuario: u.codusuario ?? null,
    usuario: u.usuario ?? null,
    codpessoa: u.codpessoa ?? null,
    codfilial: u.codfilial ?? null,
    senha: null,
    senha_confirmacao: null,
  }
  usuarioOriginal.value = model.value.usuario
  verSenha.value = false
})

const usuarioValido = (v) => {
  // o nome que já existia (edi, eva) continua valendo; nome novo segue a regra
  if (props.codusuario && v === usuarioOriginal.value) return true
  if (String(v ?? '').length < 4) return 'No mínimo 4 caracteres!'
  if (!/^[a-z0-9_.]+$/.test(v)) return 'Somente letras minúsculas, números, ponto e sublinhado!'
  return true
}
const pessoaObrigatoria = (v) => !!v || 'Escolha a pessoa'
const senhaValida = (v) => String(v ?? '').length >= 6 || 'No mínimo 6 letras ou números!'
const confirmacaoValida = (v) => v === model.value.senha || 'As senhas não conferem!'

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    if (props.codusuario) {
      const ret = await sUsuario.putUsuario(model.value)
      sUsuario.detalheUsuarios = ret.data.data
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Usuário alterado!',
      })
      dialog.value = false
    } else {
      const ret = await sUsuario.postUsuario(model.value)
      $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Usuário criado!' })
      dialog.value = false
      router.push('/usuarios/' + ret.data.data.codusuario)
    }
  } catch (error) {
    const data = error.response?.data
    const message = data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: message || 'Erro ao salvar o usuário',
    })
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          <template v-if="codusuario">Editar usuário</template>
          <template v-else>Novo usuário</template>
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="model.usuario"
                label="Usuário"
                maxlength="20"
                autofocus
                :rules="[usuarioValido]"
                hide-bottom-space
              />
            </div>
            <div class="col-12">
              <MgSelectPessoa
                v-model="model.codpessoa"
                label="Pessoa"
                :rules="[pessoaObrigatoria]"
                hide-bottom-space
              />
            </div>
            <div class="col-12">
              <MgSelectFilial v-model="model.codfilial" label="Filial" clearable />
            </div>
            <template v-if="!codusuario">
              <div class="col-12">
                <MgInput
                  v-model="model.senha"
                  label="Senha"
                  :type="verSenha ? 'text' : 'password'"
                  :rules="[senhaValida]"
                  hide-bottom-space
                >
                  <template #append>
                    <q-icon
                      :name="verSenha ? 'visibility' : 'visibility_off'"
                      class="cursor-pointer"
                      @click="verSenha = !verSenha"
                    />
                  </template>
                </MgInput>
              </div>
              <div class="col-12">
                <MgInput
                  v-model="model.senha_confirmacao"
                  label="Confirmar senha"
                  :type="verSenha ? 'text' : 'password'"
                  :rules="[confirmacaoValida]"
                  hide-bottom-space
                />
              </div>
            </template>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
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
