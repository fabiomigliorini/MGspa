<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgSelectUsuario from '@components/MgSelectUsuario.vue'
import { grupoUsuarioStore } from 'src/stores/grupo-usuario'
import { usuarioStore } from 'src/stores/usuario'

// O usuário no grupo, pela tela do grupo (TASK-360): escolhe o usuário e marca as filiais em que o
// grupo vale para ele. É o espelho da janela do grupo no detalhe do usuário, pela mesma rota
// (PUT v1/usuario/{id}/grupo/{codgrupousuario}). O usuário que já está no grupo vem com as filiais
// de hoje marcadas, para alterar ou tirar; sem nenhuma filial, ele sai do grupo. Aberta pelo lápis
// da linha do usuário, já vem com ele escolhido.

const props = defineProps({
  // o usuário do lápis; sem ele, o + (escolhe o usuário)
  codusuario: { type: Number, default: null },
})
const dialog = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sGrupoUsuario = grupoUsuarioStore()
const sUsuario = usuarioStore()

const form = ref(null)
const escolhido = ref(null)
const marcadas = ref([])
const filiais = ref([])
const carregando = ref(false)
const salvando = ref(false)

const grupo = computed(() => sGrupoUsuario.detalheGrupoUsuarios)

// o usuário escolhido, se já está no grupo (com as filiais de hoje)
const atual = computed(
  () => (grupo.value?.Usuarios || []).find((u) => u.codusuario === Number(escolhido.value)) ?? null,
)

const filiaisDoAtual = computed(() => (atual.value?.filiais || []).map((f) => f.codfilial))

// as ativas e as inativas em que o usuário ainda está no grupo
const opcoesFilial = computed(() =>
  filiais.value.filter((f) => !f.inativo || filiaisDoAtual.value.includes(f.value)),
)

const obrigatorio = (v) => !!v || 'Escolha o usuário'

const notificaErro = (error, fallback) => {
  const data = error.response?.data
  const message = data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message
  $q.notify({ color: 'red-5', textColor: 'white', icon: 'error', message: message || fallback })
}

// o usuário escolhido traz as filiais que ele tem no grupo hoje (ou nenhuma)
watch(escolhido, () => {
  marcadas.value = [...filiaisDoAtual.value]
})

watch(dialog, async (aberto) => {
  if (!aberto) return
  escolhido.value = props.codusuario
  // marcadas aqui também: reaberta para o mesmo usuário, o watch do escolhido não dispara
  marcadas.value = [...filiaisDoAtual.value]
  // sem o aviso vermelho antes de tentar salvar
  await nextTick()
  form.value?.resetValidation()
  if (filiais.value.length) return
  carregando.value = true
  try {
    filiais.value = await sUsuario.filiaisDoGrupo()
  } catch (error) {
    notificaErro(error, 'Erro ao carregar as filiais')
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

const gravar = async (lista, mensagem) => {
  salvando.value = true
  try {
    await sGrupoUsuario.usuarioFiliais(Number(escolhido.value), lista)
    $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message: mensagem })
    dialog.value = false
  } catch (error) {
    notificaErro(error, 'Erro ao salvar o usuário no grupo')
  } finally {
    salvando.value = false
  }
}

const salvar = async () => {
  if (salvando.value) return
  // quem ainda não está no grupo entra em ao menos uma filial; para tirar, é o botão Tirar
  if (!atual.value && !marcadas.value.length) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: 'Marque ao menos uma filial',
    })
    return
  }
  await gravar(marcadas.value, marcadas.value.length ? 'Usuário salvo!' : 'Usuário saiu do grupo!')
}

const tirar = () => {
  $q.dialog({
    title: 'Tirar do grupo',
    message: `Tirar ${atual.value.usuario} do grupo ${grupo.value.grupousuario}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Tirar', color: 'red-5', flat: true },
  }).onOk(() => gravar([], 'Usuário saiu do grupo!'))
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-inner-loading :showing="carregando" />
      <q-form ref="form" @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ atual ? 'Alterar filiais' : 'Acrescentar usuário' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section>
          <MgSelectUsuario
            v-model="escolhido"
            :readonly="!!codusuario"
            :autofocus="!codusuario"
            :rules="[obrigatorio]"
            :hint="
              atual
                ? 'Já está no grupo em ' + atual.filiais.map((f) => f.filial).join(', ')
                : undefined
            "
          />

          <template v-if="escolhido">
            <div class="row items-center q-mt-sm">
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
          <q-btn
            v-if="atual"
            flat
            label="Tirar"
            color="red-5"
            :disable="salvando"
            @click="tirar()"
          />
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="salvando"
            :disable="salvando || !escolhido"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
