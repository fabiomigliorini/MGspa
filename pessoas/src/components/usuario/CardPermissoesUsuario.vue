<script setup>
import { usuarioStore } from 'src/stores/usuario'

const sUsuario = usuarioStore()
</script>

<template>
  <q-card bordered flat v-if="sUsuario.detalheUsuarios?.permissoes">
    <q-item-label header>Permissões</q-item-label>

    <q-list separator v-if="sUsuario.detalheUsuarios.permissoes.length">
      <q-item
        v-for="grupo in sUsuario.detalheUsuarios.permissoes"
        :key="grupo.codgrupousuario"
        :to="'/grupo-usuarios/' + grupo.codgrupousuario"
      >
        <q-item-section avatar>
          <q-icon name="security" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="ellipsis">{{ grupo.grupousuario }}</q-item-label>
          <q-item-label caption v-if="grupo.observacoes" class="ellipsis">
            {{ grupo.observacoes }}
          </q-item-label>
          <q-item-label caption v-if="grupo.filiais?.length">
            <template v-for="(filial, i) in grupo.filiais" :key="filial.codfilial">
              <span v-if="i !== 0"> | </span>
              {{ filial.filial }}
            </template>
          </q-item-label>
        </q-item-section>
      </q-item>
    </q-list>

    <div v-else class="q-pa-md text-center text-grey">Nenhuma permissão atribuída</div>
  </q-card>
</template>
