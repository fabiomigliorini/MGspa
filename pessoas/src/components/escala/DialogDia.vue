<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectUnidadeNegocio from '@components/MgSelectUnidadeNegocio.vue'
import MgSelectSetor from '@components/MgSelectSetor.vue'
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { pontoStore } from 'stores/ponto'
import { formataData, formataDiaSemana, formataTimestamp } from '@components/formatters'
import { paraDate } from '@components/utils/datas'
import { nomeCurto, textoHorario, textoRetrato } from 'src/utils/escala'
import EditorHorario from 'components/escala/EditorHorario.vue'
import DialogCiente from 'components/escala/DialogCiente.vue'

// O dia de um colaborador na escala (doc-10): o que está marcado, o que mudou,
// o ciente e, depois da data, se tirou a folga. Daqui se altera o dia e se
// troca a folga com um colega.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codcolaborador: { type: Number, default: null },
  data: { type: String, default: null },
})
const emit = defineEmits(['update:modelValue', 'alterou'])

const sEscala = escalaStore()
const sPonto = pontoStore()

const det = ref(null)
const modo = ref('ver')
const model = ref({})
const troca = ref({ codcolaboradortroca: null, motivo: '' })
const dialogCiente = ref(false)

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const carregar = async () => {
  det.value = await sEscala.detalheDia(props.codcolaborador, props.data)
}

watch(
  () => props.modelValue,
  (v) => {
    if (!v) return
    det.value = null
    modo.value = 'ver'
    carregar()
  },
)

const titulo = computed(() => {
  if (!det.value) return ''
  const d = det.value.data
  return `${nomeCurto(det.value.nome)} · ${formataDiaSemana(d, false)}, ${formataData(d, 0)}`
})

const publicada = computed(() => det.value?.semana?.status === 'P')

const domingo = computed(() => det.value && paraDate(det.value.data).getDay() === 0)

const textoDoDia = computed(() => {
  const d = det.value?.dia
  if (!d) return 'Sem escala neste dia'
  if (d.tipo === 'F') return 'Folga'
  if (d.tipo === 'H') return 'Feriado'
  const fora =
    d.codunidadenegocio && d.codunidadenegocio !== det.value.codunidadenegocio
      ? ' · em outra unidade'
      : d.codsetor && d.codsetor !== det.value.codsetor
        ? ' · em outro setor'
        : ''
  return (textoHorario(d.horario) || 'Trabalho') + fora
})

const ultimaAntecedencia = computed(() => {
  const a = det.value?.alteracoes?.[0]
  return a && a.antecedencia !== null && a.antecedencia < 10 ? a.antecedencia : null
})

const podeTrocar = computed(
  () => det.value?.podeeditar && det.value?.dia?.tipo === 'F' && !domingo.value,
)

// Tirou/Não tirou é da folga de segunda a sábado; o domingo é fixo.
const podeConfirmar = computed(
  () =>
    det.value?.podeeditar && det.value?.dia?.tipo === 'F' && det.value?.passou && !domingo.value,
)

// Batidas do relógio no dia (TASK-309)
const textoRelogios = computed(() => {
  const r = det.value?.batidas?.relogios || []
  return (r.length > 1 ? 'relógios ' : 'relógio ') + r.join(' e ')
})

const folgaComBatida = computed(() => det.value?.dia?.tipo === 'F' && !!det.value?.batidas)

const batidaImpar = computed(
  () => det.value?.passou && (det.value?.batidas?.horas.length || 0) % 2 === 1,
)

// --- alterar o dia ---

const opcoesTipo = [
  { value: 'T', label: 'Trabalha' },
  { value: 'F', label: 'Folga' },
  { value: 'H', label: 'Feriado' },
]

const editar = () => {
  const d = det.value.dia
  model.value = {
    tipo: d?.tipo || 'T',
    horario: (d?.horario?.length ? d.horario : det.value.padrao || []).map((t) => [...t]),
    outroLugar:
      !!d &&
      ((d.codunidadenegocio && d.codunidadenegocio !== det.value.codunidadenegocio) ||
        (d.codsetor && d.codsetor !== det.value.codsetor)),
    codunidadenegocio: d?.codunidadenegocio || det.value.codunidadenegocio,
    codsetor: d?.codsetor || det.value.codsetor,
    motivo: '',
  }
  modo.value = 'editar'
}

