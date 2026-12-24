<script setup>
import MgInput from '@components/MgInput.vue'
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { pontoStore } from 'stores/ponto'
import { formataData, formataTimestamp } from '@components/formatters'
import { somaDias } from '@components/utils/datas'
import { nomeBatida } from 'src/utils/ponto'

// Uma batida do dia, por cima da janela do dia (TASK-336). Tocar na batida abre os
// detalhes: a origem (do relógio, do dispositivo ou incluída à mão), o equipamento e o
// NSR, quem incluiu ou mexeu, e como ela entra na conta. Embaixo, o que o RH faz com ela:
// a incluída à mão já vem no formulário para alterar, com o Excluir; a automática só se
// exclui com o motivo, e a original fica guardada (sai da conta). Sem batida, inclui.
// O RH também passa a batida para o dia dela ou o anterior (o dia do ponto, TASK-339).
// Cada ação grava na hora.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codcolaborador: { type: Number, default: null },
  data: { type: String, default: null },
  // null: incluir uma batida nova
  batida: { type: Object, default: null },
  // o RH mexe na batida; os outros só veem
  pode: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'gravou'])

const $q = useQuasar()
const sPonto = pontoStore()

const form = ref({ hora: null, motivo: null })

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const b = computed(() => props.batida)
const incluir = computed(() => !b.value)
const manual = computed(() => b.value?.origem === 'I')
const tratada = computed(() => !!b.value && !manual.value && b.value.forcada !== null)
const repetida = computed(() => !!b.value && !manual.value && !tratada.value && !!b.value.repetida)
const automatica = computed(() => !!b.value && !manual.value && !tratada.value && !repetida.value)

watch(
  () => props.modelValue,
  (v) => {
    if (!v) return
    form.value = manual.value
      ? { hora: b.value.hora, motivo: b.value.motivo }
      : { hora: null, motivo: null }
  },
)

const titulo = computed(() => (incluir.value ? 'Incluir batida' : `Batida das ${b.value.hora}`))

const legenda = computed(() => {
  if (incluir.value) {
    return 'Entra na ordem do horário e as outras se reorganizam. O colaborador dá o ciente no espelho'
  }
  return b.value.tipo === 'D' ? 'Fora da conta' : nomeBatida(b.value)
})

const textoOrigem = computed(() => {
  if (manual.value) return 'Manual, incluída à mão'
  if (b.value?.origem === 'P') return 'Automática, do dispositivo'
  return 'Automática, do relógio'
})

const iconeOrigem = computed(() => {
  if (manual.value) return 'edit'
  if (b.value?.origem === 'P') return 'smartphone'
  return 'fingerprint'
})

// repetida, desconsiderada por alguém ou escolhida entre as repetidas
const textoConta = computed(() => {
  const x = b.value
  if (x.repetida && x.forcada === null) return 'Repetida: fica de fora sozinha'
  if (x.forcada === true) {
    return `Desconsiderada por ${x.usuariotratamento || '—'} em ${formataTimestamp(x.tratamento)}`
  }
  if (x.forcada === false) {
    return `Vale esta, escolhida por ${x.usuariotratamento || '—'} em ${formataTimestamp(x.tratamento)}`
  }
  return 'Na conta do dia'
})

// Antes das 5h é a madrugada seguinte, que ainda conta neste dia
const batidaDaHora = (h) => (h < '05:00' ? `${somaDias(props.data, 1)} ${h}` : `${props.data} ${h}`)

// o outro dia em que a batida pode contar: o dela ou o anterior
const outroDia = computed(() => {
  if (!b.value) return null
  const doDia = b.value.batida.slice(0, 10)
  return props.data === doDia ? somaDias(doDia, -1) : doDia
})

const fechar = () => {
  emit('gravou')
  aberto.value = false
}

// incluir a nova, alterar a manual ou tirar da conta a automática
const gravar = async () => {
  let ret
  if (incluir.value) {
    ret = await sPonto.incluirBatida(
      props.codcolaborador,
      batidaDaHora(form.value.hora),
      form.value.motivo,
    )
  } else if (manual.value) {
    ret = await sPonto.alterarBatida(
      b.value.codbatida,
      batidaDaHora(form.value.hora),
      form.value.motivo,
    )
  } else {
    ret = await sPonto.tratarBatida(b.value.codbatida, true, form.value.motivo)
  }
  if (ret) fechar()
}

