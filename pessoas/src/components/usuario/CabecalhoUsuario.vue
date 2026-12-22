<script setup>
import MgInput from '@components/MgInput.vue'
import { tempoRelativo } from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgAvatarPessoa from '@components/midia/MgAvatarPessoa.vue'
import MgDialogUsuario from '@components/MgDialogUsuario.vue'
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { useRouter } from 'vue-router'
import { usuarioStore } from 'src/stores/usuario'
import { useAuthStore } from 'src/stores'
import DialogUsuario from 'components/usuario/DialogUsuario.vue'
import DialogMinhaSenha from 'components/usuario/DialogMinhaSenha.vue'

const $q = useQuasar()
const router = useRouter()
const sUsuario = usuarioStore()
const user = useAuthStore()

// o RH troca a senha de qualquer usuário, menos a de um Administrador (TASK-99)
const podeTrocarSenha = computed(() => {
  if (user.temPermissao('Administrador')) return true
  if (!user.temPermissao('Recursos Humanos')) return false
  return !(sUsuario.detalheUsuarios?.permissoes || []).some(
    (g) => g.grupousuario === 'Administrador',
  )
})

// o próprio usuário (Meu perfil ou o seu detalhe) troca a senha com a senha antiga
const proprio = computed(
  () =>
    !!sUsuario.detalheUsuarios?.codusuario &&
    sUsuario.detalheUsuarios.codusuario === user.usuario?.codusuario,
)
const dialogMinhaSenha = ref(false)

// clicar na foto abre a janela do usuário, com a foto grande
const dialogFoto = ref(false)

const dialogEditar = ref(false)
const dialogSenha = ref(false)
const isPwd = ref(true)
const modelSenha = ref({ senha: '', senha_confirmacao: '' })

const senhaValida = (val) => (String(val).length >= 6 ? true : 'Mínimo 6 caracteres')

const confirmacaoValida = (val) => (val === modelSenha.value.senha ? true : 'Senhas não conferem!')

const abrirAlterarSenha = () => {
  modelSenha.value = { senha: '', senha_confirmacao: '' }
  isPwd.value = true
  dialogSenha.value = true
}

const trocarSenha = () => {
  if (proprio.value) {
    dialogMinhaSenha.value = true
    return
  }
  abrirAlterarSenha()
}

const salvarSenha = async () => {
  try {
    await sUsuario.alterarSenhaUsuario(sUsuario.detalheUsuarios.codusuario, {
      senha: modelSenha.value.senha,
      senha_confirmacao: modelSenha.value.senha_confirmacao,
    })
    $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: 'Senha alterada!' })
    dialogSenha.value = false
  } catch (error) {
    const errors = error.response?.data?.errors
    const mensagem = errors?.senha?.[0] || error.response?.data?.message || 'Erro ao alterar senha'
    $q.notify({ color: 'red-5', textColor: 'white', icon: 'error', message: mensagem })
  }
}

const excluir = (codusuario) => {
  $q.dialog({
    title: 'Excluir usuário',
    message: 'Tem certeza que deseja excluir esse usuário?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      const ret = await sUsuario.excluirUsuario(codusuario)
      if (ret.data.result) {
        $q.notify({
          color: 'green-5',
          textColor: 'white',
          icon: 'done',
          message: 'Removido',
        })
        router.push('/usuarios')
      }
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'warning',
        message: error.response?.data?.message || 'Erro ao excluir',
      })
    }
  })
}

const inativar = async (codusuario) => {
  try {
    const ret = await sUsuario.inativar(codusuario)
    if (ret.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Inativado!',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'negative',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data || 'Erro ao inativar',
    })
  }
}

const ativar = async (codusuario) => {
  try {
    const ret = await sUsuario.ativar(codusuario)
    if (ret.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Ativado!',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'negative',
      textColor: 'white',
      icon: 'error',
      message: error.response?.data || 'Erro ao ativar',
    })
  }
}
</script>

