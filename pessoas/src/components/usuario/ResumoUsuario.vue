<script setup>
import { formataData, formataDataRecente, tempoRelativo } from '@components/formatters'
import { usuarioStore } from 'src/stores/usuario'

// Os cards do topo do detalhe do usuário (TASK-99): cargo, último acesso, criação e a última
// mudança de grupo ou portador. A store recarrega depois de cada mudança de permissão.

const sUsuario = usuarioStore()
</script>

<template>
  <div v-if="sUsuario.resumo" class="row q-col-gutter-md q-mb-md">
    <!-- CARGO -->
    <div class="col-xs-6 col-sm-3">
      <q-card bordered flat class="q-py-sm text-center full-height">
        <div class="text-caption text-grey-7">Cargo</div>
        <div class="text-h6">{{ sUsuario.resumo.cargo || '—' }}</div>
        <div v-if="sUsuario.resumo.colaborador" class="text-caption text-grey-7">
          {{ sUsuario.resumo.filial }}
          <template v-if="sUsuario.resumo.rescisao">
            · desligado em {{ formataData(sUsuario.resumo.rescisao) }}
          </template>
          <template v-else-if="sUsuario.resumo.contratacao">
            · desde {{ formataData(sUsuario.resumo.contratacao) }}
          </template>
        </div>
        <div v-else class="text-caption text-grey-7">não é colaborador</div>
      </q-card>
    </div>

    <!-- ÚLTIMO ACESSO -->
    <div class="col-xs-6 col-sm-3">
      <q-card bordered flat class="q-py-sm text-center full-height">
        <div class="text-caption text-grey-7">Último acesso</div>
        <div class="text-h6">
          {{ formataDataRecente(sUsuario.resumo.ultimoacesso) || 'nunca' }}
        </div>
        <div class="text-caption text-grey-7">
          acessou em {{ sUsuario.resumo.diasacesso }} dos últimos 30 dias
        </div>
      </q-card>
    </div>

    <!-- USUÁRIO DESDE -->
    <div class="col-xs-6 col-sm-3">
      <q-card bordered flat class="q-py-sm text-center full-height">
        <div class="text-caption text-grey-7">Usuário desde</div>
        <div class="text-h6">{{ formataData(sUsuario.resumo.criacao) || '—' }}</div>
        <div v-if="sUsuario.resumo.usuariocriacao" class="text-caption text-grey-7">
          criado por {{ sUsuario.resumo.usuariocriacao }}
        </div>
        <div v-else-if="sUsuario.resumo.criacao" class="text-caption text-grey-7">
          {{ tempoRelativo(sUsuario.resumo.criacao) }}
        </div>
      </q-card>
    </div>

    <!-- PERMISSÕES ALTERADAS -->
    <div class="col-xs-6 col-sm-3">
      <q-card bordered flat class="q-py-sm text-center full-height">
        <div class="text-caption text-grey-7">Permissões alteradas</div>
        <div class="text-h6">{{ formataData(sUsuario.resumo.permissoes) || '—' }}</div>
        <div v-if="sUsuario.resumo.permissoes" class="text-caption text-grey-7">
          {{ tempoRelativo(sUsuario.resumo.permissoes) }}
        </div>
        <div v-else-if="sUsuario.resumo.tempermissao" class="text-caption text-grey-7">
          sem data, de antes do registro
        </div>
        <div v-else class="text-caption text-grey-7">sem grupo nem portador</div>
      </q-card>
    </div>
  </div>
</template>
