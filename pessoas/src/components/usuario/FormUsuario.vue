<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRouter, useRoute } from 'vue-router'
import { usuarioStore } from 'src/stores/usuario'
import SelectFilial from '@components/MgSelectFilial.vue'
import SelectPessoaUsuario from 'components/Usuarios/SelectPessoaUsuario.vue'

const $q = useQuasar()
const router = useRouter()
const route = useRoute()
const sUsuario = usuarioStore()

// Refs
const model = ref({
  codusuario: null,
  usuario: null,
  codfilial: null,
  codpessoa: null,
  senha: null,
  senha_confirmacao: null,
})
const isPwd = ref(true)

// Computed
const isNovo = computed(() => !route.params.codusuario)
const titulo = computed(() =>
  isNovo.value ? 'Novo Usuário' : sUsuario.detalheUsuarios?.usuario || '',
)

// Functions
const usuarioValido = (val) => {
  if (String(val).length < 4) {
    return 'No mínimo 4 caracteres!'
  }
  const usernameRegex = /^[a-z0-9_.]+$/
  if (!usernameRegex.test(val)) {
    return 'Somente Letras, Números, traços e pontos são aceitos!'
  }
  return true
}

const senhaValida = (val) => {
  if (String(val).length < 6) {
    return 'Mínimo 6 letras ou números!'
  }
  return true
}

const confirmacaoValida = (val) => {
  if (model.value.senha !== val) {
    return 'Senhas não batem!'
  }
  return true
}

const criar = () => {
  $q.dialog({
    title: 'Criar usuário',
    message: 'Tem certeza que deseja criar esse usuário?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Criar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      const ret = await sUsuario.postUsuario(model.value)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Usuário Criado!',
      })
      // os grupos e os portadores se dão no detalhe do usuário (TASK-99)
      router.push('/usuarios/' + ret.data.data.codusuario)
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response?.data?.message || 'Erro ao criar usuário',
      })
    }
  })
}

const alterar = () => {
  $q.dialog({
    title: 'Alterar usuário',
    message: 'Tem certeza que deseja alterar esse usuário?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Alterar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await sUsuario.putUsuario(model.value)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Usuário alterado!',
      })
      router.push(`/usuarios/${sUsuario.detalheUsuarios.codusuario}`)
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response?.data?.message || 'Erro ao alterar usuário',
      })
    }
  })
}

const submit = () => {
  if (isNovo.value) {
    criar()
  } else {
    alterar()
  }
}

// Lifecycle
// o usuário chega depois da tela (a página carrega sem esperar): preenche quando ele chegar
watch(
  () => sUsuario.detalheUsuarios?.codusuario,
  () => {
    if (isNovo.value || !sUsuario.detalheUsuarios?.codusuario) return
    model.value.codusuario = sUsuario.detalheUsuarios.codusuario
    model.value.usuario = sUsuario.detalheUsuarios.usuario
    model.value.codfilial = sUsuario.detalheUsuarios.codfilial
    model.value.codpessoa = sUsuario.detalheUsuarios.codpessoa
  },
  { immediate: true },
)
</script>

<template>
  <q-form @submit.prevent="submit()">
    <q-card bordered flat>
      <q-card-section class="text-grey-9 text-overline q-pb-none">
        <div class="text-h6">{{ titulo }}</div>
        <q-badge v-if="sUsuario.detalheUsuarios?.inativo" color="red"> Inativo </q-badge>
      </q-card-section>

      <q-card-section class="q-pt-sm">
        <div class="row q-col-gutter-md">
          <div class="col-md-6 col-12">
            <MgInput
              outlined
              v-model="model.usuario"
              maxlength="20"
              :rules="[usuarioValido]"
              label="Usuário"
            >
              <template #prepend>
                <q-icon name="person" />
              </template>
            </MgInput>
          </div>

          <div class="col-md-6 col-12">
            <select-filial outlined label="Filial" v-model="model.codfilial" clearable />
          </div>

          <div class="col-md-6 col-12">
            <select-pessoa-usuario
              outlined
              label="Pessoa"
              :modelcod-pessoa="model.codpessoa"
              v-model="model.codpessoa"
              :rules="[
                (val) => (val !== null && val !== '' && val !== undefined) || 'Pessoa Obrigatória',
              ]"
            >
              <template #prepend>
                <q-icon name="badge" />
              </template>
            </select-pessoa-usuario>
          </div>
        </div>
      </q-card-section>

      <q-separator inset class="q-mt-md" v-if="isNovo" />

      <q-card-section v-if="isNovo">
        <div class="text-overline text-grey-9 q-mb-md">SENHA</div>
        <div class="row q-col-gutter-md">
          <div class="col-md-6 col-12">
            <MgInput
              outlined
              v-model="model.senha"
              label="Senha"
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
          </div>
          <div class="col-md-6 col-12">
            <MgInput
              outlined
              v-model="model.senha_confirmacao"
              label="Confirmar senha"
              :type="isPwd ? 'password' : 'text'"
              :rules="[confirmacaoValida]"
            >
              <template #prepend>
                <q-icon name="lock_open" />
              </template>
            </MgInput>
          </div>
        </div>
      </q-card-section>
    </q-card>

    <q-page-sticky position="bottom-right" :offset="[18, 18]">
      <q-btn fab icon="save" color="primary" type="submit">
        <q-tooltip>Salvar</q-tooltip>
      </q-btn>
    </q-page-sticky>
  </q-form>
</template>
