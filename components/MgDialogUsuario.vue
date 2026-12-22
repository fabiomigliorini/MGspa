<script setup>
import { ref, watch } from 'vue'
import { api } from 'src/services/api'
import { formataData, tempoRelativo } from '@components/formatters'
import MgAvatarPessoa from '@components/midia/MgAvatarPessoa.vue'

// A janela do usuário (TASK-99): a foto grande da pessoa, o usuário, desde quando, os grupos e os
// links para o cadastro da pessoa e o do usuário. Vida própria: recebe o codusuario e busca
// sozinha (GET v1/usuario/{id}/autor) a cada vez que abre. Abre ao clicar na foto do usuário: no
// detalhe do usuário e no criado/alterado por do MgInfoCriacao.
//
// O cadastro da pessoa e o do usuário moram no app Pessoas: lá dentro o link é de rota, nos outros
// apps vai pelo PESSOAS_URL. O do usuário só aparece para quem o abre (RH e Administrador).

const model = defineModel({ type: Boolean, default: false })

const props = defineProps({
  codusuario: { type: [Number, String], default: null },
})

const NO_PESSOAS = (process.env.APP_NAME || '').toLowerCase() === 'pessoas'
const PESSOAS_URL = process.env.PESSOAS_URL || ''

const link = (caminho) => (NO_PESSOAS ? { to: caminho } : { href: PESSOAS_URL + caminho })

const usuario = ref(null)
const carregando = ref(false)

const carregar = async () => {
  if (!props.codusuario) return
  // outro usuário: não mostra o anterior enquanto busca
  if (Number(usuario.value?.codusuario) !== Number(props.codusuario)) usuario.value = null
  carregando.value = true
  try {
    const ret = await api.get(`v1/usuario/${props.codusuario}/autor`)
    usuario.value = ret.data
  } catch {
    usuario.value = null
  } finally {
    carregando.value = false
  }
}

watch(model, (aberta) => {
  if (aberta) carregar()
})
</script>

<template>
  <q-dialog v-model="model">
    <q-card bordered flat style="width: 400px; max-width: 90vw">
      <q-inner-loading :showing="carregando" />

      <template v-if="usuario">
        <q-card-section class="column items-center q-pb-none">
          <MgAvatarPessoa v-if="usuario.codpessoa" :codpessoa="usuario.codpessoa" size="240px" />
          <q-avatar v-else size="240px" color="grey-4" text-color="grey-8">
            {{ usuario.usuario?.slice(0, 1)?.toUpperCase() }}
          </q-avatar>
          <div class="text-h5 q-mt-md">{{ usuario.usuario }}</div>
          <div v-if="usuario.inativo" class="q-mt-xs">
            <q-badge color="orange-7" label="Inativo" />
          </div>
        </q-card-section>

        <q-list>
          <!-- PESSOA -->
          <q-item
            v-if="usuario.codpessoa"
            v-bind="link('/pessoa/' + usuario.codpessoa)"
            v-close-popup
          >
            <q-item-section avatar>
              <q-icon name="badge" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label class="ellipsis">{{ usuario.pessoa }}</q-item-label>
              <q-item-label caption>Pessoa</q-item-label>
            </q-item-section>
          </q-item>

          <!-- DESDE -->
          <q-item v-if="usuario.criacao">
            <q-item-section avatar>
              <q-icon name="event" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>
                {{ formataData(usuario.criacao) }} · {{ tempoRelativo(usuario.criacao) }}
              </q-item-label>
              <q-item-label caption>Usuário desde</q-item-label>
            </q-item-section>
          </q-item>

          <!-- GRUPOS -->
          <q-item>
            <q-item-section avatar>
              <q-icon name="security" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>
                {{ usuario.grupos?.length ? usuario.grupos.join(' · ') : 'Nenhum grupo' }}
              </q-item-label>
              <q-item-label caption>Grupos</q-item-label>
            </q-item-section>
          </q-item>

          <!-- CADASTRO DO USUÁRIO: só para quem abre (RH e Administrador) -->
          <q-item
            v-if="usuario.podeabrir"
            v-bind="link('/usuarios/' + usuario.codusuario)"
            v-close-popup
          >
            <q-item-section avatar>
              <q-icon name="manage_accounts" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>Cadastro do usuário</q-item-label>
              <q-item-label caption>Grupos, portadores e senha</q-item-label>
            </q-item-section>
          </q-item>
        </q-list>
      </template>

      <q-card-section v-else-if="!carregando" class="text-grey-7">
        Usuário não encontrado.
      </q-card-section>

      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
