<script setup>
import { ref, watch } from 'vue'
import { copyToClipboard, useQuasar } from 'quasar'
import { extrairErro } from '@components/extrairErro'
import MgInput from '@components/MgInput.vue'
import { atendimentoStore } from 'stores/atendimento'

// A senha pelo WhatsApp (TASK-323): quem pede pelo WhatsApp guarda o lugar na fila só com o nome
// e o celular. A senha é normal e a espera conta de agora; os arquivos ficam no WhatsApp. Depois
// a janela mostra a mensagem com o link do pedido, para o atendente copiar e mandar.
const model = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sAtendimento = atendimentoStore()

const vazio = () => ({ nome: '', celular: '' })
const form = ref(vazio())
const criada = ref(null)

watch(model, (aberto) => {
  if (aberto) {
    form.value = vazio()
    criada.value = null
  }
})

const mensagem = () =>
  `Olá, ${criada.value.nome}! Guardamos o seu lugar na fila das cópias: senha ${criada.value.senha}. ` +
  `Acompanhe a sua vez por aqui: ${criada.value.url}`

const salvar = async () => {
  if (sAtendimento.salvando) return
  try {
    criada.value = await sAtendimento.whatsapp(form.value)
  } catch (e) {
    $q.notify({
      color: 'red-5',
      message: extrairErro(e, 'Não consegui criar a senha.'),
      timeout: 6000,
    })
  }
}

const copiar = async () => {
  await copyToClipboard(mensagem())
  $q.notify({ color: 'green-5', message: 'Mensagem copiada: cole no WhatsApp do cliente.' })
}
</script>

<template>
  <q-dialog v-model="model">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form v-if="!criada" @submit.prevent="salvar">
        <q-item-label header class="text-h6">Senha pelo WhatsApp</q-item-label>
        <q-separator inset />
        <q-card-section class="text-caption text-grey-7 q-pb-none">
          Guarda o lugar na fila de quem pediu pelo WhatsApp. Os arquivos ficam lá.
        </q-card-section>
        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="form.nome"
                label="Nome"
                autofocus
                maxlength="100"
                :rules="[(v) => (v && v.trim().length >= 2) || 'Informe o nome.']"
              />
            </div>
            <div class="col-12">
              <MgInput
                v-model="form.celular"
                label="Celular"
                type="tel"
                mask="(##) #####-####"
                unmasked-value
                :rules="[(v) => (v && v.length >= 10) || 'Celular com DDD.']"
              />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Guardar lugar"
            color="primary"
            type="submit"
            :loading="sAtendimento.salvando"
          />
        </q-card-actions>
      </q-form>

      <template v-else>
        <q-item-label header class="text-h6">Senha {{ criada.senha }}</q-item-label>
        <q-separator inset />
        <q-card-section class="text-caption text-grey-7 q-pb-none">
          Mande esta mensagem no WhatsApp do cliente:
        </q-card-section>
        <q-card-section style="white-space: pre-line">{{ mensagem() }}</q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat icon="content_copy" label="Copiar" color="primary" @click="copiar" />
        </q-card-actions>
      </template>
    </q-card>
  </q-dialog>
</template>
