<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useDialogPluginComponent } from 'quasar'
import { api } from 'src/services/api'
import { temCamera } from '@components/midia/camera.js'
import MgDesafioRosto from '@components/midia/MgDesafioRosto.vue'

// Janela da confirmação com selfie (TASK-320), aberta pelo confirmarRosto() quando a operação
// precisa da selfie. Abre a câmera deste aparelho; sem câmera, mostra o QR code direto, e
// sempre há o botão para passar ao QR code: qualquer celular lê, sem login, e a janela segue
// sozinha quando o celular confirmar. O código vale uma vez só, por 2 minutos.
const props = defineProps({
  operacao: { type: String, required: true },
  // o que a API devolveu ao pedir: o código, os gestos e o QR code
  pedido: { type: Object, required: true },
})

defineEmits([...useDialogPluginComponent.emits])
const { dialogRef, onDialogHide, onDialogOK, onDialogCancel } = useDialogPluginComponent()

const atual = ref(props.pedido)
// camera | qr
const modo = ref(null)
const comCamera = ref(false)
const situacao = ref(props.pedido.situacao)
const mensagem = ref(null)
const segundos = ref(props.pedido.segundos)
const renovando = ref(false)

let timerSituacao = null
let timerRelogio = null
let aberta = true

const formataTempo = (s) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`

const pararQr = () => {
  clearTimeout(timerSituacao)
  clearInterval(timerRelogio)
}

// o computador acompanha o celular: pergunta à API de 2 em 2 segundos
const acompanhar = async () => {
  if (!aberta || modo.value !== 'qr' || situacao.value !== 'aguardando') return
  try {
    const { data } = await api.get(`v1/rosto/confirmacao/${atual.value.codigo}`)
    if (!aberta) return
    situacao.value = data.situacao
    mensagem.value = data.mensagem
    segundos.value = data.segundos
    if (data.situacao === 'confirmado') {
      onDialogOK()
      return
    }
  } catch {
    // a internet oscilou: tenta de novo no próximo
  }
  if (situacao.value === 'aguardando') timerSituacao = setTimeout(acompanhar, 2000)
}

const usarQr = () => {
  pararQr()
  modo.value = 'qr'
  timerRelogio = setInterval(() => {
    if (segundos.value > 0) segundos.value--
    if (segundos.value <= 0 && situacao.value === 'aguardando') situacao.value = 'vencido'
  }, 1000)
  acompanhar()
}

const usarCamera = () => {
  pararQr()
  modo.value = 'camera'
}

// outro código: o anterior venceu, ou passou das tentativas
const renovar = async () => {
  if (renovando.value) return
  renovando.value = true
  try {
    const { data } = await api.post('v1/rosto/confirmacao', { operacao: props.operacao })
    if (!aberta) return
    if (!data.necessaria) {
      onDialogOK()
      return
    }
    atual.value = data
    situacao.value = data.situacao
    segundos.value = data.segundos
    mensagem.value = null
    if (modo.value === 'qr') usarQr()
  } catch (e) {
    situacao.value = 'erro'
    mensagem.value = e?.response?.data?.message || 'Não consegui gerar outro código.'
  } finally {
    renovando.value = false
  }
}

onMounted(async () => {
  comCamera.value = await temCamera()
  if (comCamera.value) usarCamera()
  else usarQr()
})

onBeforeUnmount(() => {
  aberta = false
  pararQr()
})
</script>

<template>
  <q-dialog ref="dialogRef" @hide="onDialogHide">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 95vw">
      <q-item-label header class="text-h6">Confirme com uma selfie</q-item-label>
      <q-separator inset />

      <div class="col scroll">
        <q-card-section v-if="modo === 'camera'">
          <MgDesafioRosto
            :codigo="atual.codigo"
            :gestos="atual.gestos"
            @confirmou="onDialogOK()"
            @vencido="renovar()"
          />
        </q-card-section>

        <q-card-section v-else-if="modo === 'qr'" class="column items-center q-gutter-y-md">
          <template v-if="situacao === 'aguardando'">
            <img :src="atual.qrcode" alt="QR code" style="width: 240px; height: 240px" />
            <div class="text-center">
              Leia o QR code com a câmera de qualquer celular e siga os passos na tela dele.
            </div>
            <div class="text-caption text-grey-7">
              Esperando o celular · vale por {{ formataTempo(segundos) }}
            </div>
          </template>
          <template v-else>
            <q-icon name="error" color="red-5" size="48px" />
            <div class="text-center">
              {{ mensagem || (situacao === 'vencido' ? 'O código venceu.' : 'Não deu certo.') }}
            </div>
            <q-btn
              flat
              color="primary"
              label="Gerar outro código"
              :loading="renovando"
              @click="renovar()"
            />
          </template>
        </q-card-section>

        <div v-else class="q-pa-lg flex flex-center">
          <q-spinner color="primary" size="32px" />
        </div>
      </div>

      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Cancelar" color="grey-8" tabindex="-1" @click="onDialogCancel()" />
        <q-btn
          v-if="modo === 'camera'"
          flat
          color="primary"
          icon="qr_code_2"
          label="Usar o celular"
          @click="usarQr()"
        />
        <q-btn
          v-else-if="modo === 'qr' && comCamera"
          flat
          color="primary"
          icon="photo_camera"
          label="Usar a câmera daqui"
          @click="usarCamera()"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
