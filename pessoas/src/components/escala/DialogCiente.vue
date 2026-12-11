<script setup>
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { formataData, formataTimestamp } from '@components/formatters'
import { textoRetrato } from 'src/utils/escala'
import QuadroAssinatura from 'components/escala/QuadroAssinatura.vue'

// Ciente da escala (doc-10): o colaborador confere a semana publicada, ou o que
// mudou nela, e assina com o dedo. A assinatura vai como SVG.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codescalaciente: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue', 'assinou'])

const sEscala = escalaStore()

const ciente = ref(null)
const quadro = ref(null)
const vazio = ref(true)

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

watch(
  () => props.modelValue,
  async (v) => {
    if (!v || !props.codescalaciente) return
    ciente.value = null
    vazio.value = true
    ciente.value = await sEscala.ciente(props.codescalaciente)
  },
)

const assinar = async () => {
  const ret = await sEscala.assinar(props.codescalaciente, quadro.value.svg())
  if (ret) {
    aberto.value = false
    emit('assinou', ret)
  }
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-item-label header class="text-h6">Ciente da escala</q-item-label>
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
              <q-item-label caption>{{ ciente.periodo }}</q-item-label>
            </q-item-section>
          </q-item>
          <q-item>
            <q-item-section avatar>
              <q-icon name="info" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label style="white-space: pre-line">{{ ciente.descricao }}</q-item-label>
              <q-item-label caption>O que está assinando</q-item-label>
            </q-item-section>
          </q-item>
          <q-item v-for="(a, i) in ciente.alteracoes" :key="i">
            <q-item-section avatar>
              <q-icon :name="a.troca ? 'swap_horiz' : 'edit'" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ a.texto }}</q-item-label>
              <q-item-label caption>
                Antes: {{ a.antestexto || textoRetrato(a.antes) }}
                <template v-if="a.troca">· troca com {{ a.troca }}</template>
                <template v-if="a.motivo"> · motivo: {{ a.motivo }}</template>
                · {{ a.usuario }}, {{ formataTimestamp(a.criacao) }}
              </q-item-label>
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
          :disable="vazio || sEscala.salvando"
          :loading="sEscala.salvando"
          @click="assinar()"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