<template>
  <!-- Cabeçalho do detalhe do usuário (doc-9): identificação à esquerda, ações à direita -->
  <div v-if="sUsuario.detalheUsuarios?.codusuario" class="row items-center q-mb-md">
    <div class="col-12 col-sm row items-center no-wrap">
      <!-- a foto da pessoa, do tamanho da tela da pessoa; sem pessoa, a inicial do usuário -->
      <MgAvatarPessoa
        v-if="sUsuario.detalheUsuarios.codpessoa"
        :codpessoa="sUsuario.detalheUsuarios.codpessoa"
        :size="$q.screen.lt.sm ? '72px' : '96px'"
        class="cursor-pointer"
        @click="dialogFoto = true"
      />
      <q-avatar
        v-else
        color="grey-8"
        text-color="white"
        :size="$q.screen.lt.sm ? '72px' : '96px'"
        class="cursor-pointer"
        @click="dialogFoto = true"
      >
        {{ sUsuario.detalheUsuarios.usuario?.slice(0, 1)?.toUpperCase() }}
      </q-avatar>
      <div class="col q-ml-md overflow-hidden">
        <div class="text-h5 ellipsis">{{ sUsuario.detalheUsuarios.usuario }}</div>
        <div class="text-caption text-grey-7 ellipsis">
          <q-badge v-if="sUsuario.detalheUsuarios.inativo" color="orange-7" label="Inativo" />
          <q-badge v-else color="positive" label="Ativo" />
          <template v-if="sUsuario.detalheUsuarios.inativo">
            · inativo {{ tempoRelativo(sUsuario.detalheUsuarios.inativo) }}
          </template>
          <template v-if="sUsuario.detalheUsuarios.codpessoa">
            ·
            <router-link
              :to="'/pessoa/' + sUsuario.detalheUsuarios.codpessoa"
              class="text-primary"
              style="text-decoration: none"
            >
              {{ sUsuario.detalheUsuarios.Pessoa?.pessoa }}
            </router-link>
          </template>
          <template v-if="sUsuario.detalheUsuarios.filial">
            · {{ sUsuario.detalheUsuarios.filial }}
          </template>
        </div>
      </div>
    </div>

    <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
      <MgInfoCriacao :registro="sUsuario.detalheUsuarios" />

      <q-btn
        v-if="user.temPermissao('Recursos Humanos')"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="edit"
        @click="dialogEditar = true"
      >
        <q-tooltip>Editar</q-tooltip>
      </q-btn>

      <q-btn
        v-if="proprio || podeTrocarSenha"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="vpn_key"
        @click="trocarSenha"
      >
        <q-tooltip>Alterar senha</q-tooltip>
      </q-btn>

      <q-btn
        v-if="user.temPermissao('Recursos Humanos') && !sUsuario.detalheUsuarios.inativo"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="pause"
        @click="inativar(sUsuario.detalheUsuarios.codusuario)"
      >
        <q-tooltip>Inativar</q-tooltip>
      </q-btn>

      <q-btn
        v-if="user.temPermissao('Recursos Humanos') && sUsuario.detalheUsuarios.inativo"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="play_arrow"
        @click="ativar(sUsuario.detalheUsuarios.codusuario)"
      >
        <q-tooltip>Ativar</q-tooltip>
      </q-btn>

      <q-btn
        v-if="user.temPermissao('Administrador')"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="delete"
        @click="excluir(sUsuario.detalheUsuarios.codusuario)"
      >
        <q-tooltip>Excluir</q-tooltip>
      </q-btn>
    </div>
  </div>

  <DialogMinhaSenha v-model="dialogMinhaSenha" />

  <MgDialogUsuario
    v-if="sUsuario.detalheUsuarios?.codusuario"
    v-model="dialogFoto"
    :codusuario="sUsuario.detalheUsuarios.codusuario"
  />

  <DialogUsuario
    v-if="sUsuario.detalheUsuarios?.codusuario"
    v-model="dialogEditar"
    :codusuario="sUsuario.detalheUsuarios.codusuario"
  />

  <!-- Dialog Alterar Senha (admin) -->
  <q-dialog v-model="dialogSenha">
    <q-card bordered flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvarSenha">
        <q-item-label header class="text-h6">Alterar Senha</q-item-label>

        <q-separator inset />

        <q-card-section class="q-gutter-md">
          <MgInput
            outlined
            autofocus
            v-model="modelSenha.senha"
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
            outlined
            v-model="modelSenha.senha_confirmacao"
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
          <q-btn flat label="Salvar" color="primary" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