const usarPadrao = () => {
  model.value.horario = (det.value.padrao || []).map((t) => [...t])
}

const salvar = async () => {
  const ret = await sEscala.salvarDia({
    codcolaborador: props.codcolaborador,
    data: props.data,
    tipo: model.value.tipo,
    horario: model.value.tipo === 'T' ? model.value.horario : null,
    codunidadenegocio: model.value.outroLugar ? model.value.codunidadenegocio : null,
    codsetor: model.value.outroLugar ? model.value.codsetor : null,
    motivo: model.value.motivo || null,
  })
  if (ret) {
    emit('alterou')
    await carregar()
    modo.value = 'ver'
  }
}

// --- trocar a folga ---

const opcoesColegas = computed(() =>
  (det.value?.colegas || []).map((c) => ({
    value: c.codcolaborador,
    label: c.nome,
    caption: c.folga ? `folga ${c.texto}` : 'sem folga de segunda a sábado',
    disable: !c.folga || c.folga === props.data,
  })),
)

const trocar = () => {
  troca.value = { codcolaboradortroca: null, motivo: '' }
  modo.value = 'trocar'
}

const salvarTroca = async () => {
  const ret = await sEscala.trocar({
    codcolaborador: props.codcolaborador,
    data: props.data,
    codcolaboradortroca: troca.value.codcolaboradortroca,
    motivo: troca.value.motivo,
  })
  if (ret) {
    emit('alterou')
    await carregar()
    modo.value = 'ver'
  }
}

// --- tirou a folga? ---

const confirmar = async (confirmada) => {
  const ret =
    confirmada === null
      ? await sEscala.desconfirmar(det.value.dia.codescaladia)
      : await sEscala.confirmar(det.value.dia.codescaladia, confirmada)
  if (ret) {
    emit('alterou')
    carregar()
  }
}

// --- Paga ou Folga no domingo e no feriado trabalhados (TASK-312) ---

const comp = computed(() => det.value?.compensacao || {})

// Trabalhou no domingo ou feriado: escalado para trabalhar ou bateu ponto
const pedeCompensacao = computed(
  () =>
    !!det.value?.dia &&
    !!comp.value.descanso &&
    (det.value.dia.tipo === 'T' || !!det.value.batidas),
)

const textoCompensacao = computed(() => {
  const c = comp.value
  if (c.compensacao === 'P') {
    return c.descanso === 'o feriado' ? 'Paga em dobro' : 'Paga com 110%'
  }
  if (c.compensacao === 'F') return 'Folga a mais'
  return `Trabalhou ${c.descanso}: Paga ou Folga?`
})

const legendaCompensacao = computed(() => {
  const c = comp.value
  if (c.compensacao === 'F') {
    return c.compensadapor
      ? `Compensada na folga de ${formataData(c.compensadapor, 0)}`
      : `A folga a mais vem até ${formataData(c.prazo, 0)}`
  }
  if (c.compensacao === 'P') return 'Todas as horas do dia na folha, nada no banco'
  return 'O ponto espera a decisão para fechar o mês'
})

const marcarCompensacao = async (c) => {
  if (await sPonto.compensacao(det.value.dia.codescaladia, c)) {
    emit('alterou')
    carregar()
  }
}

// Na folga: qual domingo ou feriado trabalhado ela compensa
const marcarCompensada = async (cod) => {
  if (await sPonto.compensada(det.value.dia.codescaladia, cod)) {
    emit('alterou')
    carregar()
  }
}

const textoDescanso = (o) =>
  `${o.descanso === 'o feriado' ? 'feriado' : 'domingo'} ${formataData(o.data, 0)}`

