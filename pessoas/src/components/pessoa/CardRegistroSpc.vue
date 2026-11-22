<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute } from 'vue-router'
import { pessoaStore } from 'stores/pessoa'
import { useAuthStore } from 'src/stores'
import { formataData } from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgInputData from '@components/MgInputData.vue'

const $q = useQuasar()
const sPessoa = pessoaStore()
const route = useRoute()
const user = useAuthStore()
const dialogNovoRegistroSpc = ref(false)
const modelRegistroSpc = ref({})
const editarRegistro = ref(false)
const filtroRegistroSpc = ref('abertos')

const registrosFiltrados = computed(() => {
  const lista = sPessoa.item?.RegistroSpc || []
  if (filtroRegistroSpc.value === 'abertos') return lista.filter((x) => !x.baixa)
  return lista
})

const novoRegistroSpc = async () => {
  modelRegistroSpc.value.codpessoa = route.params.id

  const novoRegistro = { ...modelRegistroSpc.value }

  if (novoRegistro.valor.indexOf(',') > -1) {
    var removeVirgula = novoRegistro.valor.replace(/,([^,]*)$/, '.$1')
    novoRegistro.valor = removeVirgula
  }

  try {
    const ret = await sPessoa.novoRegistroSpc(route.params.id, novoRegistro)
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Registro Spc criado!',
      })
      dialogNovoRegistroSpc.value = false
      sPessoa.item.RegistroSpc.push(ret.data.data)
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'warning',
      message: error.response.data.message,
    })
  }
}

const editarRegistroSpc = (codregistrospc, valor, inclusao, baixa, observacoes) => {
  dialogNovoRegistroSpc.value = true
  editarRegistro.value = true
  modelRegistroSpc.value = {
    codregistrospc: codregistrospc,
    valor: valor,
    inclusao: inclusao,
    baixa: baixa,
    observacoes: observacoes,
  }
}

const salvarRegistro = async () => {
  const editRegistro = { ...modelRegistroSpc.value }

  if (editRegistro.valor.toString().indexOf(',') > -1) {
    var removeVirgula = editRegistro.valor.replace(/,([^,]*)$/, '.$1')
    editRegistro.valor = removeVirgula
  }

  try {
    const ret = await sPessoa.salvarEdicaoRegistro(
      route.params.id,
      editRegistro.codregistrospc,
      editRegistro,
    )
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Registro Spc alterado!',
      })
      const i = sPessoa.item.RegistroSpc.findIndex(
        (item) => item.codregistrospc === modelRegistroSpc.value.codregistrospc,
      )
      sPessoa.item.RegistroSpc[i] = ret.data.data
      dialogNovoRegistroSpc.value = false
      editarRegistro.value = false
    }
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: error.response.data.message,
    })
  }
}

const excluirRegistro = async (codregistrospc) => {
  $q.dialog({
    title: 'Excluir Registro Spc',
    message: 'Tem certeza que deseja excluir esse registro?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sPessoa.excluirRegistroSpc(route.params.id, codregistrospc)
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Registro excluido',
      })
      sPessoa.get(route.params.id)
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response.data.message,
      })
    }
  })
}

const submit = () => {
  editarRegistro.value === false ? novoRegistroSpc() : salvarRegistro()
}
</script>

<template>
  <!-- Dialog novo Registro Spc -->
  <q-dialog v-model="dialogNovoRegistroSpc">
    <q-card bordered flat style="width: 600px; max-width: 90vw">
      <q-item-label header class="text-h6">
        <template v-if="editarRegistro === false">Novo Registro SPC</template>
        <template v-else>Editar Registro SPC</template>
      </q-item-label>

      <q-form @submit="submit()">
        <q-separator inset />

        <q-card-section>
          <div class="col-6">
            <MgInputData
              type="date"
              v-model="modelRegistroSpc.inclusao"
              label="Inclusão"
              class="q-mb-md"
              :rules="[(val) => (val && val.length > 0) || 'Inclusão obrigatório']"
            />

            <MgInputData
              type="date"
              v-model="modelRegistroSpc.baixa"
              label="Baixa"
              class="q-mb-md"
            />

            <MgInput
              outlined
              v-model="modelRegistroSpc.valor"
              label="Valor"
              type="numeric"
              :rules="[
                (val) => (val !== null && val !== '' && val !== undefined) || 'Valor obrigatório',
              ]"
            />

            <MgInput
              outlined
              v-model="modelRegistroSpc.observacoes"
              label="Observações"
              borderless
              autogrow
              type="textarea"
            />
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <q-card bordered flat>
    <q-item-label header class="row items-center no-wrap">
      SPC
      <q-space />
      <q-btn
        flat
        dense
        round
        size="sm"
        :color="filtroRegistroSpc === 'todos' ? 'primary' : 'grey-7'"
        :icon="filtroRegistroSpc === 'todos' ? 'visibility' : 'visibility_off'"
        @click="filtroRegistroSpc = filtroRegistroSpc === 'todos' ? 'abertos' : 'todos'"
      >
        <q-tooltip>{{
          filtroRegistroSpc === 'todos' ? 'Mostrar só os abertos' : 'Mostrar os baixados'
        }}</q-tooltip>
      </q-btn>
      <q-btn
        flat
        round
        dense
        icon="add"
        size="sm"
        color="primary"
        v-if="user.temPermissao('Publico')"
        @click="
          ;((dialogNovoRegistroSpc = true), (editarRegistro = false), (modelRegistroSpc = {}))
        "
      />
    </q-item-label>

    <q-list separator v-if="registrosFiltrados.length > 0">
      <template v-for="registro in registrosFiltrados" v-bind:key="registro.codregistrospc">
        <q-item>
          <q-item-section avatar>
            <q-btn dense round flat icon="gavel" color="primary" />
          </q-item-section>

          <q-item-section>
            <q-item-label class="text-weight-bold">
              {{
                registro.valor.toLocaleString('pt-br', {
                  style: 'currency',
                  currency: 'BRL',
                })
              }}

              <!-- INFO -->
              <MgInfoCriacao :registro="registro" />
            </q-item-label>

            <q-item-label caption v-if="registro.observacoes">
              {{ registro.observacoes }}
            </q-item-label>
            <q-item-label caption v-if="registro.baixa">
              Baixado em:
              <span class="text-weight-bold">{{ formataData(registro.baixa) }}</span>
            </q-item-label>
          </q-item-section>

          <q-item-section side>
            <q-item-label caption v-if="user.temPermissao('Publico')">
              <!-- EDITAR -->
              <q-btn
                flat
                dense
                round
                icon="edit"
                size="sm"
                color="grey-7"
                @click="
                  editarRegistroSpc(
                    registro.codregistrospc,
                    registro.valor,
                    registro.inclusao,
                    registro.baixa,
                    registro.observacoes,
                  )
                "
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>

              <!-- EXCLUIR -->
              <q-btn
                flat
                dense
                round
                icon="delete"
                size="sm"
                color="grey-7"
                @click="excluirRegistro(registro.codregistrospc)"
              >
                <q-tooltip>Excluir</q-tooltip>
              </q-btn>
            </q-item-label>
          </q-item-section>
        </q-item>
      </template>
    </q-list>
    <div v-else class="q-pa-md text-center text-grey">Nenhum registro SPC</div>
  </q-card>
</template>

<style scoped></style>