const excluirManual = () => {
  $q.dialog({
    title: 'Excluir batida',
    message: `Excluir a batida das ${b.value.hora}, incluída por ${b.value.usuariocriacao || '—'}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sPonto.excluirBatida(b.value.codbatida)) fechar()
  })
}

const mudarDia = async () => {
  if (await sPonto.mudarDiaBatida(b.value.codbatida, outroDia.value)) fechar()
}

// entre as repetidas, vale esta; ou volta à escolha automática
const valeEsta = async () => {
  if (await sPonto.tratarBatida(b.value.codbatida, false)) fechar()
}
const automaticamente = async () => {
  if (await sPonto.tratarBatida(b.value.codbatida, null)) fechar()
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const horaValida = (v) => /^([01]\d|2[0-3]):[0-5]\d$/.test(v || '') || 'Hora inválida'
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="gravar()">
        <q-item-label header class="text-h6 q-pb-none">{{ titulo }}</q-item-label>
        <div class="text-caption text-grey-7 q-px-md q-pb-sm">{{ legenda }}</div>
        <q-separator inset />

        <div class="col scroll">
          <!-- OS DETALHES DA BATIDA -->
          <q-list v-if="b">
            <q-item>
              <q-item-section avatar>
                <q-icon name="schedule" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ formataTimestamp(b.batida) }}</q-item-label>
                <q-item-label caption>
                  Data e hora
                  <template v-if="b.min >= 1440">· madrugada seguinte, conta neste dia</template>
                </q-item-label>
              </q-item-section>
            </q-item>

            <q-item>
              <q-item-section avatar>
                <q-icon name="event" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ formataData(data) }}</q-item-label>
                <q-item-label caption>
                  Dia do ponto
                  <template v-if="b.outrodia">· passada para este dia</template>
                </q-item-label>
              </q-item-section>
              <q-item-section v-if="pode" side>
                <q-btn
                  flat
                  dense
                  no-caps
                  color="primary"
                  :label="`Passar para ${formataData(outroDia, 0)}`"
                  :disable="sPonto.salvando"
                  @click="mudarDia()"
                />
              </q-item-section>
            </q-item>

            <q-item>
              <q-item-section avatar>
                <q-icon :name="iconeOrigem" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ textoOrigem }}</q-item-label>
                <q-item-label caption>Origem</q-item-label>
              </q-item-section>
            </q-item>

            <q-item v-if="manual">
              <q-item-section avatar>
                <q-icon name="person" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ b.usuariocriacao || '—' }}</q-item-label>
                <q-item-label caption>Incluída em {{ formataTimestamp(b.criacao) }}</q-item-label>
              </q-item-section>
            </q-item>
            <q-item v-else>
              <q-item-section avatar>
                <q-icon name="router" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ b.relogio || '—' }}</q-item-label>
                <q-item-label caption>
                  {{ b.origem === 'P' ? 'Dispositivo' : 'Relógio' }}
                  <template v-if="b.nsr !== null">· NSR {{ b.nsr }}</template>
                </q-item-label>
              </q-item-section>
            </q-item>

            <!-- bateu com usuário e senha e o RH ainda não conferiu: o link para a conferência -->
            <q-item v-if="pode && b.aconferir" :to="{ name: 'pontoOcorrencias' }">
              <q-item-section avatar>
                <q-icon name="help" color="orange-8" />
              </q-item-section>
              <q-item-section>
                <q-item-label>A conferir</q-item-label>
                <q-item-label caption
                  >Batida com usuário e senha · Ocorrências do Ponto</q-item-label
                >
              </q-item-section>
              <q-item-section side>
                <q-icon name="chevron_right" color="grey-6" />
              </q-item-section>
            </q-item>

            <q-item v-if="manual && !pode">
              <q-item-section avatar>
                <q-icon name="notes" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ b.motivo || '—' }}</q-item-label>
                <q-item-label caption>Motivo</q-item-label>
              </q-item-section>
            </q-item>

            <q-item v-if="!manual">
              <q-item-section avatar>
                <q-icon
                  :name="b.tipo === 'D' ? 'remove_circle_outline' : 'check_circle_outline'"
                  color="grey-6"
                />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ textoConta }}</q-item-label>
                <q-item-label caption>
                  Na conta
                  <template v-if="b.forcada === true && b.motivo">
                    · motivo: {{ b.motivo }}
                  </template>
                </q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
          <q-separator v-if="b && pode && (manual || automatica)" inset />

          <!-- INCLUIR, OU ALTERAR A MANUAL -->
          <q-card-section v-if="pode && (incluir || manual)">
            <div class="row q-col-gutter-md">
              <div class="col-4">
                <MgInput
                  v-model="form.hora"
                  label="Hora"
                  mask="##:##"
                  autofocus
                  :rules="[obrigatorio, horaValida]"
                />
              </div>
              <div class="col-8">
                <MgInput
                  v-model="form.motivo"
                  label="Motivo"
                  maxlength="150"
                  :rules="[obrigatorio]"
                />
              </div>
              <div class="col-12 text-caption text-grey-7">
                Antes das 05:00 é a madrugada seguinte, que conta neste dia
              </div>
            </div>
          </q-card-section>

          <!-- EXCLUIR A AUTOMÁTICA: a original fica guardada, só sai da conta -->
          <q-card-section v-else-if="pode && automatica">
            <MgInput
              v-model="form.motivo"
              label="Motivo para excluir"
              maxlength="150"
              hint="A batida original fica guardada: só sai da conta do dia"
              :rules="[obrigatorio]"
            />
          </q-card-section>
        </div>

        <q-separator inset />
        <q-card-actions>
          <template v-if="pode">
            <q-btn
              v-if="manual"
              flat
              label="Excluir"
              color="red-5"
              :disable="sPonto.salvando"
              @click="excluirManual()"
            />
            <q-btn
              v-else-if="repetida"
              flat
              label="Vale esta"
              color="primary"
              :disable="sPonto.salvando"
              @click="valeEsta()"
            />
            <q-btn
              v-else-if="tratada"
              flat
              :label="b.forcada ? 'Voltar a considerar' : 'Voltar à escolha automática'"
              color="primary"
              :disable="sPonto.salvando"
              @click="automaticamente()"
            />
          </template>
          <q-space />
          <q-btn
            flat
            :label="pode && (incluir || manual || automatica) ? 'Voltar' : 'Fechar'"
            color="grey-8"
            tabindex="-1"
            v-close-popup
          />
          <q-btn
            v-if="pode && (incluir || manual || automatica)"
            flat
            type="submit"
            :label="automatica ? 'Excluir' : manual ? 'Salvar' : 'Incluir'"
            :color="automatica ? 'red-5' : 'primary'"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
