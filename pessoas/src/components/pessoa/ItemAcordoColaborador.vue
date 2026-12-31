<script setup>
import { ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import { formataData } from '@components/formatters'
import { useAuthStore } from '@components/auth/authStore'
import { documentoStore, copiarMensagemAssinatura } from 'src/stores/documento'
import DialogQrAssinatura from 'components/documento/DialogQrAssinatura.vue'

// O acordo 5x2 e banco de horas no card do colaborador (TASK-337, fase 3): não emitido, com o
// botão de emitir; falta assinar, com a mensagem e o QR code; assinado. Avisa quando o
// "Tem acordo de banco de horas" do cadastro não bate com o acordo.

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const $q = useQuasar()
const user = useAuthStore()
const sDocumento = documentoStore()
const { salvando } = storeToRefs(sDocumento)

const permitido = user.temAlgumaPermissao(['Recursos Humanos', 'Gerente', 'Financeiro'])

const acordo = ref(null)
const qr = ref(null)

const primeiroNome = computed(() => acordo.value.pessoa.split(' ')[0])

// Desligado e sem acordo: não há o que mostrar
const mostrar = computed(
  () => acordo.value && !(acordo.value.desligado && acordo.value.situacao === 'falta'),
)

const emitir = () => {
  let message =
    'O acordo sai pela ' +
    acordo.value.filial +
    '. ' +
    primeiroNome.value +
    ' assina no celular, pelo link ou pelo QR code, e a filial assina por último.'
  if (!acordo.value.termo) {
    message +=
      ' ' +
      primeiroNome.value +
      ' não assinou o termo de adesão: o acordo sai, mas a assinatura vale menos.'
  }
  $q.dialog({ title: 'Emitir o acordo 5x2', message, cancel: true }).onOk(async () => {
    const ret = await sDocumento.emitirAcordos([props.codcolaborador])
    if (!ret) return
    if (ret[0].erro) {
      $q.notify({ type: 'negative', color: 'red-5', message: ret[0].erro })
      return
    }
    $q.notify({ type: 'positive', color: 'green-5', message: 'Acordo 5x2 emitido' })
    carregar()
  })
}

const copiar = () =>
  copiarMensagemAssinatura(acordo.value.pessoa, acordo.value.titulo, acordo.value.link)

const carregar = async () => {
  acordo.value = await sDocumento.acordoDoColaborador(props.codcolaborador)
}

onMounted(() => {
  if (permitido) carregar()
})
</script>

<template>
  <template v-if="permitido && mostrar">
    <!-- NÃO EMITIDO -->
    <q-item v-if="acordo.situacao === 'falta'" class="col-xs-12 col-sm-6">
      <q-item-section avatar>
        <q-icon name="handshake" :color="acordo.motivo ? 'grey-6' : 'red-8'" />
      </q-item-section>
      <q-item-section>
        <q-item-label :class="{ 'text-red-8': !acordo.motivo }">
          Não tem o acordo 5x2 e banco de horas
        </q-item-label>
        <q-item-label caption>Acordo 5x2</q-item-label>
        <q-item-label v-if="acordo.motivo" caption>{{ acordo.motivo }}</q-item-label>
      </q-item-section>
      <q-item-section side>
        <q-btn
          flat
          dense
          round
          size="sm"
          color="primary"
          icon="add_task"
          :disable="!!acordo.motivo"
          :loading="salvando"
          @click="emitir()"
        >
          <q-tooltip>Emitir o acordo 5x2</q-tooltip>
        </q-btn>
      </q-item-section>
    </q-item>

    <!-- FALTA ASSINAR -->
    <q-item
      v-else-if="acordo.situacao === 'pendente'"
      class="col-xs-12 col-sm-6"
      clickable
      :to="{ name: 'documento', params: { coddocumento: acordo.coddocumento } }"
    >
      <q-item-section avatar>
        <q-icon name="schedule" color="orange" />
      </q-item-section>
      <q-item-section>
        <q-item-label>
          {{ acordo.link ? 'Falta assinar' : 'Falta a empresa assinar' }}, emitido em
          {{ formataData(acordo.emitido) }}
        </q-item-label>
        <q-item-label caption>Acordo 5x2</q-item-label>
      </q-item-section>
      <q-item-section v-if="acordo.link" side>
        <div class="row items-center no-wrap">
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="content_copy"
            @click.stop.prevent="copiar()"
          >
            <q-tooltip>Copiar a mensagem para o WhatsApp</q-tooltip>
          </q-btn>
          <q-btn
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="qr_code_2"
            @click.stop.prevent="qr = acordo.coddocumento"
          >
            <q-tooltip>Mostrar o QR code</q-tooltip>
          </q-btn>
        </div>
      </q-item-section>
    </q-item>

    <!-- ASSINADO -->
    <q-item
      v-else
      class="col-xs-12 col-sm-6"
      clickable
      :to="{ name: 'documento', params: { coddocumento: acordo.coddocumento } }"
    >
      <q-item-section avatar>
        <q-icon name="task_alt" color="green" />
      </q-item-section>
      <q-item-section>
        <q-item-label>Assinado em {{ formataData(acordo.concluido) }}</q-item-label>
        <q-item-label caption>Acordo 5x2</q-item-label>
      </q-item-section>
      <q-item-section side>
        <q-icon name="chevron_right" color="grey-6" />
      </q-item-section>
    </q-item>

    <!-- O CADASTRO NÃO BATE COM O ACORDO -->
    <q-item v-if="acordo.aviso" class="col-12 bg-red-1 rounded-borders">
      <q-item-section avatar>
        <q-icon name="error_outline" color="red-8" />
      </q-item-section>
      <q-item-section>
        <template v-if="acordo.aviso === 'marcado'">
          <q-item-label class="text-red-8">
            Marcado "Tem acordo de banco de horas" sem o acordo 5x2 assinado
          </q-item-label>
          <q-item-label caption>
            O ponto já usa o banco de horas.
            {{ acordo.situacao === 'pendente' ? 'Espere a assinatura' : 'Emita o acordo' }}
            ou desligue a marcação no cadastro.
          </q-item-label>
        </template>
        <template v-else>
          <q-item-label class="text-red-8">
            Acordo 5x2 assinado, mas "Tem acordo de banco de horas" desligado
          </q-item-label>
          <q-item-label caption>
            O ponto não usa o banco de horas. Ligue a marcação no cadastro.
          </q-item-label>
        </template>
      </q-item-section>
    </q-item>

    <dialog-qr-assinatura v-model="qr" />
  </template>
</template>
