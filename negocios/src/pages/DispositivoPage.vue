<script setup>
import { ref, computed, onMounted } from 'vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataCodigo, tempoRelativo } from '@components/formatters'
import { dispositivoStore } from 'stores/dispositivo'
import {
  descricaoPerfil,
  nomesFuncoes,
  statusDispositivo,
  ultimaSincronizacao,
} from 'src/utils/dispositivo'
import DialogLiberarPerfil from 'components/pdv/DialogLiberarPerfil.vue'

// Lista dos dispositivos (TASK-46), agrupada por filial; o filtro fica na drawer e cada linha
// leva para a página do dispositivo. Administrador vê todos; Gerente, os da filial dele. Em cima,
// só para o Administrador, os perfis do Chrome que ainda não são de nenhum dispositivo (TASK-401).
const sDispositivo = dispositivoStore()

const grupos = computed(() => {
  const mapa = new Map()
  for (const d of sDispositivo.dispositivos) {
    const filial = d.filial || 'Sem filial'
    if (!mapa.has(filial)) {
      mapa.set(filial, [])
    }
    mapa.get(filial).push(d)
  }
  return [...mapa.entries()]
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([filial, itens]) => ({
      filial,
      itens: itens.sort((a, b) => (a.apelido || '').localeCompare(b.apelido || '')),
    }))
})

// '2 perfis ativos · sincronizado há 8 minutos'
const resumoPerfis = (d) => {
  const ativos = d.perfis.filter((p) => !p.inativo)
  const ultima = ultimaSincronizacao(ativos)
  const quantos =
    ativos.length === 0
      ? 'Nenhum perfil ativo'
      : `${ativos.length} ${ativos.length === 1 ? 'perfil ativo' : 'perfis ativos'}`
  return ultima ? `${quantos} · sincronizado ${tempoRelativo(ultima)}` : quantos
}

const dialogLiberar = ref(false)
const perfil = ref(null)
const liberar = (p) => {
  perfil.value = p
  dialogLiberar.value = true
}

onMounted(() => sDispositivo.carregar())
</script>

<template>
  <q-page class="q-pa-md">
    <div style="max-width: 1086px; margin: auto">
      <MgEmptyState v-if="sDispositivo.erroLista" icon="block">
        {{ sDispositivo.erroLista }}
      </MgEmptyState>

      <MgEmptyState
        v-else-if="
          !sDispositivo.carregando &&
          !sDispositivo.dispositivos.length &&
          !sDispositivo.perfis.length
        "
        icon="devices"
      >
        Nenhum dispositivo encontrado.
      </MgEmptyState>

      <!-- PERFIS SEM DISPOSITIVO -->
      <q-card v-if="sDispositivo.perfis.length" flat bordered class="q-mb-md">
        <q-item>
          <q-item-section>
            <q-item-label class="text-subtitle1 text-weight-medium">
              Aguardando liberação
            </q-item-label>
            <q-item-label caption>Perfis que ainda não são de nenhum dispositivo</q-item-label>
          </q-item-section>
        </q-item>
        <q-separator />
        <q-list separator>
          <q-item v-for="p in sDispositivo.perfis" :key="p.coddispositivoperfil">
            <q-item-section avatar>
              <q-avatar
                :icon="p.inativo ? 'pause' : 'hourglass_empty'"
                :color="p.inativo ? 'grey-6' : 'orange-8'"
                text-color="white"
              />
            </q-item-section>
            <q-item-section>
              <q-item-label class="ellipsis" :class="{ 'text-strike text-grey-6': p.inativo }">
                Perfil {{ formataCodigo(p.coddispositivoperfil) }}
              </q-item-label>
              <q-item-label caption class="ellipsis">
                <q-icon :name="p.desktop ? 'desktop_windows' : 'smartphone'" />
                {{ descricaoPerfil(p) }}
              </q-item-label>
              <q-item-label caption class="ellipsis">
                Cadastrado
                <template v-if="p.usuariocriacao">por {{ p.usuariocriacao }}</template>
                {{ tempoRelativo(p.criacao) }}
              </q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-btn flat color="primary" label="Liberar" @click="liberar(p)" />
            </q-item-section>
          </q-item>
        </q-list>
      </q-card>

      <q-card v-for="g in grupos" :key="g.filial" flat bordered class="q-mb-md">
        <q-item>
          <q-item-section>
            <q-item-label class="text-subtitle1 text-weight-medium">{{ g.filial }}</q-item-label>
            <q-item-label caption>
              {{ g.itens.length }} {{ g.itens.length === 1 ? 'dispositivo' : 'dispositivos' }}
            </q-item-label>
          </q-item-section>
        </q-item>
        <q-separator />
        <q-list separator>
          <q-item
            v-for="d in g.itens"
            :key="d.coddispositivo"
            clickable
            :to="`/dispositivo/${d.coddispositivo}`"
          >
            <q-item-section avatar>
              <q-avatar
                :icon="statusDispositivo(d).icone"
                :color="statusDispositivo(d).cor"
                text-color="white"
              />
            </q-item-section>
            <q-item-section>
              <q-item-label class="ellipsis" :class="{ 'text-strike text-grey-6': d.inativo }">
                {{ d.apelido || 'Sem apelido' }}
              </q-item-label>
              <q-item-label caption class="ellipsis">
                {{ d.setor }} · {{ nomesFuncoes(d) || 'Nenhuma função' }}
              </q-item-label>
              <q-item-label caption class="ellipsis">{{ resumoPerfis(d) }}</q-item-label>
            </q-item-section>
            <q-item-section side class="gt-xs">
              <q-badge :color="statusDispositivo(d).cor" :label="statusDispositivo(d).label" />
            </q-item-section>
            <q-item-section side>
              <q-icon name="chevron_right" />
            </q-item-section>
          </q-item>
        </q-list>
      </q-card>
    </div>

    <DialogLiberarPerfil v-if="perfil" v-model="dialogLiberar" :perfil="perfil" />
  </q-page>
</template>
