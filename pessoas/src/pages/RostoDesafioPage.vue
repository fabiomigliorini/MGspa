<script setup>
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from 'src/services/api'
import MgDesafioRosto from '@components/midia/MgDesafioRosto.vue'

// A página que o celular abre pelo QR code da confirmação com selfie (TASK-320). Sem login: o
// código do endereço vale uma vez só, por 2 minutos, e só serve para a selfie daquela pessoa
// naquela operação. Confirmado aqui, a tela do computador segue sozinha.

const route = useRoute()
const codigo = String(route.params.codigo || '')

const desafio = ref(null)
// carregando | desafio | confirmado | fim
const estado = ref('carregando')
const mensagem = ref('')

const terminar = (texto) => {
  estado.value = 'fim'
  mensagem.value = texto
}

onMounted(async () => {
  try {
    const { data } = await api.get(`v1/rosto/confirmacao/${codigo}/desafio`)
    desafio.value = data
    if (data.situacao === 'confirmado') {
      estado.value = 'confirmado'
    } else if (data.situacao === 'vencido') {
      terminar('O código venceu. Gere outro na tela do computador e leia o QR code de novo.')
    } else if (data.situacao === 'recusado') {
      terminar(data.mensagem)
    } else {
      estado.value = 'desafio'
    }
  } catch (e) {
    terminar(e?.response?.data?.message || 'Não consegui abrir a confirmação. Confira a internet.')
  }
})
</script>

<template>
  <q-layout view="hHh lpR fFf">
    <q-page-container class="bg-grey-2">
      <q-page padding class="row justify-center items-start">
        <q-card flat class="full-width" style="max-width: 420px">
          <q-item-label header class="text-h6">
            Confirmação com selfie
            <template v-if="desafio?.nome">de {{ desafio.nome }}</template>
          </q-item-label>
          <q-separator inset />

          <div v-if="estado === 'carregando'" class="q-pa-lg flex flex-center">
            <q-spinner color="primary" size="32px" />
          </div>

          <q-card-section v-else-if="estado === 'desafio'">
            <MgDesafioRosto
              :codigo="codigo"
              :gestos="desafio.gestos"
              @confirmou="estado = 'confirmado'"
              @vencido="
                terminar(
                  'O código venceu. Gere outro na tela do computador e leia o QR code de novo.',
                )
              "
            />
          </q-card-section>

          <q-card-section v-else class="column items-center q-gutter-y-md q-py-lg">
            <q-icon
              :name="estado === 'confirmado' ? 'check_circle' : 'error'"
              :color="estado === 'confirmado' ? 'green-6' : 'red-5'"
              size="64px"
            />
            <div class="text-h6 text-center">
              {{ estado === 'confirmado' ? 'Pronto, confirmado' : mensagem }}
            </div>
            <div v-if="estado === 'confirmado'" class="text-center text-grey-7">
              Pode voltar para a tela do computador.
            </div>
          </q-card-section>
        </q-card>
      </q-page>
    </q-page-container>
  </q-layout>
</template>
