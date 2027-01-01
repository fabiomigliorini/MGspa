<script setup>
import { ref, computed, watch } from 'vue'
import { useRouter } from 'vue-router'
import MgInput from '@components/MgInput.vue'
import MgSelectDispositivo from '@components/MgSelectDispositivo.vue'
import MgSelectSetor from '@components/MgSelectSetor.vue'
import { formataCodigo, tempoRelativo } from '@components/formatters'
import { notifyError } from '@components/notify'
import { dispositivoStore } from 'stores/dispositivo'
import { descricaoPerfil, nomePerfil } from 'src/utils/dispositivo'

// Liberar o perfil do Chrome (TASK-401), só o Administrador: ele passa a ser de um dispositivo que
// já existe, com a configuração dele, ou de um novo, que nasce inativo e só com apelido e setor.
// Não mexe nos outros perfis do dispositivo.
const props = defineProps({
  modelValue: Boolean,
  perfil: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue'])

const router = useRouter()
const sDispositivo = dispositivoStore()

const TIPOS = [
  { value: 'existe', label: 'Perfil de um dispositivo que já existe' },
  { value: 'novo', label: 'Perfil de um dispositivo novo' },
]

const model = ref({})
// o dispositivo escolhido, com a configuração e os perfis que já tem
const escolhido = ref(null)
const obrigatorio = (val) => !!val || 'Obrigatório'

watch(
  () => props.modelValue,
  (aberto) => {
    if (!aberto) return
    escolhido.value = null
    model.value = {
      tipo: 'existe',
      coddispositivo: null,
      apelido: null,
      codsetor: null,
      apelidoperfil: null,
    }
  },
  { immediate: true },
)

watch(
  () => model.value.coddispositivo,
  async (cod) => {
    escolhido.value = null
    if (!cod) return
    try {
      const d = await sDispositivo.consultar(cod)
      if (cod === model.value.coddispositivo) escolhido.value = d
    } catch (error) {
      notifyError(error, 'Falha ao carregar o dispositivo')
    }
  },
)

const configuracao = computed(() => {
  const d = escolhido.value
  if (!d) return null
  return [
    d.setor,
    d.estoquelocal && `Local ${d.estoquelocal}`,
    d.naturezaoperacao,
    d.portador && `Gaveta ${d.portador}`,
  ]
    .filter(Boolean)
    .join(' · ')
})
const ativos = computed(() => (escolhido.value?.perfis ?? []).filter((p) => !p.inativo))

async function salvar() {
  const m = model.value
  const destino =
    m.tipo === 'existe'
      ? { coddispositivo: m.coddispositivo }
      : { apelido: m.apelido, codsetor: m.codsetor }
  const cod = await sDispositivo.liberarPerfil(props.perfil, {
    ...destino,
    apelidoperfil: m.apelidoperfil || null,
  })
  if (cod) {
    emit('update:modelValue', false)
    router.push(`/dispositivo/${cod}`)
  }
}
</script>

<template>
  <q-dialog :model-value="modelValue" @update:model-value="emit('update:modelValue', $event)">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          Liberar perfil {{ formataCodigo(perfil.coddispositivoperfil) }}
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12 text-caption text-grey-7">
              {{ descricaoPerfil(perfil) }} · cadastrado
              <template v-if="perfil.usuariocriacao">por {{ perfil.usuariocriacao }}</template>
              {{ tempoRelativo(perfil.criacao) }}
            </div>
            <div class="col-12">
              <q-option-group v-model="model.tipo" :options="TIPOS" type="radio" />
            </div>

            <template v-if="model.tipo === 'existe'">
              <div class="col-12">
                <MgSelectDispositivo
                  v-model="model.coddispositivo"
                  inativos
                  autofocus
                  :rules="[obrigatorio]"
                  hide-bottom-space
                />
              </div>
              <div v-if="escolhido" class="col-12">
                <q-banner rounded class="bg-blue-1 text-blue-10">
                  <template #avatar><q-icon name="info" color="blue-8" /></template>
                  <div v-if="configuracao">{{ configuracao }}</div>
                  <div v-if="escolhido.inativo">
                    O dispositivo está inativo: o perfil só entra depois que ele for ativado.
                  </div>
                  <template v-if="ativos.length">
                    <div>
                      Já tem {{ ativos.length }}
                      {{ ativos.length === 1 ? 'perfil ativo' : 'perfis ativos' }}.
                      {{ ativos.length === 1 ? 'Ele continua ativo.' : 'Eles continuam ativos.' }}
                    </div>
                    <div v-for="p in ativos" :key="p.coddispositivoperfil">
                      {{ nomePerfil(p)
                      }}<template v-if="p.sincronizacaocompleta"
                        >, sincronizado {{ tempoRelativo(p.sincronizacaocompleta) }}</template
                      >
                    </div>
                  </template>
                </q-banner>
              </div>
            </template>

            <template v-else>
              <div class="col-12 col-sm-6">
                <MgInput
                  v-model="model.apelido"
                  label="Apelido do dispositivo"
                  maxlength="100"
                  autofocus
                  :rules="[obrigatorio]"
                  hide-bottom-space
                />
              </div>
              <div class="col-12 col-sm-6">
                <MgSelectSetor v-model="model.codsetor" :rules="[obrigatorio]" hide-bottom-space />
              </div>
              <div class="col-12">
                <q-banner rounded class="bg-blue-1 text-blue-10">
                  <template #avatar><q-icon name="info" color="blue-8" /></template>
                  O dispositivo nasce inativo. Na página dele, preencha as funções e o resto da
                  configuração e clique em Ativar.
                </q-banner>
              </div>
            </template>

            <div class="col-12">
              <MgInput
                v-model="model.apelidoperfil"
                label="Apelido do perfil (opcional)"
                maxlength="100"
              />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Liberar"
            type="submit"
            color="primary"
            :loading="sDispositivo.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
