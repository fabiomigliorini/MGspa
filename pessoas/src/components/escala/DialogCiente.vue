<script setup>
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { escalaStore } from 'stores/escala'
import { formataData, formataTimestamp } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import { confirmarRosto } from '@components/midia/confirmarRosto'
import { textoRetrato } from 'src/utils/escala'
import MgQuadroAssinatura from '@components/MgQuadroAssinatura.vue'
import DiasDaSemana from 'components/escala/DiasDaSemana.vue'

// Ciente da escala (doc-10): o colaborador confere a semana publicada, ou o que
// mudou nela, e assina com o dedo. A assinatura vai como SVG.
// Aberta num ciente que falta, a janela traz tudo o que falta àquela pessoa, uma
// semana embaixo da outra, e uma assinatura só vale para todos. Aberta num
// ciente assinado, mostra ele e a assinatura.
// Só o próprio colaborador assina, no login dele, e quem tem rosto marcado confirma
// com a selfie antes (TASK-320). O gerente e o RH veem o que falta, sem o quadro.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codescalaciente: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue', 'assinou'])

const $q = useQuasar()
const sEscala = escalaStore()

const cientes = ref(null)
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
    cientes.value = null
    vazio.value = true
    // não carregou: a loja já avisou o erro, a janela fecha em vez de girar para
    // sempre ou mostrar só parte do que falta
    const ciente = await sEscala.ciente(props.codescalaciente)
    if (!ciente) {
      aberto.value = false
      return
    }
    if (ciente.assinado) {
      cientes.value = [ciente]
      return
    }
    const lista = await sEscala.cientesDoColaborador(ciente.codcolaborador)
    if (!lista) {
      aberto.value = false
      return
    }
    cientes.value = lista
  },
)

const pendentes = computed(() => (cientes.value || []).filter((c) => !c.assinado))

const assinado = computed(() => (cientes.value?.[0]?.assinado ? cientes.value[0] : null))

// a API diz se quem está logado é o colaborador do ciente
const podeAssinar = computed(
  () => pendentes.value.length > 0 && pendentes.value.every((c) => c.podeassinar),
)

const assinar = async () => {
  try {
    if (!(await confirmarRosto('escala-ciente'))) return
  } catch (e) {
    $q.notify({ color: 'red-5', message: extrairErro(e, 'Não consegui pedir a selfie.') })
    return
  }
  const ret = await sEscala.assinar(
    pendentes.value.map((c) => c.codescalaciente),
    quadro.value.svg(),
  )
  if (ret) {
    aberto.value = false
    emit('assinou', ret)
  }
}
</script>

<template>
  <q-dialog v-model="aberto" :maximized="$q.screen.lt.sm">
    <q-card
      flat
      class="column no-wrap"
      :style="$q.screen.lt.sm ? '' : 'width: 600px; max-width: 95vw; max-height: 90vh'"
    >
      <q-item-label header class="text-h6">Ciente da escala</q-item-label>
      <q-separator inset />

      <div v-if="!cientes" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>

      <div v-else class="col scroll">
        <q-item v-if="cientes.length">
          <q-item-section avatar>
            <q-icon name="person" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ cientes[0].nome }}</q-item-label>
            <q-item-label caption>
              <template v-if="assinado">Semana de {{ assinado.periodo }}</template>
              <template v-else-if="pendentes.length === 1">1 ciente para assinar</template>
              <template v-else>{{ pendentes.length }} cientes para assinar</template>
            </q-item-label>
          </q-item-section>
        </q-item>

        <div v-if="!cientes.length" class="q-pa-md text-grey-7">Nada para assinar.</div>

        <!-- UMA SEMANA EMBAIXO DA OUTRA -->
        <q-card v-for="c in cientes" :key="c.codescalaciente" bordered flat class="q-mx-md q-mb-md">
          <q-item-label header>Semana de {{ c.periodo }}</q-item-label>
          <q-item>
            <q-item-section avatar>
              <q-icon name="info" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label style="white-space: pre-line">{{ c.descricao }}</q-item-label>
              <q-item-label caption>O que está assinando</q-item-label>
            </q-item-section>
          </q-item>
          <q-item v-for="(a, i) in c.alteracoes" :key="i">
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
          <q-separator />
          <DiasDaSemana :dias="c.dias" />
        </q-card>

        <q-card-section v-if="assinado">
          <div class="text-caption text-grey-7">
            Assinado em {{ formataData(assinado.assinado) }} às
            {{ assinado.assinado.substring(11, 16) }}
          </div>
          <!-- eslint-disable-next-line vue/no-v-html -->
          <div class="rounded-borders bg-grey-1 q-mt-sm" v-html="assinado.assinatura" />
          <div v-if="assinado.rosto" class="text-caption text-grey-7 q-mt-sm">
            {{ assinado.rosto }}
          </div>
        </q-card-section>

        <q-card-section v-else-if="podeAssinar">
          <div v-if="pendentes.length > 1" class="text-caption text-grey-7 q-mb-sm">
            A assinatura vale para os {{ pendentes.length }} cientes acima.
          </div>
          <MgQuadroAssinatura ref="quadro" v-model:vazio="vazio" />
        </q-card-section>

        <q-card-section v-else-if="pendentes.length" class="text-grey-7">
          Só {{ cientes[0].nome }} assina o ciente, entrando com o usuário dele.
        </q-card-section>
      </div>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
        <q-btn
          v-if="podeAssinar"
          flat
          :label="pendentes.length === 1 ? 'Assinar' : `Assinar os ${pendentes.length}`"
          :disable="vazio || sEscala.salvando"
          :loading="sEscala.salvando"
          @click="assinar()"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
