<script setup>
import { watch } from 'vue'
import { usuarioStore } from 'src/stores/usuario'
import { useAuthStore } from '@components/auth/authStore'
import CabecalhoUsuario from 'components/usuario/CabecalhoUsuario.vue'
import ResumoUsuario from 'components/usuario/ResumoUsuario.vue'
import CardGruposUsuario from 'components/usuario/CardGruposUsuario.vue'
import CardPortadoresUsuario from 'components/usuario/CardPortadoresUsuario.vue'
import AvisoDesligamento from 'components/usuario/AvisoDesligamento.vue'

// O detalhe do usuário (TASK-99): o mesmo no /usuarios/{id}, que é do RH, e no Meu perfil, onde o
// usuário vê o seu. Os botões de alterar dependem do grupo de quem está logado.

const props = defineProps({
  codusuario: { type: Number, required: true },
})

const sUsuario = usuarioStore()
const user = useAuthStore()

watch(
  () => props.codusuario,
  (cod) => {
    sUsuario.detalheUsuarios = []
    sUsuario.resumo = null
    sUsuario.getUsuario(cod)
    sUsuario.getResumo(cod)
  },
  { immediate: true },
)
</script>

<template>
  <div class="q-pa-md" style="max-width: 1086px; margin: auto">
    <CabecalhoUsuario />

    <!-- Desligado ou inativo com usuário ativo: só avisa o RH (TASK-99) -->
    <AvisoDesligamento
      v-if="
        user.temPermissao('Recursos Humanos') &&
        sUsuario.detalheUsuarios.desligamento &&
        !sUsuario.detalheUsuarios.inativo
      "
      :desligamento="sUsuario.detalheUsuarios.desligamento"
      class="q-mb-md"
    />

    <ResumoUsuario />

    <!-- cada um é uma grade de cards (q-col-gutter-md); a margem entre os dois vai na div -->
    <div class="q-mb-md">
      <CardGruposUsuario />
    </div>
    <CardPortadoresUsuario
      v-if="sUsuario.detalheUsuarios.codusuario"
      :codusuario="sUsuario.detalheUsuarios.codusuario"
    />
  </div>
</template>
