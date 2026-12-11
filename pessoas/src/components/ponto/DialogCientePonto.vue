<script setup>
import { ref, watch } from 'vue'
import { abrirPdf } from '@components/abrirPdf'
import { formataData } from '@components/formatters'
import { api } from 'src/services/api'
import { pontoStore } from 'stores/ponto'
import QuadroAssinatura from 'components/escala/QuadroAssinatura.vue'

// Ciente do espelho do ponto (TASK-312): o colaborador confere o espelho do mês
// fechado e assina com o dedo, como no ciente da escala. meu: quem assina é quem
// está logado (Minha escala); senão, ele assina no celular do gerente.

const props = defineProps({
  codpontociente: { type: Number, default: null },
  meu: { type: Boolean, default: false },
})
const dialog = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['assinou'])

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
  const url = props.meu
    ? `v1/ponto/meu/${c.ano}/${c.mes}/espelho`
    : `v1/ponto/${c.ano}/${c.mes}/colaborador/${c.codcolaborador}/espelho`
  abrirPdf(api, url, {}, { title: c.descricao })
}

const assinar = async () => {
  const ret = await sPonto.assinarCiente(props.codpontociente, quadro.value.svg())
  if (ret) {
    dialog.value = false
    emit('assinou', ret)
  }
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-item-label header class="text-h6">Ciente do espelho do ponto</q-item-label>
      <q-separator inset />

      <div v-if="!ciente" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>

      <template v-else>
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
        </q-card-section>

        <q-card-section v-else>
          <QuadroAssinatura ref="quadro" v-model:vazio="vazio" />
        </q-card-section>
      </template>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
        <q-btn
          v-if="ciente && !ciente.assinado"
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
