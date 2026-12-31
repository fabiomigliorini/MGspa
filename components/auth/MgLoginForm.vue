<script setup>
import { nextTick, ref } from 'vue'
import MgInput from '../MgInput.vue'
import { useAuthStore, mensagemErroLogin } from './authStore'

// O login, o mesmo cartão na janela (MgLoginDialog) e na tela de login do app (MgLoginPage)
// (TASK-383). Sem conexão, diz que o que não exige login continua funcionando.
// O desenho é o da tela do servidor (api/resources/views/login.blade.php), que continua no
// MG LARA e no MG-SIS: mexeu num, mexe no outro. É a exceção ao "só classes do Quasar".
const emit = defineEmits(['entrou'])

const auth = useAuthStore()
const usuario = ref('')
const senha = ref('')
const senhaRef = ref(null)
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
    // senha recusada: o cursor vai para ela, selecionada (digitar substitui, o olho deixa
    // corrigir uma letra); sem conexão ela não tem culpa e fica como está
    if (e?.response && e.response.status < 500) {
      await nextTick()
      senhaRef.value?.focus()
      senhaRef.value?.select()
    }
  } finally {
    entrando.value = false
  }
}
</script>

<template>
  <div class="mg-login__card">
    <div class="mg-login__logo">
      <img src="/icons/splash-selo.svg" alt="MG Papelaria" />
    </div>

    <q-form @submit.prevent="entrar">
      <label class="mg-login__nome" for="login-usuario">Usuário</label>
      <MgInput
        v-model="usuario"
        for="login-usuario"
        placeholder="Digite seu usuário"
        autocomplete="username"
        autofocus
        spellcheck="false"
        :rules="[(val) => !!val?.trim() || 'Informe o usuário']"
        borderless
        :outlined="false"
        @update:model-value="erro = null"
      />

      <label class="mg-login__nome" for="login-senha">Senha</label>
      <MgInput
        ref="senhaRef"
        v-model="senha"
        for="login-senha"
        placeholder="Digite sua senha"
        autocomplete="current-password"
        :type="mostrarSenha ? 'text' : 'password'"
        :rules="[(val) => !!val || 'Informe a senha']"
        :error="erro ? true : null"
        :error-message="erro || undefined"
        borderless
        :outlined="false"
        @update:model-value="erro = null"
      >
        <template #append>
          <q-icon
            :name="mostrarSenha ? 'visibility_off' : 'visibility'"
            size="20px"
            class="cursor-pointer"
            @click="mostrarSenha = !mostrarSenha"
          />
        </template>
      </MgInput>

      <q-btn
        unelevated
        no-caps
        type="submit"
        label="ENTRAR"
        class="mg-login__entrar"
        :loading="entrando"
      />
    </q-form>
  </div>
</template>

<style>
/* o azul em movimento: na tela inteira, ou só no cartão quando é janela */
.mg-login-fundo {
  background: linear-gradient(-45deg, #1976d2, #1565c0, #0d47a1, #3490dc);
  background-size: 400% 400%;
  animation: mg-login-fundo 20s ease infinite;
}

@keyframes mg-login-fundo {
  0%,
  100% {
    background-position: 0% 50%;
  }
  50% {
    background-position: 100% 50%;
  }
}

.mg-login__card {
  width: 100%;
  max-width: 420px;
  padding: 48px 40px;
  background: rgba(255, 255, 255, 0.03);
  backdrop-filter: blur(24px);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 12px;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
}

/* na janela, o azul é do próprio cartão; o Selo cresce para fora dele */
.mg-login__card.mg-login__janela {
  /* o Quasar força 560px na janela */
  max-width: 420px;
  overflow: visible;
  background-image: linear-gradient(-45deg, #1976d2, #1565c0, #0d47a1, #3490dc);
  background-size: 400% 400%;
}

/* celular deitado: o cartão não cabe na altura, então rola */
@media (max-height: 640px) {
  .mg-login__card.mg-login__janela {
    overflow: auto;
  }
}

.mg-login__logo {
  display: flex;
  justify-content: center;
  margin-bottom: 40px;
}

/* acima dos campos quando cresce com o mouse em cima */
.mg-login__logo img {
  position: relative;
  z-index: 1;
  width: 140px;
  border-radius: 8px;
  box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3);
  transition: transform 0.5s cubic-bezier(0.4, 0, 0.2, 1);
}

.mg-login__logo img:hover {
  transform: scale(1.8) rotate(-10deg);
}

.mg-login__nome {
  display: block;
  margin-bottom: 8px;
  color: #e2e8f0;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.5px;
  text-transform: uppercase;
}

.mg-login__card .q-field {
  display: flex;
  margin-bottom: 12px;
}

.mg-login__card .q-field__control {
  height: 59px;
  padding: 0 20px;
  background: #fff;
  border: 1px solid #fff;
  border-radius: 8px;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

/* o Quasar herda os 59px da caixa com a borda; aqui é só o miolo, senão cobre a borda de baixo */
.mg-login__card .q-field__control-container {
  height: 100%;
}

.mg-login__card .q-field--focused .q-field__control {
  border-color: #ffed00;
  box-shadow: 0 0 0 4px rgba(255, 237, 0, 0.15);
  transform: translateY(-2px);
}

.mg-login__card .q-field__native {
  color: #1d1d1d;
  font-size: 16px;
}

.mg-login__card .q-field__native::placeholder {
  color: #64748b;
  opacity: 1;
}

.mg-login__card .q-field--error .q-field__control {
  border-color: var(--q-negative);
}

/* vermelho não se lê em cima do azul: o aviso é branco, e o vermelho fica na borda e no ícone */
.mg-login__card .q-field__bottom {
  color: #fff;
  font-size: 14px;
  font-weight: 500;
}

/* o usuário e a senha que o navegador preenche: branco por cima do azulado dele */
.mg-login__card .q-field__native:-webkit-autofill {
  box-shadow: 0 0 0 100px #fff inset;
  -webkit-text-fill-color: #1d1d1d;
}

.mg-login__entrar {
  width: 100%;
  height: 65px;
  margin-top: 16px;
  color: #1565c0;
  background: #ffed00;
  border-radius: 8px;
  box-shadow: 0 10px 25px -5px rgba(255, 237, 0, 0.4);
  font-size: 18px;
  font-weight: 900;
  letter-spacing: 1px;
  transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}

.mg-login__entrar:hover {
  transform: scale(1.05);
}

.mg-login__entrar:active {
  transform: scale(0.98);
}
</style>