const assinou = () => {
  emit('alterou')
  carregar()
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const motivoPublicada = (v) =>
  !publicada.value || !!v || 'A semana já foi publicada: informe o motivo'
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat :style="`width: ${modo === 'editar' ? 600 : 400}px; max-width: 95vw`">
      <q-item-label header class="text-h6 ellipsis">{{ titulo }}</q-item-label>
      <q-separator inset />

      <div v-if="!det" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>

      <!-- VER -->
      <template v-else-if="modo === 'ver'">
        <q-list>
          <q-item v-if="det.afastamento">
            <q-item-section avatar>
              <q-icon name="healing" color="purple-5" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ det.afastamento }}</q-item-label>
              <q-item-label caption>Afastado neste dia</q-item-label>
            </q-item-section>
          </q-item>

          <q-item>
            <q-item-section avatar>
              <q-icon name="schedule" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ textoDoDia }}</q-item-label>
              <q-item-label caption>
                <template v-if="det.semana">
                  {{ publicada ? 'Semana publicada' : 'Rascunho' }} ·
                </template>
                <template v-if="det.padrao?.length">
                  o padrão é {{ textoHorario(det.padrao) }}
                </template>
                <template v-else>sem horário padrão</template>
              </q-item-label>
            </q-item-section>
          </q-item>

          <q-item v-if="folgaComBatida">
            <q-item-section avatar>
              <q-icon name="warning" color="orange-8" />
            </q-item-section>
            <q-item-section>
              <q-item-label>Bateu ponto na folga: {{ det.batidas.horas.join(' · ') }}</q-item-label>
              <q-item-label caption>
                No {{ textoRelogios }}
                <template v-if="podeConfirmar && det.dia.confirmada === null">
                  · confirme se tirou a folga
                </template>
              </q-item-label>
            </q-item-section>
          </q-item>
          <q-item v-else-if="det.batidas">
            <q-item-section avatar>
              <q-icon
                :name="batidaImpar ? 'warning' : 'fingerprint'"
                :color="batidaImpar ? 'orange-8' : 'grey-6'"
              />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ det.batidas.horas.join(' · ') }}</q-item-label>
              <q-item-label caption>
                Batidas no {{ textoRelogios }}
                <template v-if="batidaImpar">· número ímpar, falta uma entrada ou saída</template>
              </q-item-label>
            </q-item-section>
          </q-item>

          <q-item v-if="det.dia?.motivo">
            <q-item-section avatar>
              <q-icon name="notes" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ det.dia.motivo }}</q-item-label>
              <q-item-label caption>Motivo</q-item-label>
            </q-item-section>
          </q-item>

          <q-item v-if="ultimaAntecedencia !== null">
            <q-item-section avatar>
              <q-icon name="warning" color="orange-8" />
            </q-item-section>
            <q-item-section>
              <q-item-label>
                Alterado com {{ ultimaAntecedencia }}
                {{ ultimaAntecedencia === 1 ? 'dia' : 'dias' }} de antecedência
              </q-item-label>
              <q-item-label caption>A convenção pede 10 dias</q-item-label>
            </q-item-section>
          </q-item>

          <q-item v-for="a in det.alteracoes" :key="a.codescalaalteracao">
            <q-item-section avatar>
              <q-icon :name="a.troca ? 'swap_horiz' : 'edit'" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ a.usuario }}, em {{ formataTimestamp(a.criacao) }}</q-item-label>
              <q-item-label caption>
                {{ textoRetrato(a.antes) }} → {{ textoRetrato(a.depois) }}
                <template v-if="a.troca">· troca com {{ nomeCurto(a.troca) }}</template>
                <template v-if="a.motivo"> · motivo: {{ a.motivo }}</template>
              </q-item-label>
            </q-item-section>
          </q-item>

          <q-item v-if="det.ciente">
            <q-item-section avatar>
              <q-icon
                :name="det.ciente.assinado ? 'draw' : 'pending_actions'"
                :color="det.ciente.assinado ? 'grey-6' : 'orange-8'"
              />
            </q-item-section>
            <q-item-section>
              <q-item-label v-if="det.ciente.assinado">
                Assinado em {{ formataTimestamp(det.ciente.assinado) }}
              </q-item-label>
              <q-item-label v-else>Falta o ciente</q-item-label>
              <q-item-label caption>Ciente de {{ nomeCurto(det.nome) }}</q-item-label>
            </q-item-section>
            <q-item-section side v-if="!det.ciente.assinado && det.podeeditar">
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="draw"
                @click="dialogCiente = true"
              >
                <q-tooltip>Colher a assinatura neste aparelho</q-tooltip>
              </q-btn>
            </q-item-section>
          </q-item>

          <!-- PAGA OU FOLGA (TASK-312) -->
          <q-item v-if="pedeCompensacao">
            <q-item-section avatar>
              <q-icon
                :name="comp.compensacao ? 'event_repeat' : 'warning'"
                :color="comp.compensacao ? 'grey-6' : 'orange-8'"
              />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ textoCompensacao }}</q-item-label>
              <q-item-label caption>{{ legendaCompensacao }}</q-item-label>
            </q-item-section>
          </q-item>
          <div
            v-if="pedeCompensacao && det.podeeditar"
            class="row justify-end q-px-md q-pb-sm q-gutter-sm"
          >
            <q-btn
              v-if="comp.compensacao"
              flat
              dense
              no-caps
              label="Desfazer"
              color="grey-7"
              :disable="sPonto.salvando"
              @click="marcarCompensacao(null)"
            />
            <q-btn
              v-if="comp.compensacao !== 'P'"
              flat
              dense
              no-caps
              label="Paga"
              color="primary"
              :disable="sPonto.salvando"
              @click="marcarCompensacao('P')"
            />
            <q-btn
              v-if="comp.compensacao !== 'F'"
              flat
              dense
              no-caps
              label="Folga"
              color="primary"
              :disable="sPonto.salvando"
              @click="marcarCompensacao('F')"
            />
          </div>

          <!-- A FOLGA A MAIS: compensa o domingo ou feriado de dd/mm -->
          <q-item v-if="comp.compensa">
            <q-item-section avatar>
              <q-icon name="event_repeat" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>Compensa o {{ textoDescanso(comp.compensa) }}</q-item-label>
              <q-item-label caption>Folga a mais do domingo ou feriado trabalhado</q-item-label>
            </q-item-section>
            <q-item-section v-if="det.podeeditar" side>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="undo"
                :disable="sPonto.salvando"
                @click="marcarCompensada(null)"
              >
                <q-tooltip>Desfazer: esta folga não compensa</q-tooltip>
              </q-btn>
            </q-item-section>
          </q-item>
          <template v-else-if="comp.opcoes?.length && det.podeeditar">
            <q-item>
              <q-item-section avatar>
                <q-icon name="event_repeat" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>É a folga a mais de um domingo ou feriado trabalhado?</q-item-label>
                <q-item-label caption>Marcados como Folga nos 15 dias antes</q-item-label>
              </q-item-section>
            </q-item>
            <div class="row justify-end q-px-md q-pb-sm q-gutter-sm">
              <q-btn
                v-for="o in comp.opcoes"
                :key="o.codescaladia"
                flat
                dense
                no-caps
                color="primary"
                :label="`Compensa o ${textoDescanso(o)}`"
                :disable="sPonto.salvando"
                @click="marcarCompensada(o.codescaladia)"
              />
            </div>
          </template>

          <q-item v-if="podeConfirmar">
            <q-item-section avatar>
              <q-icon
                :name="
                  det.dia.confirmada === true
                    ? 'check_circle'
                    : det.dia.confirmada === false
                      ? 'cancel'
                      : 'help'
                "
                :color="
                  det.dia.confirmada === true
                    ? 'green-6'
                    : det.dia.confirmada === false
                      ? 'red-5'
                      : 'grey-6'
                "
              />
            </q-item-section>
            <q-item-section>
              <q-item-label v-if="det.dia.confirmada === true">Tirou a folga</q-item-label>
              <q-item-label v-else-if="det.dia.confirmada === false"
                >Não tirou a folga</q-item-label
              >
              <q-item-label v-else>Tirou a folga?</q-item-label>
              <q-item-label caption>
                <template v-if="det.dia.confirmadapelorelogio">
                  Confirmado pelo relógio em {{ formataTimestamp(det.dia.confirmacao) }}, sem batida
                  no dia
                </template>
                <template v-else-if="det.dia.confirmacao">
                  Confirmado em {{ formataTimestamp(det.dia.confirmacao) }}
                </template>
                <template v-else>Sem confirmação, a folga conta como tirada</template>
              </q-item-label>
            </q-item-section>
          </q-item>
          <div v-if="podeConfirmar" class="row justify-end q-px-md q-pb-sm q-gutter-sm">
            <q-btn
              v-if="det.dia.confirmada !== null"
              flat
              dense
              no-caps
              label="Desfazer"
              color="grey-7"
              :disable="det.dia.confirmadapelorelogio"
              @click="confirmar(null)"
            >
              <q-tooltip v-if="det.dia.confirmadapelorelogio">
                Sem batida no dia, o relógio confirma de novo. Se não tirou, marque Não tirou
              </q-tooltip>
            </q-btn>
            <q-btn
              v-if="det.dia.confirmada !== true"
              flat
              dense
              no-caps
              label="Tirou"
              color="green-7"
              @click="confirmar(true)"
            />
            <q-btn
              v-if="det.dia.confirmada !== false"
              flat
              dense
              no-caps
              label="Não tirou"
              color="red-5"
              @click="confirmar(false)"
            />
          </div>
        </q-list>

        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Fechar" color="grey-8" v-close-popup />
          <q-btn v-if="podeTrocar" flat label="Trocar folga" @click="trocar()" />
          <q-btn
            v-if="det.podeeditar && !det.afastamento"
            flat
            label="Alterar o dia"
            @click="editar()"
          />
        </q-card-actions>
      </template>

      <!-- EDITAR -->
      <q-form v-else-if="modo === 'editar'" @submit.prevent="salvar()">
        <q-card-section>
          <q-option-group v-model="model.tipo" :options="opcoesTipo" type="radio" inline />
          <template v-if="model.tipo === 'T'">
            <EditorHorario v-model="model.horario" cabecalho class="q-mt-md overflow-auto" />
            <div class="row q-mb-sm">
              <q-btn
                flat
                dense
                no-caps
                size="sm"
                color="primary"
                label="Usar o horário padrão"
                tabindex="-1"
                @click="usarPadrao()"
              />
            </div>
            <q-toggle v-model="model.outroLugar" label="Trabalha em outra unidade ou setor" />
            <div v-if="model.outroLugar" class="row q-col-gutter-md q-mt-xs">
              <div class="col-12">
                <MgSelectUnidadeNegocio v-model="model.codunidadenegocio" :rules="[obrigatorio]" />
              </div>
              <div class="col-12">
                <MgSelectSetor v-model="model.codsetor" :rules="[obrigatorio]" />
              </div>
            </div>
          </template>
          <MgInput
            v-model="model.motivo"
            class="q-mt-md"
            label="Motivo"
            maxlength="500"
            :hint="publicada ? 'A semana já foi publicada: o colaborador vai dar ciente' : ''"
            :rules="[motivoPublicada]"
          />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="modo = 'ver'" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>

      <!-- TROCAR -->
      <q-form v-else-if="modo === 'trocar'" @submit.prevent="salvarTroca()">
        <q-card-section>
          <div class="text-body2 q-mb-md">
            {{ nomeCurto(det.nome) }} passa a folgar no dia do colega, e o colega folga neste dia.
            Os dois trabalham no horário padrão no dia em que folgavam.
          </div>
          <MgSelect
            v-model="troca.codcolaboradortroca"
            :options="opcoesColegas"
            label="Trocar com"
            emit-value
            map-options
            autofocus
            :rules="[obrigatorio]"
          >
            <template #option="scope">
              <q-item v-bind="scope.itemProps">
                <q-item-section>
                  <q-item-label>{{ scope.opt.label }}</q-item-label>
                  <q-item-label caption>{{ scope.opt.caption }}</q-item-label>
                </q-item-section>
              </q-item>
            </template>
          </MgSelect>
          <MgInput v-model="troca.motivo" label="Motivo" maxlength="500" :rules="[obrigatorio]" />
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="modo = 'ver'" />
          <q-btn
            flat
            label="Trocar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <DialogCiente
    v-model="dialogCiente"
    :codescalaciente="det?.ciente?.codescalaciente"
    @assinou="assinou"
  />
</template>
