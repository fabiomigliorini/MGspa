<script setup>
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgSelect from '@components/MgSelect.vue'
import { usuarioStore } from 'src/stores/usuario'
import { useAuthStore } from '@components/auth/authStore'

// A janela do grupo no detalhe do usuário (TASK-99): o grupo e as filiais em que ele vale, de uma
// vez. Sem nenhuma filial, o usuário sai do grupo. O grupo Administrador só um Administrador dá.

const props = defineProps({
  // o grupo do lápis; sem ele, o + (escolhe o grupo)
  codgrupousuario: { type: Number, default: null },
})
const dialog = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sUsuario = usuarioStore()
const user = useAuthStore()

const grupos = ref([])
const filiais = ref([])
const grupo = ref(null)
const marcadas = ref([])
const carregando = ref(false)
const salvando = ref(false)

const ehAdmin = user.temPermissao('Administrador')

const permissoes = computed(() => sUsuario.detalheUsuarios?.permissoes || [])

const filiaisNoGrupo = (codgrupousuario) =>
  (permissoes.value.find((g) => g.codgrupousuario === codgrupousuario)?.filiais || []).map(
    (f) => f.codfilial,
  )

const opcoesGrupo = computed(() =>
  grupos.value
    .filter((g) => !g.inativo || g.codgrupousuario === grupo.value)
    .map((g) => {
      const bloqueado = g.grupousuario === 'Administrador' && !ehAdmin
      return {
        label: g.grupousuario,
        value: g.codgrupousuario,
        disable: bloqueado,
        motivo: bloqueado ? 'Só um Administrador dá este grupo' : null,
      }
    }),
)

// as ativas e as inativas em que o usuário ainda está no grupo
const opcoesFilial = computed(() => {
  const doGrupo = filiaisNoGrupo(grupo.value)
  return filiais.value.filter((f) => !f.inativo || doGrupo.includes(f.value))
})

const obrigatorio = (v) => !!v || 'Escolha o grupo'

const notificaErro = (error, fallback) => {
  const data = error.response?.data
  const message = data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message
  $q.notify({ color: 'red-5', textColor: 'white', icon: 'error', message: message || fallback })
}

watch(grupo, (cod) => {
  marcadas.value = cod ? filiaisNoGrupo(cod) : []
})

watch(dialog, async (aberto) => {
  if (!aberto) return
  grupo.value = null
  marcadas.value = []
  carregando.value = true
  try {
    const [retGrupos, retFiliais] = await Promise.all([
      sUsuario.getGrupoUsuarios(),
      sUsuario.filiaisDoGrupo(),
    ])
    grupos.value = retGrupos.data.data.sort((a, b) => a.grupousuario.localeCompare(b.grupousuario))
    filiais.value = retFiliais
    grupo.value = props.codgrupousuario
  } catch (error) {
    notificaErro(error, 'Erro ao carregar os grupos')
    dialog.value = false
  } finally {
    carregando.value = false
  }
})

const todas = () => {
  marcadas.value = opcoesFilial.value.map((f) => f.value)
}

const nenhuma = () => {
  marcadas.value = []
}

const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    await sUsuario.grupoFiliais(sUsuario.detalheUsuarios.codusuario, grupo.value, marcadas.value)
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: marcadas.value.length ? 'Grupo salvo!' : 'Usuário saiu do grupo!',
    })
    dialog.value = false
  } catch (error) {
    notificaErro(error, 'Erro ao salvar o grupo')
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ codgrupousuario ? 'Alterar grupo' : 'Acrescentar grupo' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section>
          <MgSelect
            v-model="grupo"
            label="Grupo"
            :options="opcoesGrupo"
            emit-value
            map-options
            :readonly="!!codgrupousuario"
            :loading="carregando"
            :autofocus="!codgrupousuario"
            :rules="[obrigatorio]"
          >
            <template #option="scope">
              <q-item v-bind="scope.itemProps">
                <q-item-section>
                  <q-item-label>{{ scope.opt.label }}</q-item-label>
                  <q-item-label caption v-if="scope.opt.motivo">{{
                    scope.opt.motivo
                  }}</q-item-label>
                </q-item-section>
              </q-item>
            </template>
          </MgSelect>

          <template v-if="grupo">
            <div class="row items-center">
              <div class="text-caption text-grey-7">Filiais</div>
              <q-space />
              <q-btn flat dense no-caps size="sm" color="primary" label="Todas" @click="todas()" />
              <q-btn
                flat
                dense
                no-caps
                size="sm"
                color="grey-7"
                label="Nenhuma"
                @click="nenhuma()"
              />
            </div>
            <div class="row">
              <div class="col-xs-6 col-sm-4" v-for="filial in opcoesFilial" :key="filial.value">
                <q-checkbox
                  v-model="marcadas"
                  :val="filial.value"
                  :label="filial.inativo ? filial.label + ' (inativa)' : filial.label"
                />
              </div>
            </div>
          </template>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="salvando"
            :disable="salvando || !grupo"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
