<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { abrirPdf } from '@components/abrirPdf'
import { formataData } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import { confirmarRosto } from '@components/midia/confirmarRosto'
import { api } from 'src/services/api'
import { pontoStore } from 'stores/ponto'
import MgQuadroAssinatura from '@components/MgQuadroAssinatura.vue'

// Ciente do espelho do ponto (TASK-312): o colaborador confere o espelho do período
// fechado e assina com o dedo, como no ciente da escala. Só o próprio colaborador
// assina, no login dele, e quem tem rosto marcado confirma com a selfie antes
// (TASK-320). O gerente e o RH veem, sem o quadro.

const props = defineProps({
  codpontociente: { type: Number, default: null },
})
const dialog = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['assinou'])

const $q = useQuasar()
const sPonto = pontoStore()

const ciente = ref(null)
const quadro = ref(null)
const vazio = ref(true)

watch(dialog, async (aberto) => {
  if (!aberto || !props.codpontociente) return
  ciente.value = null
  vazio.value = true
  ciente.value = await sPonto.ciente(props.codpontociente)
})

const verEspelho = () => {
  const c = ciente.value
  abrirPdf(
    api,
    `v1/ponto/periodo/${c.codperiodo}/colaborador/${c.codcolaborador}/espelho`,
    {},
    {
      title: c.descricao,
    },
  )
}

const assinar = async () => {
  try {
    if (!(await confirmarRosto('ponto-ciente'))) return
  } catch (e) {
    $q.notify({ color: 'red-5', message: extrairErro(e, 'Não consegui pedir a selfie.') })
    return
  }
  const ret = await sPonto.assinarCiente(props.codpontociente, quadro.value.svg())
  if (ret) {
    dialog.value = false
    emit('assinou', ret)
  }
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw">
      <q-item-label header class="text-h6">Ciente do espelho do ponto</q-item-label>
      <q-separator inset />

      <div v-if="!ciente" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>

      <div v-else class="col scroll">
        <q-list>
          <q-item>
            <q-item-section avatar>
              <q-icon name="person" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ ciente.nome }}</q-item-label>
              <q-item-label caption>Colaborador</q-item-label>
            </q-item-section>
          </q-item>
          <q-item clickable @click="verEspelho()">
            <q-item-section avatar>
              <q-icon name="print" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ ciente.descricao }}</q-item-label>
              <q-item-label caption>Toque para ver o espelho antes de assinar</q-item-label>
            </q-item-section>
          </q-item>
        </q-list>

        <q-card-section v-if="ciente.assinado">
          <div class="text-caption text-grey-7">
            Assinado em {{ formataData(ciente.assinado) }} às
            {{ ciente.assinado.substring(11, 16) }}
          </div>
          <!-- eslint-disable-next-line vue/no-v-html -->
          <div class="rounded-borders bg-grey-1 q-mt-sm" v-html="ciente.assinatura" />
          <div v-if="ciente.rosto" class="text-caption text-grey-7 q-mt-sm">
            {{ ciente.rosto }}
          </div>
        </q-card-section>

        <q-card-section v-else-if="ciente.podeassinar">
          <MgQuadroAssinatura ref="quadro" v-model:vazio="vazio" />
        </q-card-section>

        <q-card-section v-else class="text-grey-7">
          Só {{ ciente.nome }} assina o ciente, entrando com o usuário dele.
        </q-card-section>
      </div>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
        <q-btn
          v-if="ciente?.podeassinar"
          flat
          label="Assinar"
          :disable="vazio || sPonto.salvando"
          :loading="sPonto.salvando"
          @click="assinar()"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
